<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

/**
 * @method Mage_Index_Model_Resource_Process _getResource()
 * @method Mage_Index_Model_Resource_Process getResource()
 */
class Mage_Index_Model_Process extends Mage_Core_Model_Abstract
{
    public const string XML_PATH_INDEXER_DATA     = 'global/index/indexer';

    /**
     * Process statuses
     */
    public const string STATUS_RUNNING            = 'working';
    public const string STATUS_PENDING            = 'pending';
    public const string STATUS_REQUIRE_REINDEX    = 'require_reindex';

    /**
     * Process event statuses
     */
    public const string EVENT_STATUS_NEW          = 'new';
    public const string EVENT_STATUS_DONE         = 'done';
    public const string EVENT_STATUS_ERROR        = 'error';
    public const string EVENT_STATUS_WORKING      = 'working';

    /**
     * Process modes
     * Process mode allow disable automatic process events processing
     */
    public const string MODE_MANUAL              = 'manual';
    public const string MODE_REAL_TIME           = 'real_time';
    public const string MODE_SCHEDULE            = 'schedule';

    /**
     * Indexer stategy object
     */
    protected ?Mage_Index_Model_Indexer_Abstract $_indexer = null;

    /**
     * Initialize resource
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('index/process');
    }

    /**
     * Set indexer class name as data namespace for event object
     */
    protected function _setEventNamespace(Mage_Index_Model_Event $event): static
    {
        $namespace = $this->getIndexer()::class;
        $event->setDataNamespace($namespace);
        $event->setProcess($this);
        return $this;
    }

    /**
     * Remove indexer namespace from event
     */
    protected function _resetEventNamespace(Mage_Index_Model_Event $event): static
    {
        $event->setDataNamespace(null);
        $event->setProcess(null);
        return $this;
    }

    /**
     * Register data required by process in event object
     */
    public function register(Mage_Index_Model_Event $event): static
    {
        if ($this->matchEvent($event)) {
            $this->_setEventNamespace($event);
            $this->getIndexer()->register($event);
            $event->addProcessId($this->getId());
            $this->_resetEventNamespace($event);
            if ($this->getMode() == self::MODE_MANUAL) {
                $this->_getResource()->updateStatus($this, self::STATUS_REQUIRE_REINDEX);
            }
        }
        return $this;
    }

    /**
     * Check if event can be matched by process
     */
    public function matchEvent(Mage_Index_Model_Event $event): bool
    {
        return $this->getIndexer()->matchEvent($event);
    }

    /**
     * Check if specific entity and action type is matched
     */
    public function matchEntityAndType(?string $entity, ?string $type): bool
    {
        if ($entity !== null && $type !== null) {
            return $this->getIndexer()->matchEntityAndType($entity, $type);
        }
        return true;
    }

