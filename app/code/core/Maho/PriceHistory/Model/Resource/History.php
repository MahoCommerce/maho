<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * @phpstan-type IndexRow array{product_id: int, website_id: int, customer_group_id: int, price: ?string, final_price: ?string, min_price: ?string}
 * @phpstan-type HistoryRow array{product_id: int, website_id: int, customer_group_id: int, price: ?string, final_price: ?string, min_price: ?string, recorded_at: string}
 */
class Maho_PriceHistory_Model_Resource_History extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('pricehistory/history', 'history_id');
    }

    /**
     * @return list<int>
     */
    public function getIndexedProductIds(int $websiteId): array
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->distinct()
            ->from($this->getTable('catalog/product_index_price'), ['entity_id'])
            ->where('website_id = ?', $websiteId)
            ->order('entity_id');
        return array_map(intval(...), $adapter->fetchCol($select));
    }

    /**
     * @return list<int>
     */
    public function getRecordedProductIds(int $websiteId): array
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->distinct()
            ->from($this->getMainTable(), ['product_id'])
            ->where('website_id = ?', $websiteId)
            ->order('product_id');
        return array_map(intval(...), $adapter->fetchCol($select));
    }

    /**
     * The price index rows whose prices differ from the last recorded row, or that have no row yet.
     *
     * @param list<int> $customerGroupIds
     * @param list<int> $productIds
     * @return list<IndexRow>
     */
    public function getChangedIndexRows(int $websiteId, array $customerGroupIds, array $productIds): array
    {
        $adapter = $this->_getWriteAdapter();
        $changed = ['r.product_id IS NULL'];
        foreach (['price', 'final_price', 'min_price'] as $column) {
            $changed[] = 'NOT ' . $adapter->getNullSafeEqualsSql("i.{$column}", "r.{$column}");
        }

        $select = $adapter->select()
            ->from(['i' => $this->getTable('catalog/product_index_price')], [
                'product_id' => 'i.entity_id',
                'website_id' => 'i.website_id',
                'customer_group_id' => 'i.customer_group_id',
                'price' => 'i.price',
                'final_price' => 'i.final_price',
                'min_price' => 'i.min_price',
            ])
            ->joinLeft(
                ['r' => $this->getTable('pricehistory/reference')],
                'r.product_id = i.entity_id AND r.website_id = i.website_id AND r.customer_group_id = i.customer_group_id',
                [],
            )
            ->where('i.website_id = ?', $websiteId)
            ->where('i.customer_group_id IN (?)', $customerGroupIds)
            ->where('i.entity_id IN (?)', $productIds)
            ->where(implode(' OR ', $changed));

        return array_map(static fn(array $row): array => [
            'product_id' => (int) $row['product_id'],
            'website_id' => (int) $row['website_id'],
            'customer_group_id' => (int) $row['customer_group_id'],
            'price' => $row['price'] === null ? null : (string) $row['price'],
            'final_price' => $row['final_price'] === null ? null : (string) $row['final_price'],
            'min_price' => $row['min_price'] === null ? null : (string) $row['min_price'],
        ], $adapter->fetchAll($select));
    }

    /**
     * @param list<HistoryRow> $rows
     */
    public function insertRows(array $rows): void
    {
        if ($rows !== []) {
            $this->_getWriteAdapter()->insertMultiple($this->getMainTable(), $rows);
        }
    }

    /**
     * Every row of the products, oldest first within each product and customer group.
     *
     * @param list<int> $productIds
     * @return list<HistoryRow>
     */
    public function getRows(int $websiteId, array $productIds): array
    {
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()
            ->from($this->getMainTable(), ['product_id', 'website_id', 'customer_group_id', 'price', 'final_price', 'min_price', 'recorded_at'])
            ->where('website_id = ?', $websiteId)
            ->where('product_id IN (?)', $productIds)
            ->order(['product_id', 'customer_group_id', 'recorded_at', 'history_id']);

        return array_map(static fn(array $row): array => [
            'product_id' => (int) $row['product_id'],
            'website_id' => (int) $row['website_id'],
            'customer_group_id' => (int) $row['customer_group_id'],
            'price' => $row['price'] === null ? null : (string) $row['price'],
            'final_price' => $row['final_price'] === null ? null : (string) $row['final_price'],
            'min_price' => $row['min_price'] === null ? null : (string) $row['min_price'],
            'recorded_at' => (string) $row['recorded_at'],
        ], $adapter->fetchAll($select));
    }

    /**
     * Delete the rows that ended before $cutoff. The row in effect at $cutoff stays, because it is the price at the
     * start of the oldest period that the store can still look at.
     */
    public function deleteEndedBefore(string $cutoff): int
    {
        $adapter = $this->_getWriteAdapter();
        $productIds = $adapter->fetchCol(
            $adapter->select()
                ->distinct()
                ->from($this->getMainTable(), ['product_id'])
                ->where('recorded_at < ?', $cutoff),
        );

        $deleted = 0;
        foreach (array_chunk(array_map(intval(...), $productIds), 500) as $chunk) {
            $kept = $adapter->fetchCol(
                $adapter->select()
                    ->from($this->getMainTable(), ['history_id' => new Maho\Db\Expr('MAX(history_id)')])
                    ->where('product_id IN (?)', $chunk)
                    ->where('recorded_at <= ?', $cutoff)
                    ->group(['product_id', 'website_id', 'customer_group_id']),
            );
            $where = [
                'product_id IN (?)' => $chunk,
                'recorded_at < ?' => $cutoff,
            ];
            if ($kept !== []) {
                $where['history_id NOT IN (?)'] = array_map(intval(...), $kept);
            }
            $deleted += $adapter->delete($this->getMainTable(), $where);
        }
        return $deleted;
    }
}
