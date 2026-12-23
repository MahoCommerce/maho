<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogIndex
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_CatalogIndex_Model_Resource_Attribute extends Mage_CatalogIndex_Model_Resource_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalogindex/eav', 'index_id');
    }

    /**
     * Return the IDs of the products in $entityFilter that have the value $filter for $attribute
     *
     * @param list<int> $entityFilter the product IDs
     * @return list<DbValue>
     */
    public function getFilteredEntities(Mage_Eav_Model_Entity_Attribute $attribute, string $filter, array $entityFilter): array
    {
        $select = $this->_getReadAdapter()->select();

        $select
            ->from($this->getMainTable(), 'entity_id')
            ->distinct(true)
            ->where('entity_id in (?)', $entityFilter)
            ->where('store_id = ?', $this->getStoreId())
            ->where('attribute_id = ?', $attribute->getId())
            ->where('value = ?', $filter);

        return $this->_getReadAdapter()->fetchCol($select);
    }

    /**
     * @return array<int|string, DbValue> the number of products by value
     */
    public function getCount(Mage_Eav_Model_Entity_Attribute $attribute, Maho\Db\Select $entitySelect): array
    {
        $select = clone $entitySelect;
        $select->reset(Maho\Db\Select::COLUMNS);
        $select->reset(Maho\Db\Select::ORDER);
        $select->reset(Maho\Db\Select::LIMIT_COUNT);
        $select->reset(Maho\Db\Select::LIMIT_OFFSET);

        $fields = ['count' => 'COUNT(attr_index.entity_id)', 'attr_index.value'];

        $select->columns($fields)
            ->join(['attr_index' => $this->getMainTable()], 'attr_index.entity_id=e.entity_id', [])
            ->where('attr_index.store_id = ?', $this->getStoreId())
            ->where('attr_index.attribute_id = ?', $attribute->getId())
            ->group('attr_index.value');

        $select = $select->__toString();
        $result = $this->_getReadAdapter()->fetchAll($select);

        $counts = [];
        foreach ($result as $row) {
            $counts[$row['value']] = $row['count'];
        }
        return $counts;
    }

    public function applyFilterToCollection(Mage_Eav_Model_Resource_Entity_Attribute_Collection $collection, Mage_Eav_Model_Entity_Attribute $attribute, string $value): static
    {
        /**
         * Will be used after SQL review
         */
        $alias = 'attr_index_' . $attribute->getId();
        $collection->getSelect()->join(
            [$alias => $this->getMainTable()],
            $alias . '.entity_id=e.entity_id',
            [],
        )
        ->where($alias . '.store_id = ?', $this->getStoreId())
        ->where($alias . '.attribute_id = ?', $attribute->getId())
        ->where($alias . '.value = ?', $value);
        return $this;
    }
}
