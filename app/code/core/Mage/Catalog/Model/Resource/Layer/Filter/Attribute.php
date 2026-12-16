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
     * @param int|string|list<int|string> $value one option ID, or a list that applyValuesToCollection() applies
     */
    public function applyFilterToCollection(Mage_Catalog_Model_Layer_Filter_Attribute $filter, int|string|array $value): static
    {
        $collection = $filter->getLayer()->getProductCollection();
        $attribute  = $filter->getAttributeModel();
        if (is_array($value)) {
            $this->applyValuesToCollection($collection, $attribute, $value);
            return $this;
        }

        $connection = $this->_getReadAdapter();
        $tableAlias = $attribute->getAttributeCode() . '_idx';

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

        return $this;
    }

    /**
     * Apply the selected values of an attribute filter to the product collection, with the Filter Logic of the
     * attribute: "or" keeps the products with any value, "and" the products with every value, "not" the products
     * with no value.
     *
     * The index holds one row per value, and a product can own several (a multiselect, or a configurable with the
     * values of its children). So the join uses a subquery with one row per product.
     *
     * @param list<int|string> $values
     */
    public function applyValuesToCollection(
        Mage_Catalog_Model_Resource_Product_Collection $collection,
        Mage_Catalog_Model_Resource_Eav_Attribute $attribute,
        array $values,
    ): void {
        // The value column is a 32-bit integer, and PostgreSQL refuses a larger literal. No option has an ID at the limit.
        $values = array_map(static fn(int|string $value): int => max(-2147483648, min(2147483647, (int) $value)), $values);
        $values = array_values(array_unique($values));
        if ($values === []) {
            return;
        }

        $tableAlias = $attribute->getAttributeCode() . '_idx';
        $subSelect = $this->_getReadAdapter()->select()
            ->from($this->getMainTable(), ['entity_id'])
            ->where('attribute_id = ?', $attribute->getAttributeId())
            ->where('store_id = ?', $collection->getStoreId())
            ->where('value IN (?)', $values)
            ->group('entity_id');
        $operation = $attribute->getFilterOperation();
        if ($operation === 'and') {
            $subSelect->having('COUNT(DISTINCT value) = ?', count($values));
        }

        $join = [$tableAlias => new Maho\Db\Expr('(' . $subSelect . ')')];
        if ($operation === 'not') {
            $collection->getSelect()
                ->joinLeft($join, "{$tableAlias}.entity_id = e.entity_id", [])
                ->where("{$tableAlias}.entity_id IS NULL");
        } else {
            $collection->getSelect()->join($join, "{$tableAlias}.entity_id = e.entity_id", []);
        }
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

        $connection = $this->_getReadAdapter();
        $attribute  = $filter->getAttributeModel();
        if ($filter->getOperation() === 'or') {
            $fromPart = (array) $select->getPart(Maho\Db\Select::FROM);
            unset($fromPart[$attribute->getAttributeCode() . '_idx']);
            $select->setPart(Maho\Db\Select::FROM, $fromPart);
        }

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
