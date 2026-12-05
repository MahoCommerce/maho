<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogIndex
 */

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_CatalogIndex_Model_Resource_Price extends Mage_CatalogIndex_Model_Resource_Abstract
{
    /**
     * @var float
     */
    protected $_rate               = 1;

    /**
     * @var int
     */
    protected $_customerGroupId;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalogindex/price', 'index_id');
    }

    /**
     * @param float $rate
     */
    public function setRate($rate): void
    {
        $this->_rate = $rate;
    }

    /**
     * @return float
     */
    public function getRate()
    {
        if (!$this->_rate) {
            $this->_rate = 1;
        }
        return $this->_rate;
    }

    /**
     * @param int $customerGroupId
     */
    public function setCustomerGroupId($customerGroupId): void
    {
        $this->_customerGroupId = $customerGroupId;
    }

    /**
     * @return int
     */
    public function getCustomerGroupId()
    {
        return $this->_customerGroupId;
    }

    /**
     * @param Mage_Eav_Model_Entity_Attribute $attribute
     * @param Maho\Db\Select $entitySelect
     * @return float|int
     */
    public function getMaxValue($attribute, $entitySelect)
    {
        $select = clone $entitySelect;
        $select->reset(Maho\Db\Select::COLUMNS);
        $select->reset(Maho\Db\Select::ORDER);
        $select->reset(Maho\Db\Select::LIMIT_COUNT);
        $select->reset(Maho\Db\Select::LIMIT_OFFSET);

        $select->join(['price_table' => $this->getMainTable()], 'price_table.entity_id=e.entity_id', []);

        if ($attribute->getAttributeCode() == 'price') {
            $select->where('price_table.customer_group_id = ?', $this->getCustomerGroupId());
        }

        $select
            ->columns('MAX(price_table.value)')
            ->where('price_table.website_id = ?', $this->getWebsiteId())
            ->where('price_table.attribute_id = ?', $attribute->getId());

        return (float) $this->_getReadAdapter()->fetchOne($select) * $this->getRate();
    }

    /**
     * @return array<int|string, DbValue> the number of products by price range
     */
    public function getCount(int $range, Mage_Eav_Model_Entity_Attribute $attribute, Maho\Db\Select $entitySelect): array
    {
        $select = clone $entitySelect;
        $select->reset(Maho\Db\Select::COLUMNS);
        $select->reset(Maho\Db\Select::ORDER);
        $select->reset(Maho\Db\Select::LIMIT_COUNT);
        $select->reset(Maho\Db\Select::LIMIT_OFFSET);

        $select->join(['price_table' => $this->getMainTable()], 'price_table.entity_id=e.entity_id', []);

        if ($attribute->getAttributeCode() == 'price') {
            $select->where('price_table.customer_group_id = ?', $this->getCustomerGroupId());
        }

        $fields = ['count' => 'COUNT(DISTINCT price_table.entity_id)', 'range' => "FLOOR(((price_table.value)*{$this->getRate()})/{$range})+1"];

        $select->columns($fields)
            ->group('range')
            ->where('price_table.website_id = ?', $this->getWebsiteId())
            ->where('price_table.attribute_id = ?', $attribute->getId());

        $result = $this->_getReadAdapter()->fetchAll($select);

        $counts = [];
        foreach ($result as $row) {
            $counts[$row['range']] = $row['count'];
        }

        return $counts;
    }

    /**
     * Return the IDs of the products in $entityIdsFilter that have a price in the range $index of the size $range
     *
     * @param list<int> $entityIdsFilter the product IDs
     * @return list<DbValue>
     */
    public function getFilteredEntities(int $range, int $index, Mage_Eav_Model_Entity_Attribute $attribute, array $entityIdsFilter, string $tableName = 'price_table'): array
    {
        $select = $this->_getReadAdapter()->select();
        $select->from([$tableName => $this->getMainTable()], $tableName . '.entity_id');

        $select
            ->distinct(true)
            ->where($tableName . '.entity_id in (?)', $entityIdsFilter)
            ->where($tableName . '.website_id = ?', $this->getWebsiteId())
            ->where($tableName . '.attribute_id = ?', $attribute->getId());

        if ($attribute->getAttributeCode() == 'price') {
            $select->where($tableName . '.customer_group_id = ?', $this->getCustomerGroupId());
        }

        $select->where("(({$tableName}.value)*{$this->getRate()}) >= ?", ($index - 1) * $range);
        $select->where("(({$tableName}.value)*{$this->getRate()}) < ?", $index * $range);

        return $this->_getReadAdapter()->fetchCol($select);
    }

    /**
     * @param Mage_Eav_Model_Resource_Entity_Attribute_Collection $collection
     * @param Mage_Eav_Model_Entity_Attribute $attribute
     * @param int $range
     * @param int $index
     * @param string $tableName
     * @return $this
     */
    public function applyFilterToCollection($collection, $attribute, $range, $index, $tableName = 'price_table')
    {
        /**
         * Distinct required for removing duplicates in case when we have grouped products
         * which contain multiple rows for one product id
         */
        $collection->getSelect()->distinct(true);
        $tableName = $tableName . '_' . $attribute->getAttributeCode();
        $collection->getSelect()->joinLeft(
            [$tableName => $this->getMainTable()],
            $tableName . '.entity_id=e.entity_id',
            [],
        );

        $collection->getSelect()
            ->where($tableName . '.website_id = ?', $this->getWebsiteId())
            ->where($tableName . '.attribute_id = ?', $attribute->getId());

        if ($attribute->getAttributeCode() == 'price') {
            $collection->getSelect()->where($tableName . '.customer_group_id = ?', $this->getCustomerGroupId());
        }

        $collection->getSelect()->where("(({$tableName}.value)*{$this->getRate()}) >= ?", ($index - 1) * $range);
        $collection->getSelect()->where("(({$tableName}.value)*{$this->getRate()}) < ?", $index * $range);

        return $this;
    }

    /**
     * @param list<int> $ids the product IDs
     * @return list<array<string, DbValue>> one row for each product, with the keys entity_id (the product ID), value (the lowest price) and tax_class_id
     */
    public function getMinimalPrices(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $select = $this->_getReadAdapter()->select();
        $select->from(
            ['price_table' => $this->getTable('catalogindex/minimal_price')],
            ['price_table.entity_id', 'value' => '(price_table.value)', 'tax_class_id' => '(price_table.tax_class_id)'],
        )
            ->where('price_table.entity_id in (?)', $ids)
            ->where('price_table.website_id = ?', $this->getWebsiteId())
            ->where('price_table.customer_group_id = ?', $this->getCustomerGroupId());
        return $this->_getReadAdapter()->fetchAll($select);
    }
}
