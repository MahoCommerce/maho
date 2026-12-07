<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2016-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cron
 */

class Mage_Cron_Model_Observer
{
    public const CACHE_KEY_LAST_SCHEDULE_GENERATE_AT   = 'cron_last_schedule_generate_at';
    public const CACHE_KEY_LAST_HISTORY_CLEANUP_AT     = 'cron_last_history_cleanup_at';
    public const CACHE_KEY_LAST_CRON_STATUS_CHECK      = 'cron_last_status_check';
    public const CRON_STATUS_CHECK_INTERVAL            = 3600; // 1 hour
    public const CRON_NOT_RUNNING_THRESHOLD            = 3600; // 1 hour

    public const XML_PATH_SCHEDULE_GENERATE_EVERY  = 'system/cron/schedule_generate_every';
    public const XML_PATH_SCHEDULE_AHEAD_FOR       = 'system/cron/schedule_ahead_for';
    public const XML_PATH_SCHEDULE_LIFETIME        = 'system/cron/schedule_lifetime';
    public const XML_PATH_MAX_RUNNING_TIME         = 'system/cron/max_running_time';
    public const XML_PATH_HISTORY_CLEANUP_EVERY    = 'system/cron/history_cleanup_every';
    public const XML_PATH_HISTORY_SUCCESS          = 'system/cron/history_success_lifetime';
    public const XML_PATH_HISTORY_FAILURE          = 'system/cron/history_failure_lifetime';

    public const REGEX_RUN_MODEL = '#^([a-z0-9_]+/[a-z0-9_]+)::([a-z0-9_]+)$#i';

    protected $_pendingSchedules;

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