    /**
     * Reindex all data what this process responsible is
     */
    public function reindexAll(): static
    {
        if ($this->isLocked()) {
            Mage::throwException(Mage::helper('index')->__('%s Index process is working now. Please try run this process later.', $this->getIndexer()->getName()));
        }

        $processStatus = $this->getStatus();
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
        $transactionLevel = $adapter->getTransactionLevel();

        $this->_getResource()->startProcess($this);
        $this->lock();
        try {
            $eventsCollection = $this->getUnprocessedEventsCollection();

            /** @var Mage_Index_Model_Resource_Event $eventResource */
            $eventResource = Mage::getResourceSingleton('index/event');

            // A partial reindex skips the failed events, so only a full reindex repairs their data
            if (!$eventResource->hasFailedEvents($this)
                && ($eventResource->hasUnprocessedEvents($this) && $processStatus == self::STATUS_PENDING
                    || $this->getForcePartialReindex())
            ) {
                Mage_Index_Model_Resource_Abstract::runWithTmpTableLock(function () use ($eventsCollection): void {
                    $this->_getResource()->beginTransaction();
                    try {
                        $this->_processEventsCollection($eventsCollection, false);
                        $this->_getResource()->commit();
                    } catch (Throwable $e) {
                        $this->_getResource()->rollBack();
                        throw $e;
                    }
                }, $this->getIndexer()->usesTmpTables());
            } else {
                //Update existing events since we'll do reindexAll
                $eventResource->updateProcessEvents($this);
                \Maho\Profiler::start('index.reindex', [
                    'index.code' => (string) $this->getIndexerCode(),
                    'index.name' => $this->getIndexer()->getName(),
                ]);
                try {
                    $this->getIndexer()->reindexAll();
                } finally {
                    \Maho\Profiler::stop('index.reindex');
                }
                $adapter->optimizeStatistics();
            }

            if ($eventResource->hasFailedEvents($this)
                || $this->getMode() == self::MODE_MANUAL && $eventResource->hasUnprocessedEvents($this)
            ) {
                $this->_getResource()->updateStatus($this, self::STATUS_REQUIRE_REINDEX);
            } else {
                $this->_getResource()->endProcess($this);
            }
        } catch (Throwable $e) {
            // An indexer can leave its transaction open, and the new status would be lost with that transaction
            while ($adapter->getTransactionLevel() > $transactionLevel) {
                $adapter->rollBack();
            }
            $this->_getResource()->failProcess($this);
            throw $e;
        } finally {
            // Write the status first: another run can start when the lock is free
            $this->unlock();
        }
        Mage::dispatchEvent('after_reindex_process_' . $this->getIndexerCode());
        return $this;
    }

    /**
     * Reindex all data what this process responsible is
     * Check and using depends processes
     *
     * @throws Exception
     */
    public function reindexEverything(): static
    {
        if ($this->getData('runed_reindexall')) {
            return $this;
        }

        /** @var Mage_Index_Model_Resource_Event $eventResource */
        $eventResource = Mage::getResourceSingleton('index/event');
        $this->setForcePartialReindex($eventResource->hasUnprocessedEvents($this) && $this->getStatus() == self::STATUS_PENDING);

        if ($this->getDepends()) {
            /** @var Mage_Index_Model_Indexer $indexer */
            $indexer = Mage::getSingleton('index/indexer');
            foreach ($this->getDepends() as $code) {
                $process = $indexer->getProcessByCode($code);
                if ($process) {
                    $process->reindexEverything();
                }
            }
        }

        $this->setData('runed_reindexall', true);
        return $this->reindexAll();
    }

    /**
     * Process event with assigned indexer object
     */
    public function processEvent(Mage_Index_Model_Event $event): static
    {
        if (!$this->matchEvent($event)) {
            return $this;
        }
        if ($this->getMode() == self::MODE_MANUAL) {
            $this->changeStatus(self::STATUS_REQUIRE_REINDEX);
            return $this;
        }

        $this->_getResource()->updateProcessStartDate($this);
        $this->_setEventNamespace($event);
        $isError = false;

        try {
            $this->getIndexer()->processEvent($event);
        } catch (Exception $e) {
            Mage::logException($e);
            $this->changeStatus(self::STATUS_REQUIRE_REINDEX);
            $isError = true;
        }
        $event->resetData();
        $this->_resetEventNamespace($event);
        $this->_getResource()->updateProcessEndDate($this);
        $event->addProcessId($this->getId(), $isError ? self::EVENT_STATUS_ERROR : self::EVENT_STATUS_DONE);

        return $this;
    }

    /**
     * Get Indexer strategy object
     *
     * @throws Mage_Core_Exception
     */
    public function getIndexer(): ?Mage_Index_Model_Indexer_Abstract
    {
        if ($this->_indexer === null) {
            $code = $this->_getData('indexer_code');
            if (!$code) {
                Mage::throwException(Mage::helper('index')->__('Indexer code is not defined.'));
            }
            $xmlPath = self::XML_PATH_INDEXER_DATA . '/' . $code;
            $config = Mage::getConfig()->getNode($xmlPath);
            if (!$config || empty($config->model)) {
                Mage::throwException(Mage::helper('index')->__('Indexer model is not defined.'));
            }
            $model = Mage::getModel((string) $config->model);
            if ($model instanceof Mage_Index_Model_Indexer_Abstract) {
                $this->_indexer = $model;
            } else {
                Mage::throwException(Mage::helper('index')->__('Indexer model should extend Mage_Index_Model_Indexer_Abstract.'));
            }
        }
        return $this->_indexer;
    }

