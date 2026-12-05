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
 * @phpstan-import-type MinimalPrice from Mage_CatalogIndex_Model_Data_Abstract
 * @phpstan-import-type TierPriceRow from Mage_CatalogIndex_Model_Data_Abstract
 */
class Mage_CatalogIndex_Model_Resource_Data_Abstract extends Mage_Core_Model_Resource_Db_Abstract
{
    /**
     * Link select object
     *
     * @var Maho\Db\Select
     */
    protected $_linkSelect           = null;

    /**
     * Set link select
     *
     * @param Maho\Db\Select $select
     * @return $this
     */
    protected function _setLinkSelect($select)
    {
        $this->_linkSelect = $select;
        return $this;
    }

    /**
     * Get link select
     *
     * @return Maho\Db\Select $select
     */
    protected function _getLinkSelect()
    {
        return $this->_linkSelect;
    }

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product', 'entity_id');
    }

    /**
     * Retrieve specified attribute data for specified products from specified store
     *
     * @param list<int|string>|string $products the product IDs, or an SQL expression that gives them
     * @param list<int> $attributes
     * @return list<array<string, DbValue>>
     */
    public function getAttributeData(array|string $products, array $attributes, int $store): array
    {
        $suffixes = ['decimal', 'varchar', 'int', 'text', 'datetime'];
        if (!is_array($products)) {
            $products = new Maho\Db\Expr($products);
        }
        $result = [];
        $attributeList = $this->_getReadAdapter()->quote($attributes);
        foreach ($suffixes as $suffix) {
            $tableName = "{$this->getTable('catalog/product')}_{$suffix}";
            $condition = "product.entity_id = c.entity_id AND c.store_id = {$store} AND c.attribute_id = d.attribute_id";
            $defaultCondition = 'product.entity_id = d.entity_id AND d.store_id = 0';
            $fields = [
                'entity_id',
                'type_id',
                'attribute_id'  => new Maho\Db\Expr('CASE WHEN c.value_id > 0 THEN c.attribute_id ELSE d.attribute_id END'),
                'value'         => new Maho\Db\Expr('CASE WHEN c.value_id > 0 THEN c.value ELSE d.value END'),
            ];

            $select = $this->_getReadAdapter()->select()
                ->from(['product' => $this->getTable('catalog/product')], $fields)
                ->where('product.entity_id in (?)', $products)
                ->joinRight(['d' => $tableName], $defaultCondition, [])
                ->joinLeft(['c' => $tableName], $condition, [])
                ->where(
                    "c.attribute_id IN ({$attributeList}) OR d.attribute_id IN ({$attributeList})",
                    null,
                    Maho\Db\Select::TYPE_CONDITION,
                );
            $part = $this->_getReadAdapter()->fetchAll($select);

            if (is_array($part)) {
                $result = array_merge($result, $part);
            }
        }

        return $result;
    }

    /**
     * Returns an array of product children/parents
     *
     * @param int|list<int|string> $id
     * @param array<string, int|string> $additionalWheres
     * @return list<int>
     */
    public function fetchLinkInformation(int $store, string $table, string $idField, string $whereField, int|array $id, array $additionalWheres = []): array
    {
        $idsConditionSymbol = '= ?';
        if (is_array($id)) {
            $idsConditionSymbol = 'in (?)';
        }

        $select = $this->_getReadAdapter()->select();
        $select->from(['l' => $this->getTable($table)], ["l.{$idField}"])
            ->where("l.{$whereField} {$idsConditionSymbol}", $id);
        foreach ($additionalWheres as $field => $condition) {
            $select->where("l.$field = ?", $condition);
        }

        // add status filter
        $this->_addAttributeFilter(
            $select,
            'status',
            'l',
            $idField,
            $store,
            Mage_Catalog_Model_Product_Status::STATUS_ENABLED,
        );
        // add website filter
        if ($websiteId = Mage::app()->getStore($store)->getWebsiteId()) {
            $select->join(
                ['w' => $this->getTable('catalog/product_website')],
                "l.{$idField}=w.product_id AND w.website_id={$websiteId}",
                [],
            );
        }

        $this->_setLinkSelect($select);
        $this->_prepareLinkFetchSelect($store, $table, $idField, $whereField, $id, $additionalWheres);

        return array_map(intval(...), $this->_getWriteAdapter()->fetchCol($this->_getLinkSelect()));
    }

    /**
     * Prepare select statement before 'fetchLinkInformation' function result fetch
     *
     * @param int|list<int|string> $id
     * @param array<string, int|string> $additionalWheres
     */
    protected function _prepareLinkFetchSelect(int $store, string $table, string $idField, string $whereField, int|array $id, array $additionalWheres = []): void {}

    /**
     * Return minimal prices for specified products
     *
     * @param list<int|string> $products
     * @param list<int> $priceAttributes
     * @return list<MinimalPrice>
     */
    public function getMinimalPrice(array $products, array $priceAttributes, int $store): array
    {
        $website = Mage::app()->getStore($store)->getWebsiteId();

        $fields = ['customer_group_id', 'minimal_value' => 'MIN(value)'];
        $select = $this->_getReadAdapter()->select()
            ->from(['base' => $this->getTable('catalogindex/price')], $fields)
            ->where('base.entity_id in (?)', $products)
            ->where('base.attribute_id in (?)', $priceAttributes)
            ->where('base.website_id = ?', $website)
            ->group('base.customer_group_id');
        return $this->_getReadAdapter()->fetchAll($select);
    }

    /**
     * Return the tier prices of $products in $website
     *
     * @param list<int> $products the product IDs
     * @return list<TierPriceRow>
     */
    public function getTierPrices(array $products, int $website): array
    {
        $fields = [
            'entity_id',
            'type_id',
            'c.customer_group_id',
            'c.qty',
            'c.value',
            'c.all_groups',
        ];
        $condition = 'product.entity_id = c.entity_id';

        $select = $this->_getReadAdapter()->select()
            ->from(['product' => $this->getTable('catalog/product')], $fields)
            ->joinLeft(['c' => "{$this->getTable('catalog/product')}_tier_price"], $condition, [])
            ->where('product.entity_id in (?)', $products);
        if (Mage::helper('catalog')->isPriceGlobal()) {
            $select->where('c.website_id=?', 0);
        } elseif (Mage::app()->getWebsite($website)->getBaseCurrencyCode() != Mage::app()->getBaseCurrencyCode()) {
            $select->where('c.website_id=?', $website);
        } else {
            $select->where('c.website_id IN(?)', [0, $website]);
        }

        return $this->_getReadAdapter()->fetchAll($select);
    }

    /**
     * Add attribute filter to select
     *
     * @param string $table the main table name or alias
     * @param string $field entity_id field name
     * @param int|string|list<int|string> $value the filter value
     */
    protected function _addAttributeFilter(\Maho\Db\Select $select, string $attributeCode, string $table, string $field, int $store, int|string|array $value): static
    {
        $adapter = $this->_getReadAdapter();
        $attribute = Mage::getSingleton('eav/config')
            ->getAttribute(Mage_Catalog_Model_Product::ENTITY, $attributeCode);
        /** @var Mage_Catalog_Model_Resource_Eav_Attribute $attribute */
        $attributeTable = $attribute->getBackend()->getTable();
        if ($attribute->getBackendType() == 'static') {
            $tableAlias = sprintf('t_%s', $attribute->getAttributeCode());
            $joinCond = implode(' AND ', [
                sprintf('%s.%s = %s.entity_id', $table, $field, $tableAlias),
            ]);
            $select
                ->join(
                    [$tableAlias => $attributeTable],
                    $joinCond,
                    [],
                )
                ->where(sprintf('%s.%s IN(?)', $tableAlias, $attribute->getAttributeCode()), $value);
        } elseif ($attribute->isScopeGlobal()) {
            $tableAlias = sprintf('t_%s', $attribute->getAttributeCode());
            $joinCond = implode(' AND ', [
                sprintf('%s.%s = %s.entity_id', $table, $field, $tableAlias),
                $adapter->quoteInto(sprintf('%s.attribute_id = ?', $tableAlias), $attribute->getAttributeId()),
                $adapter->quoteInto(sprintf('%s.store_id = ?', $tableAlias), 0),
            ]);
            $select
                ->join(
                    [$tableAlias => $attributeTable],
                    $joinCond,
                    [],
                )
                ->where(sprintf('%s.value IN(?)', $tableAlias), $value);
        } else {
            $tableGlobal    = sprintf('t_global_%s', $attribute->getAttributeCode());
            $tableStore     = sprintf('t_store_%s', $attribute->getAttributeCode());
            $joinCondGlobal = implode(' AND ', [
                sprintf('%s.%s = %s.entity_id', $table, $field, $tableGlobal),
                $adapter->quoteInto(sprintf('%s.attribute_id = ?', $tableGlobal), $attribute->getAttributeId()),
                $adapter->quoteInto(sprintf('%s.store_id = ?', $tableGlobal), 0),
            ]);
            $joinCondStore = implode(' AND ', [
                sprintf('%s.entity_id = %s.entity_id', $tableGlobal, $tableStore),
                sprintf('%s.attribute_id = %s.attribute_id', $tableGlobal, $tableStore),
                $adapter->quoteInto(sprintf('%s.store_id = ?', $tableStore), $store),
            ]);
            $whereCond      = sprintf(
                'CASE WHEN %s.value_id > 0 THEN %s.value ELSE %s.value END IN(?)',
                $tableStore,
                $tableStore,
                $tableGlobal,
            );

            $select
                ->join(
                    [$tableGlobal => $attributeTable],
                    $joinCondGlobal,
                    [],
                )
                ->joinLeft(
                    [$tableStore => $attributeTable],
                    $joinCondStore,
                    [],
                )
                ->where($whereCond, $value);
        }

        return $this;
    }
}
