<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2016-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cron
 */

/**
 * @phpstan-import-type CompiledJob from Mage_Cron_Helper_Data
 */
class Mage_Cron_Model_Observer
{
    public const string CACHE_KEY_LAST_SCHEDULE_GENERATE_AT   = 'cron_last_schedule_generate_at';
    public const string CACHE_KEY_LAST_HISTORY_CLEANUP_AT     = 'cron_last_history_cleanup_at';
    public const string CACHE_KEY_LAST_CRON_STATUS_CHECK      = 'cron_last_status_check';
    public const int CRON_STATUS_CHECK_INTERVAL            = 3600; // 1 hour
    public const int CRON_NOT_RUNNING_THRESHOLD            = 3600; // 1 hour

    public const string XML_PATH_SCHEDULE_GENERATE_EVERY  = 'system/cron/schedule_generate_every';
    public const string XML_PATH_SCHEDULE_AHEAD_FOR       = 'system/cron/schedule_ahead_for';
    public const string XML_PATH_SCHEDULE_LIFETIME        = 'system/cron/schedule_lifetime';
    public const string XML_PATH_MAX_RUNNING_TIME         = 'system/cron/max_running_time';
    public const string XML_PATH_HISTORY_CLEANUP_EVERY    = 'system/cron/history_cleanup_every';
    public const string XML_PATH_HISTORY_SUCCESS          = 'system/cron/history_success_lifetime';
    public const string XML_PATH_HISTORY_FAILURE          = 'system/cron/history_failure_lifetime';

    public const string REGEX_RUN_MODEL = '#^([a-z0-9_]+/[a-z0-9_]+)::([a-z0-9_]+)$#i';

    protected ?Mage_Cron_Model_Resource_Schedule_Collection $_pendingSchedules = null;

    /**
     * Check if cron is running and warn admin users if not
     */
    #[Maho\Config\Observer('controller_action_predispatch', area: 'adminhtml', id: 'cron_status_check')]
    public function checkCronStatus(\Maho\Event\Observer $observer): void
    {
        if (!Mage::getSingleton('admin/session')->isLoggedIn()) {
            return;
        }

        $now = time();
        $lastCheck = Mage::app()->loadCache(self::CACHE_KEY_LAST_CRON_STATUS_CHECK);
        if ($lastCheck && $lastCheck > $now - self::CRON_STATUS_CHECK_INTERVAL) {
            return;
        }

        Mage::app()->saveCache($now, self::CACHE_KEY_LAST_CRON_STATUS_CHECK, ['crontab']);

        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $table = $resource->getTableName('cron/schedule');

        $threshold = Mage::app()->getLocale()->formatDateForDb($now - self::CRON_NOT_RUNNING_THRESHOLD);

        $hasRecentExecution = $adapter->fetchOne(
            $adapter->select()
                ->from($table, [new \Maho\Db\Expr('1')])
                ->where('executed_at >= ?', $threshold)
                ->limit(1),
        );

        if (!$hasRecentExecution) {
            Mage::getSingleton('adminhtml/session')->addWarning(
                Mage::helper('cron')->__('Cron does not appear to be running. No jobs have been executed in the last hour. Please verify that cron is configured on your server.'),
            );
        }
    }

    /**
     * Process cron queue
     * Generate tasks schedule
     * Cleanup tasks schedule
     *
     * @param \Maho\Event\Observer $observer
     */
    #[Maho\Config\Observer('default', area: 'crontab', id: 'cron_observer')]
    public function dispatch(?Maho\Event\Observer $observer): void
    {
        $schedules = $this->getPendingSchedules();
        $jobsRoot = Mage::getConfig()->getNode('crontab/jobs');
        $jobsRoot = $jobsRoot instanceof Mage_Core_Model_Config_Element ? $jobsRoot : null;
        $defaultJobsRoot = Mage::getConfig()->getNode('default/crontab/jobs');
        $defaultJobsRoot = $defaultJobsRoot instanceof Mage_Core_Model_Config_Element ? $defaultJobsRoot : null;
        $compiledJobs = Maho::getCompiledAttributes()['crontab'] ?? [];

        /** @var Mage_Cron_Model_Schedule $schedule */
        foreach ($schedules->getIterator() as $schedule) {
            if (!Mage::helper('cron')->isJobEnabled($schedule->getJobCode())) {
                continue;
            }

            $jobCode = $schedule->getJobCode();

            try {
                if (isset($compiledJobs[$jobCode])) {
                    if (!empty($compiledJobs[$jobCode]['module']) && !Mage::helper('core')->isModuleEnabled($compiledJobs[$jobCode]['module'])) {
                        continue;
                    }
                    $this->_processCompiledJob($schedule, $compiledJobs[$jobCode]);
                    continue;
                }

                $jobConfig = $jobsRoot?->{$jobCode};
                if (!$jobConfig || !$jobConfig->run) {
                    $jobConfig = $defaultJobsRoot?->{$jobCode};
                    if (!$jobConfig || !$jobConfig->run) {
                        continue;
                    }
                }
                $this->_processJob($schedule, $jobConfig);
            } catch (\Throwable $e) {
                Mage::getService('cron/job')->recordError($schedule, $e);
                $schedule->save();
            }
        }

        $this->generate();
        $this->reapStuckJobs();
        $this->cleanup();
    }

