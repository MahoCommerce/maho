<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

/**
 * @extends Mage_Core_Model_Resource_Db_Abstract<Mage_Index_Model_Event>
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Index_Model_Resource_Event extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('index/event', 'event_id');
    }

    /**
     * Check if semilar event exist before start saving data
     * @param Mage_Index_Model_Event $object
     */
    #[\Override]
    protected function _beforeSave(Mage_Core_Model_Abstract $object): static
    {
        /**
         * Check if event already exist and merge previous data
         */
        if (!$object->getId()) {
            $select = $this->_getReadAdapter()->select()
                ->from($this->getMainTable())
                ->where('type=?', $object->getType())
                ->where('entity=?', $object->getEntity());
            if ($object->hasEntityPk()) {
                $select->where('entity_pk=?', $object->getEntityPk());
            }
            $data = $this->_getWriteAdapter()->fetchRow($select);
            if ($data) {
                $object->mergePreviousData($data);
            }
        }
        $object->cleanNewData();
        return parent::_beforeSave($object);
    }

    /**
     * Save assigned processes
     *
     * @param Mage_Index_Model_Event $object
     */
    #[\Override]
    protected function _afterSave(Mage_Core_Model_Abstract $object): static
    {
        $processIds = $object->getProcessIds();
        if (is_array($processIds)) {
            $processTable = $this->getTable('index/process_event');
            if ($processIds === []) {
                $this->_getWriteAdapter()->delete($processTable);
            } else {
                foreach ($processIds as $processId => $processStatus) {
                    if (is_null($processStatus) || $processStatus == Mage_Index_Model_Process::EVENT_STATUS_DONE) {
                        $this->_getWriteAdapter()->delete($processTable, [
                            'process_id = ?' => $processId,
                            'event_id = ?'   => $object->getId(),
                        ]);
                        continue;
                    }
                    $data = [
                        'process_id' => $processId,
                        'event_id'   => $object->getId(),
                        'status'     => $processStatus,
                    ];
                    $this->_getWriteAdapter()->insertOnDuplicate($processTable, $data, ['status']);
                }
            }
        }
        return parent::_afterSave($object);
    }

    /**
     * Update status for events of process
     */
    public function updateProcessEvents(Mage_Index_Model_Process $process, string $status = Mage_Index_Model_Process::EVENT_STATUS_DONE): static
    {
        $whereCondition = ['process_id = ?' => $process->getId()];
        // A done event has no row, as in _afterSave(), so the table does not grow
        if ($status === Mage_Index_Model_Process::EVENT_STATUS_DONE) {
            $this->_getWriteAdapter()->delete($this->getTable('index/process_event'), $whereCondition);
            return $this;
        }
        $this->_getWriteAdapter()->update(
            $this->getTable('index/process_event'),
            ['status' => $status],
            $whereCondition,
        );
        return $this;
    }

    /**
     * Whether $process has an event that is not processed
     */
    public function hasUnprocessedEvents(Mage_Index_Model_Process $process): bool
    {
        return $this->_hasEvents($process, Mage_Index_Model_Process::EVENT_STATUS_NEW);
    }

    /**
     * Whether $process has an event whose indexer threw. Only a full reindex or a new event of the
     * same entity clears it.
     */
    public function hasFailedEvents(Mage_Index_Model_Process $process): bool
    {
        return $this->_hasEvents($process, Mage_Index_Model_Process::EVENT_STATUS_ERROR);
    }

    /**
     * @param Mage_Index_Model_Process::EVENT_STATUS_* $status
     */
    protected function _hasEvents(Mage_Index_Model_Process $process, string $status): bool
    {
        $adapter = $this->_getReadAdapter();
        return (bool) $adapter->fetchOne($adapter->select()
            ->from($this->getTable('index/process_event'), [new Maho\Db\Expr('1')])
            ->where('process_id = ?', $process->getId())
            ->where('status = ?', $status)
            ->limit(1));
    }

    /**
     * Retrieve unprocessed events list by specified process
     *
     * @return list<array<string, DbValue>>
     */
    public function getUnprocessedEvents(Mage_Index_Model_Process $process): array
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getTable('index/process_event'))
            ->where('process_id = ?', $process->getId())
            ->where('status = ?', Mage_Index_Model_Process::EVENT_STATUS_NEW);

        return $this->_getReadAdapter()->fetchAll($select);
    }
}
