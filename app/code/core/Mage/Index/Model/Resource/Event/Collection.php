<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

class Mage_Index_Model_Resource_Event_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Initialize resource
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('index/event');
    }

    /**
     * Add filter by entity
     */
    public function addEntityFilter(string $entity): static
    {
        $this->addFieldToFilter('entity', $entity);
        return $this;
    }

    /**
     * Add filter by type
     */
    public function addTypeFilter(string $type): static
    {
        $this->addFieldToFilter('type', $type);
        return $this;
    }

    /**
     * Add filter by process and status to events collection
     */
    public function addProcessFilter(Mage_Index_Model_Process $process, ?string $status = null): static
    {
        $this->_joinProcessEventTable();
        $this->addFieldToFilter('process_event.process_id', $process->getId());

        if ($status !== null) {
            $this->addFieldToFilter('process_event.status', $status);
        }
        return $this;
    }

    /**
     * Join index_process_event table to event table
     *
     * @return $this
     */
    protected function _joinProcessEventTable(): static
    {
        if (!$this->getFlag('process_event_table_joined')) {
            $this->getSelect()->join(
                ['process_event' => $this->getTable('index/process_event')],
                'process_event.event_id=main_table.event_id',
                ['process_event_status' => 'status'],
            );
            $this->setFlag('process_event_table_joined', true);
        }
        return $this;
    }

    /**
     * Reset collection state
     *
     * @return $this
     */
    public function reset(): static
    {
        $this->_totalRecords = null;
        $this->_data = null;
        $this->_isCollectionLoaded = false;
        $this->_items = [];
        return $this;
    }
}