    /**
     * Process cron queue for tasks marked as always
     */
    #[Maho\Config\Observer('always', area: 'crontab', id: 'cron_observer')]
    public function dispatchAlways(Maho\Event\Observer $observer): void
    {
        $jobsRoot = Mage::getConfig()->getNode('crontab/jobs');
        if ($jobsRoot instanceof \Maho\Simplexml\Element) {
            foreach ($jobsRoot->children() as $jobCode => $jobConfig) {
                $this->_processAlwaysTask($jobCode, $jobConfig);
            }
        }

        $defaultJobsRoot = Mage::getConfig()->getNode('default/crontab/jobs');
        if ($defaultJobsRoot instanceof \Maho\Simplexml\Element) {
            foreach ($defaultJobsRoot->children() as $jobCode => $jobConfig) {
                $this->_processAlwaysTask($jobCode, $jobConfig);
            }
        }

        $cronHelper = Mage::helper('cron');
        foreach (Maho::getCompiledAttributes()['crontab'] ?? [] as $jobCode => $jobDef) {
            if ($cronHelper->resolveCompiledCronExpr($jobDef) !== 'always') {
                continue;
            }
            if (!$cronHelper->isJobEnabled($jobCode)) {
                continue;
            }
            if (!empty($jobDef['module']) && !Mage::helper('core')->isModuleEnabled($jobDef['module'])) {
                continue;
            }
            $schedule = $this->_getAlwaysJobSchedule($jobCode);
            try {
                $this->_processCompiledJob($schedule, $jobDef, true);
            } catch (\Throwable $e) {
                Mage::getService('cron/job')->recordError($schedule, $e);
                $schedule->save();
            }
        }
    }

    /**
     * @return Mage_Cron_Model_Resource_Schedule_Collection
     */
    public function getPendingSchedules(): ?\Mage_Cron_Model_Resource_Schedule_Collection
    {
        if (!$this->_pendingSchedules) {
            $this->_pendingSchedules = Mage::getModel('cron/schedule')->getCollection()
                ->addFieldToFilter('status', Mage_Cron_Model_Schedule::STATUS_PENDING)
                ->orderByScheduledAt()
                ->load();
        }
        return $this->_pendingSchedules;
    }

    /**
     * Generate cron schedule
     *
     * @return $this
     */
    public function generate(): static
    {
        /**
         * check if schedule generation is needed
         */
        $lastRun = Mage::app()->loadCache(self::CACHE_KEY_LAST_SCHEDULE_GENERATE_AT);
        if ($lastRun > time() - Mage::getStoreConfig(self::XML_PATH_SCHEDULE_GENERATE_EVERY) * 60) {
            return $this;
        }

        $schedules = $this->getPendingSchedules();
        $exists = [];
        foreach ($schedules->getIterator() as $schedule) {
            $exists[$schedule->getJobCode() . '/' . $schedule->getScheduledAt()] = 1;
        }

        // A job code that an attribute declares belongs to the attribute, as in dispatch().
        $compiledJobs = Maho::getCompiledAttributes()['crontab'] ?? [];
        foreach (['crontab/jobs', 'default/crontab/jobs'] as $path) {
            $config = Mage::getConfig()->getNode($path);
            if ($config instanceof Mage_Core_Model_Config_Element) {
                $this->_generateJobs(array_diff_key(iterator_to_array($config->children()), $compiledJobs), $exists);
            }
        }
        $this->_generateCompiledJobs($exists);

        /**
         * save time schedules generation was ran with no expiration
         */
        Mage::app()->saveCache(time(), self::CACHE_KEY_LAST_SCHEDULE_GENERATE_AT, ['crontab']);

        return $this;
    }