    /**
     * Index pending events addressed to the process
     */
    public function indexEvents(?string $entity = null, ?string $type = null): static
    {
        /**
         * Check if process indexer can match entity code and action type
         */
        if ($entity !== null && $type !== null) {
            if (!$this->getIndexer()->matchEntityAndType($entity, $type)) {
                return $this;
            }
        }

        if ($this->getMode() == self::MODE_MANUAL) {
            return $this;
        }

        if ($this->isLocked()) {
            return $this;
        }

        $this->lock();
        try {
            /**
             * Prepare events collection
             */
            $eventsCollection = $this->getUnprocessedEventsCollection();
            if ($entity !== null) {
                $eventsCollection->addEntityFilter($entity);
            }
            if ($type !== null) {
                $eventsCollection->addTypeFilter($type);
            }

            $this->_processEventsCollection($eventsCollection);
            $this->unlock();
        } catch (Throwable $e) {
            $this->unlock();
            throw $e;
        }
        return $this;
    }

    protected function _processEventsCollection(
        Mage_Index_Model_Resource_Event_Collection $eventsCollection,
        bool $skipUnmatched = true,
    ): static {
        $indexer = $this->getIndexer();
        $batchSize = $indexer->supportsBatchEvents() && $this->getMode() != self::MODE_MANUAL
            ? $indexer->getBatchSize()
            : 0;
        $batch = [];
        $entityIds = [];

        // We can't reload the collection because of transaction
        while ($event = $eventsCollection->fetchItem()) {
            /** @var Mage_Index_Model_Event $event */
            $ids = $batchSize ? $this->_getBatchEntityIds($event) : null;
            if ($ids !== null) {
                $batch[] = $event;
                array_push($entityIds, ...array_values($ids));
                if (count($batch) >= $batchSize || count($entityIds) >= $batchSize) {
                    $this->_processEventBatch($batch, $entityIds, $skipUnmatched);
                    $batch = [];
                    $entityIds = [];
                }
                continue;
            }

            // An event that cannot join the batch runs after the events that came before it
            $this->_processEventBatch($batch, $entityIds, $skipUnmatched);
            $batch = [];
            $entityIds = [];
            $this->_processCollectedEvent($event, $skipUnmatched);
        }
        $this->_processEventBatch($batch, $entityIds, $skipUnmatched);

        return $this;
    }

    /**
     * Process one event of a collection, and save its status
     */
    protected function _processCollectedEvent(Mage_Index_Model_Event $event, bool $skipUnmatched): void
    {
        try {
            $this->processEvent($event);
            if (!$skipUnmatched) {
                $eventProcessIds = $event->getProcessIds();
                if (!isset($eventProcessIds[$this->getId()])) {
                    $event->addProcessId($this->getId());
                }
            }
        } catch (Exception $e) {
            Mage::logException($e);
            $this->changeStatus(self::STATUS_REQUIRE_REINDEX);
            $event->addProcessId($this->getId(), self::EVENT_STATUS_ERROR);
        }
        $event->save();
    }

    /**
     * Return the entity ids of $event for a batch, or null when $event must run alone
     *
     * @return array<int|string>|null
     */
    protected function _getBatchEntityIds(Mage_Index_Model_Event $event): ?array
    {
        if (!$this->matchEvent($event)) {
            return null;
        }
        $this->_setEventNamespace($event);
        try {
            $ids = $this->getIndexer()->getBatchEntityIds($event);
        } finally {
            $this->_resetEventNamespace($event);
        }
        // A large mass action keeps its own rule, which can choose a full reindex
        return $ids !== null && count($ids) > $this->getIndexer()->getBatchSize() ? null : $ids;
    }

