<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

class Mage_Index_Model_Indexer
{
    /**
     * Collection of available processes
     *
     * @var Mage_Index_Model_Resource_Process_Collection|null
     */
    protected $_processesCollection;

    /**
     * Whether table changes are allowed
     *
     * @var bool
     */
    protected $_allowTableChanges = true;

    /**
     * Current processing event(s)
     * In array case it should be [Entity type, Event type]
     *
     * @var Mage_Index_Model_Event|array{0: ?string, 1: ?string}|null
     */
    protected Mage_Index_Model_Event|array|null $_currentEvent = null;

    /**
     * Array of errors
     *
     * @var list<string>
     */
    protected array $_errors = [];

    /**
     * Class constructor. Initialize index processes based on configuration
     */
    public function __construct()
    {
        $this->getProcessesCollection();
    }

    /**
     * Get collection of all available processes
     *
     * @return Mage_Index_Model_Resource_Process_Collection
     */
    public function getProcessesCollection()
    {
        $this->_processesCollection ??= Mage::getResourceModel('index/process_collection');
        return $this->_processesCollection;
    }

    /**
     * Get index process by specific id
     *
     * @param int $processId
     * @return Mage_Index_Model_Process | false
     */
    public function getProcessById($processId)
    {
        foreach ($this->getProcessesCollection() as $process) {
            if ($process->getId() == $processId) {
                return $process;
            }
        }
        return false;
    }

    /**
     * Get index process by specific code
     *
     * @param string $code
     * @return Mage_Index_Model_Process|false
     */
    public function getProcessByCode($code)
    {
        foreach ($this->getProcessesCollection() as $process) {
            if ($process->getIndexerCode() == $code) {
                return $process;
            }
        }
        return false;
    }

    /**
     * Function returns array of indexer's process with order by sort_order field
     *
     * @param list<string> $codes
     * @return array<string, Mage_Index_Model_Process>
     */
    public function getProcessesCollectionByCodes(array $codes): array
    {
        $processes = [];
        $this->_errors = [];
        foreach ($codes as $code) {
            $process = $this->getProcessByCode($code);
            if (!$process) {
                $this->_errors[] = sprintf('Warning: Unknown indexer with code %s', trim($code));
                continue;
            }
            $processes[$process->getIndexerCode()] = $process;
        }
        return $processes;
    }

    /**
     * Return true if model has errors
     *
     * @return bool
     */
    public function hasErrors()
    {
        return (bool) count($this->_errors);
    }

    /**
     * Return array of errors
     *
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->_errors;
    }

    /**
     * Indexing all pending events.
     * Events set can be limited by event entity and type
     *
     * @param   null | string $entity
     * @param   null | string $type
     * @throws Exception
     * @return  Mage_Index_Model_Indexer
     */
    public function indexEvents($entity = null, $type = null)
    {
        Mage::dispatchEvent('start_index_events' . $this->_getEventTypeName($entity, $type));

        /** @var Mage_Index_Model_Resource_Process $resourceModel */
        $resourceModel = Mage::getResourceSingleton('index/process');

        $allowTableChanges = $this->_allowTableChanges && !$resourceModel->isInTransaction();
        if ($allowTableChanges) {
            $this->_currentEvent = [$entity, $type];
            $this->_changeKeyStatus(false);
        }

        $needsLock = $this->_anyProcessUsesTmpTables(fn(Mage_Index_Model_Process $process): bool => $process->matchEntityAndType($entity, $type));
        Mage_Index_Model_Resource_Abstract::runWithTmpTableLock(function () use ($resourceModel, $entity, $type): void {
            $resourceModel->beginTransaction();
            $this->_allowTableChanges = false;
            try {
                $this->_runAll('indexEvents', [$entity, $type]);
                $resourceModel->commit();
            } catch (Exception $e) {
                $resourceModel->rollBack();
                throw $e;
            }
        }, $needsLock);
        if ($allowTableChanges) {
            $this->_allowTableChanges = true;
            $this->_changeKeyStatus(true);
            $this->_currentEvent = null;
        }
        Mage::dispatchEvent('end_index_events' . $this->_getEventTypeName($entity, $type));
        return $this;
    }

    /**
     * Index one event by all processes
     *
     * @return  Mage_Index_Model_Indexer
     */
    public function indexEvent(Mage_Index_Model_Event $event)
    {
        $this->_runAll('safeProcessEvent', [$event]);
        return $this;
    }

    /**
     * Register event in each indexing process process
     *
     * @return $this
     */
    public function registerEvent(Mage_Index_Model_Event $event)
    {
        $this->_runAll('register', [$event]);
        return $this;
    }

    /**
     * Create new event log and register event in all processes
     *
     * @param   string $entityType
     * @param   string $eventType
     * @param   bool $doSave
     * @return  Mage_Index_Model_Event
     */
    public function logEvent(\Maho\DataObject $entity, $entityType, $eventType, $doSave = true)
    {
        $event = Mage::getModel('index/event')
            ->setEntity($entityType)
            ->setType($eventType)
            ->setDataObject($entity)
            ->setEntityPk($entity->getId());

        $this->registerEvent($event);
        if ($doSave) {
            $event->save();
        }
        return $event;
    }

