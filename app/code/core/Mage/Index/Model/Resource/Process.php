<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

class Mage_Index_Model_Resource_Process extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('index/process', 'process_id');
    }

    /**
     * Update process/event association row status
     *
     * @param int $processId
     * @param int $eventId
     * @param string $status
     * @return $this
     */
    public function updateEventStatus($processId, $eventId, $status): static
    {
        $adapter = $this->_getWriteAdapter();
        $condition = [
            'process_id = ?' => $processId,
            'event_id = ?'   => $eventId,
        ];
        $adapter->update($this->getTable('index/process_event'), ['status' => $status], $condition);
        return $this;
    }

    /**
     * Register process end
     *
     * @return $this
     */
    public function endProcess(Mage_Index_Model_Process $process): static
    {
        $data = [
            'status'    => Mage_Index_Model_Process::STATUS_PENDING,
            'ended_at'  => Mage::app()->getLocale()->formatDateForDb('now'),
        ];
        $this->_updateProcessData($process->getId(), $data);
        return $this;
    }

    /**
     * Register process start
     *
     * @return $this
     */
    public function startProcess(Mage_Index_Model_Process $process): static
    {
        $data = [
            'status'        => Mage_Index_Model_Process::STATUS_RUNNING,
            'started_at'    => Mage::app()->getLocale()->formatDateForDb('now'),
        ];
        $this->_updateProcessData($process->getId(), $data);
        return $this;
    }

    /**
     * Register process fail
     *
     * @return $this
     */
    public function failProcess(Mage_Index_Model_Process $process): static
    {
        $data = [
            'status'   => Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX,
            'ended_at' => Mage::app()->getLocale()->formatDateForDb('now'),
        ];
        $this->_updateProcessData($process->getId(), $data);
        return $this;
    }

    /**
     * Update process status field
     *
     * @param Mage_Index_Model_Process $process
     * @param string $status
     * @return $this
     */
    public function updateStatus($process, $status): static
    {
        $data = ['status' => $status];
        $this->_updateProcessData($process->getId(), $data);
        return $this;
    }

    /**
     * Updates process data
     *
     * @param array{status?: string, started_at?: string, ended_at?: string} $data
     */
    protected function _updateProcessData(int|string $processId, array $data): static
    {
        $bind = ['process_id=?' => $processId];
        $this->_getWriteAdapter()->update($this->getMainTable(), $data, $bind);

        return $this;
    }

    /**
     * Update process start date
     *
     * @return $this
     */
    public function updateProcessStartDate(Mage_Index_Model_Process $process): static
    {
        $this->_updateProcessData($process->getId(), ['started_at' => Mage::app()->getLocale()->formatDateForDb('now')]);
        return $this;
    }

    /**
     * Update process end date
     *
     * @return $this
     */
    public function updateProcessEndDate(Mage_Index_Model_Process $process): static
    {
        $this->_updateProcessData($process->getId(), ['ended_at' => Mage::app()->getLocale()->formatDateForDb('now')]);
        return $this;
    }

    /**
     * Whether transaction is already started
     */
    public function isInTransaction(): bool
    {
        return $this->_getWriteAdapter()->getTransactionLevel() > 0;
    }
}
