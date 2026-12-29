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
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Mage_Index_Model_Process>
 */
class Mage_Index_Model_Resource_Process_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    #[\Override]
    protected string $_eventObject = 'process_collection';

    #[\Override]
    protected string $_eventPrefix = 'process_collection';

    /**
     * Initialize resource
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('index/process');
    }

    /**
     * Add count of unprocessed and failed events to process collection
     */
    public function addEventsStats(): static
    {
        $countsSelect = $this->getConnection()
            ->select()
            ->from($this->getTable('index/process_event'), ['process_id', 'events' => 'COUNT(*)'])
            ->where('status IN (?)', [Mage_Index_Model_Process::EVENT_STATUS_NEW, Mage_Index_Model_Process::EVENT_STATUS_ERROR])
            ->group('process_id');
        $this->getSelect()
            ->joinLeft(
                ['e' => $countsSelect],
                'e.process_id=main_table.process_id',
                ['events' => $this->getConnection()->getCheckSql(
                    $this->getConnection()->prepareSqlCondition('e.events', ['null' => null]),
                    '0',
                    'e.events',
                )],
            );
        return $this;
    }
}