    /**
     * Reindex the entities of $events in one call, then mark each event done. When the call
     * fails, process each event alone, so that each one gets its own status.
     *
     * @param Mage_Index_Model_Event[] $events
     * @param array<int|string> $entityIds
     */
    protected function _processEventBatch(array $events, array $entityIds, bool $skipUnmatched): void
    {
        if ($events === []) {
            return;
        }

        $entityIds = array_values(array_unique(array_map(intval(...), $entityIds)));
        try {
            $this->_getResource()->updateProcessStartDate($this);
            if ($entityIds !== []) {
                $this->getIndexer()->processBatch($entityIds);
            }
            $this->_getResource()->updateProcessEndDate($this);
        } catch (Exception $e) {
            Mage::logException($e);
            foreach ($events as $event) {
                $this->_processCollectedEvent($event, $skipUnmatched);
            }
            return;
        }

        foreach ($events as $event) {
            $this->_setEventNamespace($event);
            $event->resetData();
            $this->_resetEventNamespace($event);
            $event->addProcessId($this->getId(), self::EVENT_STATUS_DONE);
            $event->save();
        }
    }

    /**
     * Update status process/event association
     */
    public function updateEventStatus(Mage_Index_Model_Event $event, string $status): static
    {
        $this->_getResource()->updateEventStatus((int) $this->getId(), (int) $event->getId(), $status);
        return $this;
    }

    public function getProcessLockName(): string
    {
        return 'index_process_' . $this->getId();
    }

    /**
     * Returns the named-lock service.
     */
    protected function _getLockInstance(): Mage_Core_Model_Lock
    {
        return Mage::getSingleton('core/lock');
    }

    /**
     * Lock process without blocking.
     * This method allow to protect multiple process running and fast lock validation.
     */
    public function lock(): static
    {
        $this->_getLockInstance()->acquire($this->getProcessLockName());
        return $this;
    }

    /**
     * Lock and block process.
     * If new instance of the process will try validate locking state
     * script will wait until process will be unlocked
     */
    public function lockAndBlock(): static
    {
        $this->_getLockInstance()->acquire($this->getProcessLockName(), true);
        return $this;
    }

    /**
     * Unlock process
     */
    public function unlock(): static
    {
        $this->_getLockInstance()->release($this->getProcessLockName());
        return $this;
    }

    /**
     * Check if process is locked
     */
    public function isLocked(): bool
    {
        return $this->_getLockInstance()->isHeld($this->getProcessLockName());
    }

    /**
     * Change process status
     */
    public function changeStatus(string $status): static
    {
        Mage::dispatchEvent('index_process_change_status', [
            'process' => $this,
            'status' => $status,
        ]);
        $this->_getResource()->updateStatus($this, $status);
        return $this;
    }

    /**
     * Get list of process mode options
     *
     * @return array<string, string>
     */
    public function getModesOptions(): array
    {
        return [
            self::MODE_REAL_TIME => Mage::helper('index')->__('Update on Save'),
            self::MODE_MANUAL => Mage::helper('index')->__('Manual Update'),
        ];
    }

    /**
     * Get list of process status options
     *
     * @return array<string, string>
     */
    public function getStatusesOptions(): array
    {
        return [
            self::STATUS_PENDING            => Mage::helper('index')->__('Ready'),
            self::STATUS_RUNNING            => Mage::helper('index')->__('Processing'),
            self::STATUS_REQUIRE_REINDEX    => Mage::helper('index')->__('Reindex Required'),
        ];
    }

    /**
     * Get list of "Update Required" options
     *
     * @return array<int, string>
     */
    public function getUpdateRequiredOptions(): array
    {
        return [
            0 => Mage::helper('index')->__('No'),
            1 => Mage::helper('index')->__('Yes'),
            2 => Mage::helper('index')->__('Yes, an update failed'),
        ];
    }