        Mage::app()->saveCache($now, self::CACHE_KEY_LAST_CRON_STATUS_CHECK, ['crontab'], null);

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
    public function dispatch($observer)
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
                $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_ERROR)
                    ->setMessages($e->__toString())
                    ->save();
            }
        }

        $this->generate();
        $this->reapStuckJobs();
        $this->cleanup();
    }

    /**
     * Process cron queue for tasks marked as always
     *
     * @param \Maho\Event\Observer $observer
     */
    #[Maho\Config\Observer('always', area: 'crontab', id: 'cron_observer')]
    public function dispatchAlways($observer)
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
            if ($schedule !== false) {
                try {
                    $this->_processCompiledJob($schedule, $jobDef, true);
                } catch (\Throwable $e) {
                    $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_ERROR)
                        ->setMessages($e->__toString())
                        ->save();
                }
            }
        }
    }

    /**
     * @return Mage_Cron_Model_Resource_Schedule_Collection
     */
    public function getPendingSchedules()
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
    public function generate()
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

        /**
         * generate global crontab jobs
         */
        $config = Mage::getConfig()->getNode('crontab/jobs');
        if ($config instanceof Mage_Core_Model_Config_Element) {
            $this->_generateJobs($config->children(), $exists);
        }

        /**
         * generate configurable crontab jobs
         */
        $config = Mage::getConfig()->getNode('default/crontab/jobs');
        if ($config instanceof Mage_Core_Model_Config_Element) {
            $this->_generateJobs($config->children(), $exists);
        }

        $this->_generateCompiledJobs($exists);

        /**
         * save time schedules generation was ran with no expiration
         */
        Mage::app()->saveCache(time(), self::CACHE_KEY_LAST_SCHEDULE_GENERATE_AT, ['crontab'], null);

        return $this;
    }

    /**
     * Generate jobs for config information
     *
     * @param   SimpleXMLElement $jobs
     * @param   array $exists
     * @return  $this
     */
    protected function _generateJobs($jobs, $exists)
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
    public function cleanup()
    {
        // check if history cleanup is needed
        $lastCleanup = Mage::app()->loadCache(self::CACHE_KEY_LAST_HISTORY_CLEANUP_AT);
        if ($lastCleanup > time() - Mage::getStoreConfig(self::XML_PATH_HISTORY_CLEANUP_EVERY) * 60) {
            return $this;
        }

        $history = Mage::getModel('cron/schedule')->getCollection()
            ->addFieldToFilter('status', ['in' => [
                Mage_Cron_Model_Schedule::STATUS_SUCCESS,
                Mage_Cron_Model_Schedule::STATUS_MISSED,
                Mage_Cron_Model_Schedule::STATUS_ERROR,
            ]])
            ->load();

        $historyLifetimes = [
            Mage_Cron_Model_Schedule::STATUS_SUCCESS => Mage::getStoreConfig(self::XML_PATH_HISTORY_SUCCESS) * 60,
            Mage_Cron_Model_Schedule::STATUS_MISSED => Mage::getStoreConfig(self::XML_PATH_HISTORY_FAILURE) * 60,
            Mage_Cron_Model_Schedule::STATUS_ERROR => Mage::getStoreConfig(self::XML_PATH_HISTORY_FAILURE) * 60,
        ];

        $now = time();
        foreach ($history->getIterator() as $record) {
            $referenceTime = $record->getExecutedAt() ?: $record->getScheduledAt();
            if ($referenceTime && strtotime($referenceTime) < $now - $historyLifetimes[$record->getStatus()]) {
                $record->delete();
            }
        }

        // save time history cleanup was ran with no expiration
        Mage::app()->saveCache(time(), self::CACHE_KEY_LAST_HISTORY_CLEANUP_AT, ['crontab'], null);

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

        $threshold = time() - $maxRunningTime * 60;

        /** @var Mage_Cron_Model_Resource_Schedule_Collection $stuck */
        $stuck = Mage::getModel('cron/schedule')->getCollection()
            ->addFieldToFilter('status', Mage_Cron_Model_Schedule::STATUS_RUNNING)
            ->load();

        /** @var Mage_Cron_Model_Schedule $schedule */
        foreach ($stuck->getIterator() as $schedule) {
            $referenceTime = (string) ($schedule->getExecutedAt() ?: $schedule->getScheduledAt() ?: $schedule->getCreatedAt());
            if ($referenceTime === '' || strtotime($referenceTime) >= $threshold) {
                continue;
            }
            $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_ERROR)
                ->setMessages(Mage::helper('cron')->__('Job did not complete: the process died or exceeded the maximum running time (%s minutes).', $maxRunningTime))
                ->setFinishedAt(Mage::app()->getLocale()->formatDateForDb('now'))
                ->save();
        }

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
     * @param string $jobCode
     * @param SimpleXMLElement $jobConfig
     * @return $this|void
     */
    protected function _processAlwaysTask($jobCode, $jobConfig)
    {
        if (!$jobConfig || !$jobConfig->run) {
            return;
        }

        if (!Mage::helper('cron')->isJobEnabled($jobCode)) {
            return;
        }

        $cronExpr = isset($jobConfig->schedule->cron_expr) ? (string) $jobConfig->schedule->cron_expr : '';
        if ($cronExpr != 'always') {
            return;
        }

        $schedule = $this->_getAlwaysJobSchedule($jobCode);
        if ($schedule !== false) {
            $this->_processJob($schedule, $jobConfig, true);
        }

        return $this;
    }

    /**
     * Process cron task
     *
     * @param Mage_Cron_Model_Schedule $schedule
     * @param SimpleXMLElement $jobConfig
     * @param bool $isAlways
     */
    protected function _processJob($schedule, $jobConfig, $isAlways = false): self
    {
        $runConfig = $jobConfig->run;
        if (!$runConfig->model) {
            Mage::throwException(Mage::helper('cron')->__('No callbacks found'));
        }
        if (!preg_match(self::REGEX_RUN_MODEL, (string) $runConfig->model, $run)) {
            Mage::throwException(Mage::helper('cron')->__('Invalid model/method definition, expecting "model/class::method".'));
        }
        if (!($model = Mage::getModel($run[1])) || !method_exists($model, $run[2])) {
            Mage::throwException(Mage::helper('cron')->__('Invalid callback: %s::%s does not exist', $run[1], $run[2]));
        }

        return $this->_executeScheduledJob($schedule, [$model, $run[2]], $isAlways);
    }

    /**
     * Process a compiled (attribute-registered) cron job.
     */
    protected function _processCompiledJob(
        Mage_Cron_Model_Schedule $schedule,
        array $jobDef,
        bool $isAlways = false,
    ): self {
        $model = Mage::getModel($jobDef['alias']);
        if (!$model || !method_exists($model, $jobDef['method'])) {
            Mage::throwException(Mage::helper('cron')->__('Invalid callback: %s::%s does not exist', $jobDef['alias'], $jobDef['method']));
        }

        return $this->_executeScheduledJob($schedule, [$model, $jobDef['method']], $isAlways);
    }

    /**
     * Execute a scheduled job with lifetime checks, locking, and status management.
     */
    protected function _executeScheduledJob(Mage_Cron_Model_Schedule $schedule, callable $callback, bool $isAlways = false): self
    {
        $resource = Mage::getSingleton('core/resource');
        \Maho\Db\TransactionCleanup::assertIdle($resource);
        if (!$isAlways) {
            $scheduleLifetime = Mage::getStoreConfig(self::XML_PATH_SCHEDULE_LIFETIME) * 60;
            $now = time();
            $time = strtotime($schedule->getScheduledAt());
            if ($time > $now) {
                return $this;
            }
        }

        $errorStatus = Mage_Cron_Model_Schedule::STATUS_ERROR;
        try {
            if (!$isAlways) {
                if ($time < $now - $scheduleLifetime) {
                    $errorStatus = Mage_Cron_Model_Schedule::STATUS_MISSED;
                    Mage::throwException(Mage::helper('cron')->__('Too late for the schedule.'));
                }
            }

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

            \Maho\Profiler::start('cron.job.execute', [
                'cron.job_code' => $schedule->getJobCode(),
            ]);
            try {
                call_user_func_array($callback, [$schedule]);
            } finally {
                \Maho\Profiler::stop('cron.job.execute');
            }

            $schedule
                ->setStatus(Mage_Cron_Model_Schedule::STATUS_SUCCESS)
                ->setFinishedAt(Mage::app()->getLocale()->formatDateForDb('now'));
        } catch (\Throwable $e) {
            $schedule->setStatus($errorStatus)
                ->setMessages($e->__toString());
        }

        if (\Maho\Db\TransactionCleanup::hasOpenTransactions($resource)) {
            $message = Mage::helper('cron')->__('The cron job left a transaction open');
            try {
                \Maho\Db\TransactionCleanup::rollBackOpenTransactions($resource);
            } catch (\Throwable $e) {
                $message .= ': ' . $e->getMessage();
            }
            $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_ERROR)
                ->setMessages(trim($schedule->getMessages() . "\n" . $message));
        }

        if ($schedule->getIsError()) {
            $schedule->setStatus(Mage_Cron_Model_Schedule::STATUS_ERROR);
        }

        \Maho\Db\TransactionCleanup::assertIdle($resource);
        $schedule->save();

        return $this;
    }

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
     *
     * @param string $jobCode
     * @return Mage_Cron_Model_Schedule
     */
    protected function _getAlwaysJobSchedule($jobCode)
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