    /**
     * Generate jobs for config information
     *
     * @param iterable<string, SimpleXMLElement> $jobs
     * @param array<string, int> $exists
     */
    protected function _generateJobs(iterable $jobs, array $exists): static
    {
        $scheduleAheadFor = Mage::getStoreConfig(self::XML_PATH_SCHEDULE_AHEAD_FOR) * 60;
        $schedule = Mage::getModel('cron/schedule');

        foreach ($jobs as $jobCode => $jobConfig) {
            if (!Mage::helper('cron')->isJobEnabled($jobCode)) {
                continue;
            }
            $cronExpr = null;
            if ($jobConfig->schedule->config_path) {
                $cronExpr = Mage::getStoreConfig((string) $jobConfig->schedule->config_path);
            }
            if (empty($cronExpr) && $jobConfig->schedule->cron_expr) {
                $cronExpr = (string) $jobConfig->schedule->cron_expr;
            }
            if (!$cronExpr || $cronExpr == 'always') {
                continue;
            }

            $now = time();
            $timeAhead = $now + $scheduleAheadFor;
            $schedule->setJobCode($jobCode)
                ->setCronExpr($cronExpr)
                ->setStatus(Mage_Cron_Model_Schedule::STATUS_PENDING);

            for ($time = $now; $time < $timeAhead; $time += 60) {
                $ts = gmdate('Y-m-d H:i:00', $time);
                if (!empty($exists[$jobCode . '/' . $ts])) {
                    // already scheduled
                    continue;
                }
                if (!$schedule->trySchedule($time)) {
                    // time does not match cron expression
                    continue;
                }
                $schedule->unsScheduleId()->save();
            }
        }
        return $this;
    }

    /**
     * Clean up the history of tasks
     *
     * @return $this
     */
    public function cleanup(): static
    {
        // check if history cleanup is needed
        $lastCleanup = Mage::app()->loadCache(self::CACHE_KEY_LAST_HISTORY_CLEANUP_AT);
        if ($lastCleanup > time() - Mage::getStoreConfig(self::XML_PATH_HISTORY_CLEANUP_EVERY) * 60) {
            return $this;
        }

        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_write');
        $table = $resource->getTableName('cron/schedule');
        $locale = Mage::app()->getLocale();
        $retention = [
            self::XML_PATH_HISTORY_SUCCESS => [Mage_Cron_Model_Schedule::STATUS_SUCCESS],
            self::XML_PATH_HISTORY_FAILURE => [Mage_Cron_Model_Schedule::STATUS_MISSED, Mage_Cron_Model_Schedule::STATUS_ERROR],
        ];
        $now = time();
        $earliestSqlDate = strtotime('1000-01-01 UTC');
        foreach ($retention as $path => $statuses) {
            $cutoff = $now - (int) Mage::getStoreConfig($path) * 60;
            if ($cutoff < $earliestSqlDate) {
                continue;
            }

            $adapter->delete($table, [
                'status IN (?)' => $statuses,
                'COALESCE(executed_at, scheduled_at) < ?' => $locale->formatDateForDb($cutoff),
            ]);
        }

        // save time history cleanup was ran with no expiration
        Mage::app()->saveCache(time(), self::CACHE_KEY_LAST_HISTORY_CLEANUP_AT, ['crontab']);

        return $this;
    }

    /**
     * Reconcile schedules stuck in "running" whose worker died without recording an outcome.
     *
     * A job killed by the OOM killer, SIGKILL, a container eviction or a fatal that outran the
     * shutdown handler leaves its row at status = running forever: invisible to cleanup(), never
     * pruned, and misreported in the admin grid as still working. Flip any such row older than
     * system/cron/max_running_time to error so it is surfaced as a failure and becomes eligible
     * for history_failure_lifetime pruning. A non-positive threshold disables the reaper.
     */
    public function reapStuckJobs(): self
    {
        $maxRunningTime = (int) Mage::getStoreConfig(self::XML_PATH_MAX_RUNNING_TIME);
        if ($maxRunningTime <= 0) {
            return $this;
        }

        /** @var Mage_Cron_Service_Job $jobService */
        $jobService = Mage::getService('cron/job');
        $jobService->unlock(message: Mage::helper('cron')->__(
            'Job did not complete: the process died or exceeded the maximum running time (%s minutes).',
            $maxRunningTime,
        ));

        return $this;
    }