    /**
     * Create new event log and register event in all processes.
     * Initiate events indexing procedure.
     *
     * @param   string $entityType
     * @param   string $eventType
     * @throws Exception|Throwable
     */
    public function processEntityAction(\Maho\DataObject $entity, $entityType, $eventType): Mage_Index_Model_Indexer
    {
        $event = $this->logEvent($entity, $entityType, $eventType, false);
        /**
         * Index and save event just in case if some process matched it
         */
        $processIds = $event->getProcessIds();
        if ($processIds) {
            Mage::dispatchEvent('start_process_event' . $this->_getEventTypeName($entityType, $eventType));

            /** @var Mage_Index_Model_Resource_Process $resourceModel */
            $resourceModel = Mage::getResourceSingleton('index/process');

            $allowTableChanges = $this->_allowTableChanges && !$resourceModel->isInTransaction();
            if ($allowTableChanges) {
                $this->_currentEvent = $event;
                $this->_changeKeyStatus(false);
            }

            $needsLock = $this->_anyProcessUsesTmpTables(fn(Mage_Index_Model_Process $process): bool => isset($processIds[$process->getId()]));
            Mage_Index_Model_Resource_Abstract::runWithTmpTableLock(function () use ($resourceModel, $event, $allowTableChanges): void {
                $resourceModel->beginTransaction();
                $this->_allowTableChanges = false;
                try {
                    $this->indexEvent($event);
                    $resourceModel->commit();
                } catch (Exception $e) {
                    $resourceModel->rollBack();
                    if ($allowTableChanges) {
                        $this->_allowTableChanges = true;
                        $this->_changeKeyStatus(true);
                        $this->_currentEvent = null;
                    }
                    throw $e;
                }
            }, $needsLock);
            if ($allowTableChanges) {
                $this->_allowTableChanges = true;
                $this->_changeKeyStatus(true);
                $this->_currentEvent = null;
            }
            $event->save();
            Mage::dispatchEvent('end_process_event' . $this->_getEventTypeName($entityType, $eventType));
        }
        return $this;
    }

    /**
     * Tell if a process that $filter accepts uses the shared _tmp tables in a partial reindex
     *
     * @param Closure(Mage_Index_Model_Process): bool $filter
     */
    protected function _anyProcessUsesTmpTables(Closure $filter): bool
    {
        foreach ($this->getProcessesCollection() as $process) {
            if ($filter($process)
                && $process->getMode() !== Mage_Index_Model_Process::MODE_MANUAL
                && $process->getIndexer()->usesTmpTables()
            ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Run all processes method with parameters
     * Run by depends priority
     * Not recursive call is not implement
     *
     * @param list<Mage_Index_Model_Event|string|null> $args
     */
    protected function _runAll(string $method, array $args): void
    {
        $checkLocks = $method != 'register';
        $processed = [];
        foreach ($this->getProcessesCollection() as $process) {
            $code = $process->getIndexerCode();
            if (in_array($code, $processed)) {
                continue;
            }
            $hasLocks = false;

            if ($process->getDepends()) {
                foreach ($process->getDepends() as $processCode) {
                    $dependProcess = $this->getProcessByCode($processCode);
                    if ($dependProcess && !in_array($processCode, $processed)) {
                        if ($checkLocks && $dependProcess->isLocked()) {
                            $hasLocks = true;
                        } else {
                            call_user_func_array([$dependProcess, $method], $args);
                            if ($checkLocks && $dependProcess->getMode() == Mage_Index_Model_Process::MODE_MANUAL) {
                                $hasLocks = true;
                            } else {
                                $processed[] = $processCode;
                            }
                        }
                    }
                }
            }

            if (!$hasLocks) {
                call_user_func_array([$process, $method], $args);
                $processed[] = $code;
            }
        }
    }

    /**
     * Enable/Disable keys in index tables
     *
     * @param bool $enable
     * @return $this
     */
    protected function _changeKeyStatus($enable = true)
    {
        $processed = [];
        foreach ($this->getProcessesCollection() as $process) {
            $code = $process->getIndexerCode();
            if (in_array($code, $processed)) {
                continue;
            }

            if ($process->getDepends()) {
                foreach ($process->getDepends() as $processCode) {
                    $dependProcess = $this->getProcessByCode($processCode);
                    if ($dependProcess && !in_array($processCode, $processed)) {
                        if ($this->_changeProcessKeyStatus($dependProcess, $enable)) {
                            $processed[] = $processCode;
                        }
                    }
                }
            }

            if ($this->_changeProcessKeyStatus($process, $enable)) {
                $processed[] = $code;
            }
        }

        return $this;
    }

    /**
     * Check if the event will be processed and disable/enable keys in index tables
     *
     * @param mixed|Mage_Index_Model_Process $process
     * @param bool $enable
     * @return bool
     */
    protected function _changeProcessKeyStatus($process, $enable = true)
    {
        $event = $this->_currentEvent;
        if ($process instanceof Mage_Index_Model_Process
            && $process->getMode() !== Mage_Index_Model_Process::MODE_MANUAL
            && !$process->isLocked()
            && (
                is_null($event)
                || ($event instanceof Mage_Index_Model_Event && $process->matchEvent($event))
                || (is_array($event) && $process->matchEntityAndType($event[0], $event[1]))
            )
        ) {
            if ($enable) {
                $process->enableIndexerKeys();
            } else {
                $process->disableIndexerKeys();
            }
            return true;
        }
        return false;
    }

    /**
     * Allow DDL operations while indexing
     *
     * @return $this
     */
    public function allowTableChanges()
    {
        $this->_allowTableChanges = true;
        return $this;
    }

    /**
     * Disallow DDL operations while indexing
     *
     * @return $this
     */
    public function disallowTableChanges()
    {
        $this->_allowTableChanges = false;
        return $this;
    }

    /**
     * Get event type name
     *
     * @param null|string $entityType
     * @param null|string $eventType
     * @return string
     */
    protected function _getEventTypeName($entityType = null, $eventType = null)
    {
        $eventName = $entityType . '_' . $eventType;
        $eventName = trim($eventName, '_');
        if (!empty($eventName)) {
            $eventName = '_' . $eventName;
        }
        return $eventName;
    }
}