    /**
     * Retrieve depend indexer codes
     *
     * @return list<string>
     */
    public function getDepends(): array
    {
        $depends = $this->getData('depends');
        if (is_null($depends)) {
            $depends = [];
            $path = self::XML_PATH_INDEXER_DATA . '/' . $this->getIndexerCode();
            $node = Mage::getConfig()->getNode($path);
            if ($node) {
                $data = $node->asArray();
                if (isset($data['depends']) && is_array($data['depends'])) {
                    $depends = array_keys($data['depends']);
                }
            }

            $this->setData('depends', $depends);
        }

        return $depends;
    }

    /**
     * Disable keys in index table
     *
     * @throws Mage_Core_Exception
     */
    public function disableIndexerKeys(): static
    {
        $indexer = $this->getIndexer();
        if ($indexer) {
            $indexer->disableKeys();
        }
        return $this;
    }

    /**
     * Enable keys in index table
     *
     * @throws Mage_Core_Exception
     */
    public function enableIndexerKeys(): static
    {
        $indexer = $this->getIndexer();
        if ($indexer) {
            $indexer->enableKeys();
        }
        return $this;
    }

    /**
     * Process event with locks checking
     */
    public function safeProcessEvent(Mage_Index_Model_Event $event): static
    {
        if ($this->isLocked()) {
            return $this;
        }
        if (!$this->matchEvent($event)) {
            return $this;
        }
        $this->lock();
        try {
            $this->processEvent($event);
            $this->unlock();
        } catch (Throwable $e) {
            $this->unlock();
            throw $e;
        }
        return $this;
    }

    /**
     * @param int|array<int> $entityIds
     */
    public function reindexEntity(int|array $entityIds): self
    {
        if ($this->isLocked()) {
            Mage::throwException(Mage::helper('index')->__('Process is locked.'));
        }

        $this->lock();
        try {
            $this->getIndexer()->reindexEntity($entityIds);
            $this->unlock();
        } catch (Throwable $e) {
            $this->unlock();
            throw $e;
        }

        return $this;
    }

    public function getUnprocessedEventsCollection(): Mage_Index_Model_Resource_Event_Collection
    {
        /** @var Mage_Index_Model_Resource_Event_Collection $eventsCollection */
        $eventsCollection = Mage::getResourceModel('index/event_collection');
        $eventsCollection->addProcessFilter($this, self::EVENT_STATUS_NEW);
        // A batch of events must not overtake an event that was logged before it
        $eventsCollection->getSelect()->order('main_table.event_id ' . \Maho\Db\Select::SQL_ASC);
        return $eventsCollection;
    }

    public function getEndedAt(): ?string
    {
        $value = $this->getData('ended_at');
        return $value === null ? null : (string) $value;
    }

    public function setEndedAt(?string $value): static
    {
        return $this->setData('ended_at', $value);
    }

    public function getForcePartialReindex(): ?bool
    {
        $value = $this->getData('force_partial_reindex');
        return $value === null ? null : (bool) $value;
    }

    public function setForcePartialReindex(?bool $value = true): static
    {
        return $this->setData('force_partial_reindex', $value);
    }

    public function getIndexCode(): ?string
    {
        $value = $this->getData('index_code');
        return $value === null ? null : (string) $value;
    }

    public function getIndexerCode(): ?string
    {
        $value = $this->getData('indexer_code');
        return $value === null ? null : (string) $value;
    }

    public function setIndexerCode(?string $value): static
    {
        return $this->setData('indexer_code', $value);
    }

    public function getMode(): ?string
    {
        $value = $this->getData('mode');
        return $value === null ? null : (string) $value;
    }

    public function setMode(?string $value): static
    {
        return $this->setData('mode', $value);
    }

    public function getStartedAt(): ?string
    {
        $value = $this->getData('started_at');
        return $value === null ? null : (string) $value;
    }

    public function setStartedAt(?string $value): static
    {
        return $this->setData('started_at', $value);
    }

    public function getStatus(): ?string
    {
        $value = $this->getData('status');
        return $value === null ? null : (string) $value;
    }

    public function setStatus(?string $value): static
    {
        return $this->setData('status', $value);
    }

}
