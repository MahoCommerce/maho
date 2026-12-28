<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Reports
 */

declare(strict_types=1);

class Mage_Reports_Model_Resource_Event extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('reports/event', 'event_id');
    }

    /**
     * Update customer type after customer login
     *
     * @param array<int|string, int|string> $types The IDs of the event types to update
     */
    public function updateCustomerType(Mage_Reports_Model_Event $model, ?int $visitorId, ?int $customerId, array $types = []): static
    {
        if ($types !== []) {
            $this->_getWriteAdapter()->update(
                $this->getMainTable(),
                ['subject_id' => (int) $customerId, 'subtype' => 0],
                [
                    'subject_id = ?'      => (int) $visitorId,
                    'subtype = ?'         => 1,
                    'event_type_id IN(?)' => $types,
                ],
            );
        }
        return $this;
    }

    /**
     * Add events log to a collection
     * The collection id field is used without correlation, so it must be unique.
     * DESC ordering by event will be added to the collection
     *
     * @param list<int|string> $skipIds The IDs of the objects to leave out
     */
    public function applyLogToCollection(
        Mage_Core_Model_Resource_Db_Collection_Abstract|Mage_Eav_Model_Entity_Collection_Abstract $collection,
        int $eventTypeId,
        ?int $eventSubjectId,
        int $subtype,
        array $skipIds = [],
    ): static {
        $idFieldName = $collection->getResource()->getIdFieldName();

        $derivedSelect = $this->getReadConnection()->select()
            ->from(
                $this->getTable('reports/event'),
                ['event_id' => new Maho\Db\Expr('MAX(event_id)'), 'object_id'],
            )
            ->where('event_type_id = ?', $eventTypeId)
            ->where('subject_id = ?', (int) $eventSubjectId)
            ->where('subtype = ?', $subtype)
            ->where('store_id IN(?)', $this->getCurrentStoreIds())
            ->group('object_id');

        if ($skipIds !== []) {
            $derivedSelect->where('object_id NOT IN(?)', $skipIds);
        }

        $collection->getSelect()
            ->joinInner(
                ['evt' => new Maho\Db\Expr("({$derivedSelect})")],
                "{$idFieldName} = evt.object_id",
                [],
            )
            ->order('evt.event_id ' . Maho\Db\Select::SQL_DESC);

        return $this;
    }

    /**
     * Obtain all current store ids, depending on configuration
     *
     * @param array<int|string|null>|null $predefinedStoreIds The store IDs to use in the admin, all the stores when null
     * @return list<int>
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getCurrentStoreIds(?array $predefinedStoreIds = null): array
    {
        $stores = [];
        // get all or specified stores
        if (Mage::app()->getStore()->getId() == 0) {
            if ($predefinedStoreIds !== null) {
                $stores = $predefinedStoreIds;
            } else {
                foreach (Mage::app()->getStores() as $store) {
                    $stores[] = $store->getId();
                }
            }
        } else { // get all stores, required by configuration in current store scope
            $resourceStore = match (Mage::getStoreConfig('catalog/recently_products/scope')) {
                'website' => Mage::app()->getStore()->getWebsite()->getStores(),
                'group' => Mage::app()->getStore()->getGroup()->getStores(),
                default => [Mage::app()->getStore()],
            };

            foreach ($resourceStore as $store) {
                $stores[] = $store->getId();
            }
        }
        return array_map(intval(...), array_values($stores));
    }

    /**
     * Clean report event table
     */
    public function clean(Mage_Reports_Model_Event $object): static
    {
        while (true) {
            $select = $this->_getReadAdapter()->select()
                ->from(['event_table' => $this->getMainTable()], ['event_id'])
                ->joinLeft(
                    ['visitor_table' => $this->getTable('log/visitor')],
                    'event_table.subject_id = visitor_table.visitor_id',
                    [],
                )
                ->where('visitor_table.visitor_id IS NULL')
                ->where('event_table.subtype = ?', 1)
                ->limit(1000);
            $eventIds = $this->_getReadAdapter()->fetchCol($select);

            if ($eventIds === []) {
                break;
            }

            $this->_getWriteAdapter()->delete($this->getMainTable(), ['event_id IN(?)' => $eventIds]);
        }
        return $this;
    }
}
