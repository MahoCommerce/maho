<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * The key of a row is (product_id, website_id, customer_group_id). The recorder writes the rows in bulk, so a
 * model reads a row and never saves it.
 *
 * @phpstan-type ReferenceRow array{product_id: int, website_id: int, customer_group_id: int, price: ?float, final_price: ?float, min_price: ?float, is_reduced: int, compared_price: ?float, lowest_price: ?float, reference_price: ?float, discount_percent: ?int, reduction_started_at: string, period_started_at: string, coverage_complete: int, is_noncompliant: int, computed_at: string}
 */
class Maho_PriceHistory_Model_Resource_Reference extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('pricehistory/reference', 'product_id');
    }

    /**
     * @param list<ReferenceRow> $rows
     */
    public function saveRows(array $rows): void
    {
        if ($rows === []) {
            return;
        }
        $this->_getWriteAdapter()->insertOnDuplicate($this->getMainTable(), $rows, [
            'price', 'final_price', 'min_price', 'is_reduced', 'compared_price', 'lowest_price', 'reference_price', 'discount_percent',
            'reduction_started_at', 'period_started_at', 'coverage_complete', 'is_noncompliant', 'computed_at',
        ]);
    }

    /**
     * @param list<int> $productIds
     * @return array<int, Maho_PriceHistory_Model_Reference> keyed by product ID
     */
    public function loadForProducts(int $websiteId, int $customerGroupId, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getMainTable())
            ->where('website_id = ?', $websiteId)
            ->where('customer_group_id = ?', $customerGroupId)
            ->where('product_id IN (?)', $productIds);

        $references = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $references[(int) $row['product_id']] = Mage::getModel('pricehistory/reference')->setData($row);
        }
        return $references;
    }

    /**
     * @param list<int> $productIds
     * @return array<int, string> the type of each product, keyed by product ID
     */
    public function getProductTypeIds(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        $adapter = $this->_getReadAdapter();
        $pairs = $adapter->fetchPairs(
            $adapter->select()
                ->from($this->getTable('catalog/product'), ['entity_id', 'type_id'])
                ->where('entity_id IN (?)', $productIds),
        );
        $types = [];
        foreach ($pairs as $productId => $typeId) {
            $types[(int) $productId] = (string) $typeId;
        }
        return $types;
    }
}