    /**
     * Register a shutdown function that records fatal errors (memory_limit exhaustion,
     * max_execution_time, E_ERROR, E_PARSE, ...) which no try/catch can intercept.
     *
     * If the process dies fatally while this schedule is still marked running, PHP still runs
     * registered shutdown functions, so we can turn the death into an actionable error row
     * carrying the real message instead of a row that lies about still running.
     */
    protected function _registerJobShutdownHandler(Mage_Cron_Model_Schedule $schedule): void
    {
        register_shutdown_function(function () use ($schedule): void {
            $this->_recordFatalError($schedule, error_get_last());
        });
    }

    /**
     * Turn a fatal $error (as returned by error_get_last()) into an error row for $schedule.
     *
     * No-op unless the last error is fatal and the schedule is still marked running: a
     * non-fatal last error means the process is shutting down normally, and a schedule that
     * already carries an outcome was handled by the regular catch/success paths. Handlers stay
     * registered for the whole process, so every job dispatched in this tick gets one; the
     * running check is what keeps the already-finished ones from claiming another job's death.
     *
     * @param array{type: int, message: string, file: string, line: int, trace?: list<array<string, mixed>>}|null $error
     */
    protected function _recordFatalError(Mage_Cron_Model_Schedule $schedule, ?array $error): void
    {
        $fatalMask = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR;
        if ($error === null || ($error['type'] & $fatalMask) === 0) {
            return;
        }
        if ($schedule->getStatus() !== Mage_Cron_Model_Schedule::STATUS_RUNNING) {
            return;
        }
        try {
            $resource = Mage::getSingleton('core/resource');
            try {
                \Maho\Db\TransactionCleanup::rollBackOpenTransactions($resource);
            } catch (\Throwable) {
                \Maho\Db\TransactionCleanup::assertIdle($resource);
            }
            $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_ERROR)
                ->setMessages("{$error['message']} in {$error['file']}:{$error['line']}")
                ->setFinishedAt(Mage::app()->getLocale()->formatDateForDb('now'))
                ->save();
        } catch (\Throwable) {
            // Nothing more can be done while the process is already tearing down.
        }
    }

    /**
     * Processing cron task which is marked as always
     *
     * @return $this|null
     */
    protected function _processAlwaysTask(string $jobCode, SimpleXMLElement $jobConfig): ?static
    {
        if (!$jobConfig || !$jobConfig->run) {
            return null;
        }

        if (!Mage::helper('cron')->isJobEnabled($jobCode)) {
            return null;
        }

        $cronExpr = isset($jobConfig->schedule->cron_expr) ? (string) $jobConfig->schedule->cron_expr : '';
        if ($cronExpr != 'always') {
            return null;
        }

        $this->_processJob($this->_getAlwaysJobSchedule($jobCode), $jobConfig, true);

        return $this;
    }

    /**
     * Process cron task
     *
     * @param SimpleXMLElement $jobConfig
     */
    protected function _processJob(Mage_Cron_Model_Schedule $schedule, ?SimpleXMLElement $jobConfig, bool $isAlways = false): self
    {
        $runConfig = $jobConfig->run;
        if (!$runConfig->model) {
            Mage::throwException(Mage::helper('cron')->__('No callbacks found'));
        }

        return $this->_executeScheduledJob($schedule, Mage::getService('cron/job')->resolveCallback((string) $runConfig->model), $isAlways);
    }

    /**
     * Process a compiled (attribute-registered) cron job.
     */
    /**
     * @param CompiledJob $jobDef
     */
    protected function _processCompiledJob(
        Mage_Cron_Model_Schedule $schedule,
        array $jobDef,
        bool $isAlways = false,
    ): self {
        $callback = Mage::getService('cron/job')->resolveCallback($jobDef['alias'] . '::' . $jobDef['method']);

        return $this->_executeScheduledJob($schedule, $callback, $isAlways);
    }

    /**
     * Execute a scheduled job with lifetime checks, locking, and status management.
     */
    protected function _executeScheduledJob(Mage_Cron_Model_Schedule $schedule, callable $callback, bool $isAlways = false): self
    {
        \Maho\Db\TransactionCleanup::assertIdle(Mage::getSingleton('core/resource'));
        if (!$isAlways) {
            $scheduleLifetime = Mage::getStoreConfig(self::XML_PATH_SCHEDULE_LIFETIME) * 60;
            $now = time();
            $time = strtotime($schedule->getScheduledAt());
            if ($time > $now) {
                return $this;
            }
        }

        /** @var Mage_Cron_Service_Job $jobService */
        $jobService = Mage::getService('cron/job');
        $jobCode = (string) $schedule->getJobCode();
        if (!$jobService->acquireLock($jobCode)) {
            // A run of this job from the admin, the CLI or another worker is in progress
            return $this;
        }

        try {
            try {
                if (!$isAlways && $time < $now - $scheduleLifetime) {
                    $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_MISSED)
                        ->setMessages(Mage::helper('cron')->__('Too late for the schedule.'));
                } else {
                    if (!$isAlways) {
                        if (!$schedule->tryLockJob()) {
                            // another cron started this job intermittently, so skip it
                            return $this;
                        }
                        /**
                        though running status is set in tryLockJob we must set it here because the object
                        was loaded with a pending status and will set it back to pending if we don't set it here
                         */
                        $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_RUNNING);
                    }

                    $schedule
                        ->setExecutedAt(Mage::app()->getLocale()->formatDateForDb('now'))
                        ->save();

                    // Record fatal errors (OOM, max_execution_time, E_ERROR) that no try/catch can reach,
                    // but which still allow PHP to run shutdown functions.
                    $this->_registerJobShutdownHandler($schedule);

                    $jobService->execute($schedule, $callback);
                }
            } catch (\Throwable $e) {
                $jobService->recordError($schedule, $e);
            }

            \Maho\Db\TransactionCleanup::assertIdle(Mage::getSingleton('core/resource'));
            $schedule->save();
        } finally {
            $jobService->releaseLock($jobCode);
        }

        return $this;
    }

    /**
     * @param array<string, int> $exists
     */
    protected function _generateCompiledJobs(array $exists): void
    {
        $scheduleAheadFor = Mage::getStoreConfig(self::XML_PATH_SCHEDULE_AHEAD_FOR) * 60;
        $schedule = Mage::getModel('cron/schedule');
        $cronHelper = Mage::helper('cron');
        $now = time();
        $timeAhead = $now + $scheduleAheadFor;

        foreach (Maho::getCompiledAttributes()['crontab'] ?? [] as $jobCode => $jobDef) {
            if (!$cronHelper->isJobEnabled($jobCode)) {
                continue;
            }
            if (!empty($jobDef['module']) && !Mage::helper('core')->isModuleEnabled($jobDef['module'])) {
                continue;
            }

            $cronExpr = $cronHelper->resolveCompiledCronExpr($jobDef);
            if (!$cronExpr) {
                Mage::log("Cron job '{$jobCode}' has no schedule expression and no config_path, skipping.", Mage::LOG_WARNING);
                continue;
            }
            if ($cronExpr === 'always') {
                continue;
            }
            $schedule->setJobCode($jobCode)
                ->setCronExpr($cronExpr)
                ->setStatus(Mage_Cron_Model_Schedule::STATUS_PENDING);

            for ($time = $now; $time < $timeAhead; $time += 60) {
                $ts = gmdate('Y-m-d H:i:00', $time);
                if (!empty($exists[$jobCode . '/' . $ts])) {
                    continue;
                }
                if (!$schedule->trySchedule($time)) {
                    continue;
                }
                $schedule->unsScheduleId()->save();
            }
        }
    }

    /**
     * Get job for task marked as always
     */
    protected function _getAlwaysJobSchedule(string $jobCode): Mage_Cron_Model_Schedule
    {
        /** @var Mage_Cron_Model_Schedule $schedule */
        $schedule = Mage::getModel('cron/schedule')->load($jobCode, 'job_code');
        if ($schedule->getId() === null) {
            $ts = gmdate('Y-m-d H:i:00');
            $schedule->setJobCode($jobCode)
                ->setCreatedAt($ts)
                ->setScheduledAt($ts);
        }
        $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_RUNNING)->save();
        return $schedule;
    }
}
