<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

abstract class Mage_Catalog_Model_Resource_Product_Indexer_Abstract extends Mage_Index_Model_Resource_Abstract
{
    /**
     * Retrieve catalog_product attribute instance by attribute code
     */
    protected function _getAttribute(string $attributeCode): Mage_Catalog_Model_Resource_Eav_Attribute
    {
        /** @var Mage_Catalog_Model_Resource_Eav_Attribute $attribute */
        $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, $attributeCode);
        return $attribute;
    }

    /**
     * Add attribute join condition to select and return Maho\Db\Expr
     * attribute value definition
     * If $condition is not empty apply limitation for select
     *
     * @param string $attrCode               the attribute code
     * @param string|Maho\Db\Expr $entity    the entity field or expression for condition
     * @param string|Maho\Db\Expr $store     the store field or expression for condition
     * @param string|Maho\Db\Expr $condition the limitation condition
     * @param bool $required                 if required or has condition used INNER join, else - LEFT
     * @return Maho\Db\Expr                  the attribute value expression
     */
    protected function _addAttributeToSelect(Maho\Db\Select $select, string $attrCode, string|Maho\Db\Expr $entity, string|Maho\Db\Expr $store, string|Maho\Db\Expr|null $condition = null, bool $required = false): Maho\Db\Expr
    {
        $attribute      = $this->_getAttribute($attrCode);
        $attributeId    = $attribute->getAttributeId();
        $attributeTable = $attribute->getBackend()->getTable();
        $adapter        = $this->_getReadAdapter();
        $joinType       = !is_null($condition) || $required ? 'join' : 'joinLeft';

        if ($attribute->isScopeGlobal()) {
            $alias = 'ta_' . $attrCode;
            $select->$joinType(
                [$alias => $attributeTable],
                "{$alias}.entity_id = {$entity} AND {$alias}.attribute_id = {$attributeId}"
                    . " AND {$alias}.store_id = 0",
                [],
            );
            $expression = new Maho\Db\Expr("{$alias}.value");
        } else {
            $dAlias = 'tad_' . $attrCode;
            $sAlias = 'tas_' . $attrCode;

            $select->$joinType(
                [$dAlias => $attributeTable],
                "{$dAlias}.entity_id = {$entity} AND {$dAlias}.attribute_id = {$attributeId}"
                    . " AND {$dAlias}.store_id = 0",
                [],
            );
            $select->joinLeft(
                [$sAlias => $attributeTable],
                "{$sAlias}.entity_id = {$entity} AND {$sAlias}.attribute_id = {$attributeId}"
                    . " AND {$sAlias}.store_id = {$store}",
                [],
            );
            $expression = $adapter->getCheckSql(
                $adapter->getIfNullSql("{$sAlias}.value_id", -1) . ' > 0',
                "{$sAlias}.value",
                "{$dAlias}.value",
            );
        }

        if (!is_null($condition)) {
            $select->where("{$expression}{$condition}");
        }

        return $expression;
    }

    /**
     * Add website data join to select
     * If add default store join also limitation of only has default store website
     * Joined table has aliases
     *  cw for website table,
     *  csg for store group table (joined by website default group)
     *  cs for store table (joined by website default store)
     *
     * @param Maho\Db\Select $select              the select object
     * @param bool $store                           add default store join
     * @param string|Maho\Db\Expr $joinCondition    the limitation for website_id
     */
    protected function _addWebsiteJoinToSelect(Maho\Db\Select $select, bool $store = true, string|Maho\Db\Expr|null $joinCondition = null): Mage_Catalog_Model_Resource_Product_Indexer_Abstract
    {
        if (!is_null($joinCondition)) {
            $joinCondition = 'cw.website_id = ' . $joinCondition;
        }

        $select->join(
            ['cw' => $this->getTable('core/website')],
            $joinCondition,
            [],
        );

        if ($store) {
            $select->join(
                ['csg' => $this->getTable('core/store_group')],
                'csg.group_id = cw.default_group_id',
                [],
            )
            ->join(
                ['cs' => $this->getTable('core/store')],
                'cs.store_id = csg.default_store_id',
                [],
            );
        }

        return $this;
    }

    /**
     * Add join for catalog/product_website table
     * Joined table has alias pw
     *
     * @param Maho\Db\Select $select          the select object
     * @param string|Maho\Db\Expr $website      the limitation of website_id
     * @param string|Maho\Db\Expr $product      the limitation of product_id
     */
    protected function _addProductWebsiteJoinToSelect(Maho\Db\Select $select, string|Maho\Db\Expr $website, string|Maho\Db\Expr $product): Mage_Catalog_Model_Resource_Product_Indexer_Abstract
    {
        $select->join(
            ['pw' => $this->getTable('catalog/product_website')],
            "pw.product_id = {$product} AND pw.website_id = {$website}",
            [],
        );

        return $this;
    }

    /**
     * Return the IDs of the parents of $childIds
     *
     * @param int|string|array<int|string> $childIds the product ID of a child, or the IDs of the children
     * @return list<int>
     */
    public function getRelationsByChild(array|int|string|true|null $childIds): array
    {
        $write = $this->_getWriteAdapter();
        $select = $write->select()
            ->from($this->getTable('catalog/product_relation'), 'parent_id')
            ->where('child_id IN(?)', $childIds);

        return array_map(intval(...), $write->fetchCol($select));
    }

    /**
     * Return the IDs of the children of $parentIds
     *
     * @param int|array<int|string> $parentIds the product ID of a parent, or the IDs of the parents
     * @return list<int>
     */
    public function getRelationsByParent(array|int $parentIds): array
    {
        if (!is_array($parentIds)) {
            $parentIds = [$parentIds];
        }

        $result = [];
        if (!empty($parentIds)) {
            $write = $this->_getWriteAdapter();
            $select = $write->select()
                ->from($this->getTable('catalog/product_relation'), 'child_id')
                ->where('parent_id IN(?)', $parentIds);
            $result = array_map(intval(...), $write->fetchCol($select));
        }

        return $result;
    }
}
