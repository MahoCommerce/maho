<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

class Mage_Catalog_Model_Resource_Layer_Filter_Attribute extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product_index_eav', 'entity_id');
    }

    /**
     * Apply attribute filter to product collection
     *
     * @param int|string|list<int|string> $value single option id, or a list of option ids for a
     *                         multi-select filter (matched with IN(), i.e. OR)
     */
    public function applyFilterToCollection(Mage_Catalog_Model_Layer_Filter_Attribute $filter, int|string|array $value): static
    {
        $collection = $filter->getLayer()->getProductCollection();
        $attribute  = $filter->getAttributeModel();
        $connection = $this->_getReadAdapter();
        $tableAlias = $attribute->getAttributeCode() . '_idx';

        if (is_array($value)) {
            $this->applyOrFilterToCollection($collection, $attribute, $value);
            $filter->addAppliedAlias($tableAlias);

            return $this;
        }

        $conditions = [
            "{$tableAlias}.entity_id = e.entity_id",
            $connection->quoteInto("{$tableAlias}.attribute_id = ?", $attribute->getAttributeId()),
            $connection->quoteInto("{$tableAlias}.store_id = ?", $collection->getStoreId()),
            $connection->quoteInto("{$tableAlias}.value = ?", $value),
        ];

        $collection->getSelect()->join(
            [$tableAlias => $this->getMainTable()],
            implode(' AND ', $conditions),
            [],
        );
        $filter->addAppliedAlias($tableAlias);

        return $this;
    }

    /**
     * Apply an OR attribute filter to the product collection.
     *
     * The index holds one row per value, and a product can own several (a multiselect, or a
     * configurable with the values of its children). A plain IN() join returns the product once
     * for each match, so the join uses a subquery with one row per product.
     *
     * @param list<int|string> $values
     */
    public function applyOrFilterToCollection(
        Mage_Catalog_Model_Resource_Product_Collection $collection,
        Mage_Catalog_Model_Resource_Eav_Attribute $attribute,
        array $values,
    ): void {
        $values = array_values(array_unique(array_map(intval(...), $values)));
        if ($values === []) {
            return;
        }

        $tableAlias = $attribute->getAttributeCode() . '_idx';
        $subSelect = $this->_getReadAdapter()->select()
            ->distinct(true)
            ->from($this->getMainTable(), ['entity_id'])
            ->where('attribute_id = ?', $attribute->getAttributeId())
            ->where('store_id = ?', $collection->getStoreId())
            ->where('value IN (?)', $values);

        $collection->getSelect()->join(
            [$tableAlias => new Maho\Db\Expr('(' . $subSelect . ')')],
            "{$tableAlias}.entity_id = e.entity_id",
            [],
        );
    }

    /**
     * Apply an AND attribute filter to the product collection.
     *
     * One grouped index subquery keeps only the products that own every
     * selected value, so the outer query has a fixed number of joins.
     *
     * @param list<int|string> $values
     */
    public function applyAndFilterToCollection(
        Mage_Catalog_Model_Resource_Product_Collection $collection,
        Mage_Catalog_Model_Resource_Eav_Attribute $attribute,
        array $values,
    ): void {
        $values = array_values(array_unique(array_map(intval(...), $values)));
        if ($values === []) {
            return;
        }

        $connection = $this->_getReadAdapter();
        $tableAlias = $attribute->getAttributeCode() . '_idx_and';

        $subSelect = $connection->select()
            ->from($this->getMainTable(), ['entity_id'])
            ->where('attribute_id = ?', $attribute->getAttributeId())
            ->where('store_id = ?', $collection->getStoreId())
            ->where('value IN (?)', $values)
            ->group('entity_id')
            ->having('COUNT(DISTINCT value) = ?', count($values));

        $collection->getSelect()->join(
            [$tableAlias => new Maho\Db\Expr('(' . $subSelect . ')')],
            "{$tableAlias}.entity_id = e.entity_id",
            [],
        );
    }

    /**
     * Apply an excluding attribute filter to the product collection.
     *
     * @param list<int|string> $values
     */
    public function applyReverseFilterToCollection(
        Mage_Catalog_Model_Resource_Product_Collection $collection,
        Mage_Catalog_Model_Resource_Eav_Attribute $attribute,
        array $values,
    ): void {
        $connection = $this->_getReadAdapter();
        $tableAlias = $attribute->getAttributeCode() . '_idx';

        $subSelect = $connection->select()
            ->distinct(true)
            ->from($this->getMainTable(), ['entity_id'])
            ->where('attribute_id = ?', $attribute->getAttributeId())
            ->where('store_id = ?', $collection->getStoreId())
            ->where('value IN (?)', $values);

        $collection->getSelect()
            ->joinLeft(
                [$tableAlias => new Maho\Db\Expr('(' . $subSelect . ')')],
                "{$tableAlias}.entity_id = e.entity_id",
                [],
            )
            ->where("{$tableAlias}.entity_id IS NULL");
    }

    /**
     * Retrieve array with products counts per attribute option
     *
     * For OR the current facet leaves the count query, so every option counts
     * against the other facets. For AND and excluding filters the facet stays,
     * and a second join adds each candidate value, so the count answers what
     * the visitor can still select.
     *
     * @return array<int, int> the product counts by option ID
     */
    public function getCount(Mage_Catalog_Model_Layer_Filter_Attribute $filter): array
    {
        // clone select from collection with filters
        $select = clone $filter->getLayer()->getProductCollection()->getSelect();
        // reset columns, order and limitation conditions
        $select->reset(Maho\Db\Select::COLUMNS);
        $select->reset(Maho\Db\Select::ORDER);
        $select->reset(Maho\Db\Select::LIMIT_COUNT);
        $select->reset(Maho\Db\Select::LIMIT_OFFSET);

        if (!$filter->isReverse() && $filter->getOperation() === 'or') {
            $fromPart = (array) $select->getPart(Maho\Db\Select::FROM);
            foreach ($filter->getAppliedAliases() as $alias) {
                unset($fromPart[$alias]);
            }
            $select->setPart(Maho\Db\Select::FROM, $fromPart);
        }

        $connection = $this->_getReadAdapter();
        $attribute  = $filter->getAttributeModel();
        $tableAlias = $attribute->getAttributeCode() . '_count_value';

        $conditions = [
            "{$tableAlias}.entity_id = e.entity_id",
            $connection->quoteInto("{$tableAlias}.attribute_id = ?", $attribute->getAttributeId()),
            $connection->quoteInto("{$tableAlias}.store_id = ?", $filter->getLayer()->getProductCollection()->getStoreId()),
        ];

        $select
            ->join(
                [$tableAlias => $this->getMainTable()],
                implode(' AND ', $conditions),
                ['value', 'count' => new Maho\Db\Expr('COUNT(DISTINCT e.entity_id)')],
            )
            ->group("{$tableAlias}.value");

        return array_map(intval(...), $connection->fetchPairs($select));
    }
}
