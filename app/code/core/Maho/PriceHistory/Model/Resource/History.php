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
     * Delete the rows that ended before $cutoff. Keep the row in effect at $cutoff, and every row that the reference
     * period of the current reduction needs.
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

        $series = 'r.product_id = h.product_id AND r.website_id = h.website_id AND r.customer_group_id = h.customer_group_id';
        $keepFrom = new Maho\Db\Expr($adapter->quoteInto(
            'CASE WHEN r.period_started_at IS NOT NULL AND r.period_started_at < ? THEN r.period_started_at ELSE ? END',
            $cutoff,
        ));

        $deleted = 0;
        foreach (array_chunk(array_map(intval(...), $productIds), 500) as $chunk) {
            $select = $adapter->select()
                ->from(['h' => $this->getMainTable()], [])
                ->joinLeft(['r' => $this->getTable('pricehistory/reference')], $series, [])
                ->where('h.product_id IN (?)', $chunk)
                ->where("h.recorded_at <= {$keepFrom}");
            $kept = array_map(intval(...), $adapter->fetchCol(
                (clone $select)
                    ->columns(['history_id' => new Maho\Db\Expr('MAX(h.history_id)')])
                    ->group(['h.product_id', 'h.website_id', 'h.customer_group_id']),
            ));
            $ended = array_diff(array_map(intval(...), $adapter->fetchCol(
                (clone $select)->columns(['h.history_id'])->where("h.recorded_at < {$keepFrom}"),
            )), $kept);
            foreach (array_chunk(array_values($ended), 500) as $ids) {
                $deleted += $adapter->delete($this->getMainTable(), ['history_id IN (?)' => $ids]);
            }
        }
        return $deleted;
    }

    /**
     * @return list<int> the customer groups that have reference rows on the website
     */
    public function getReferenceGroupIds(int $websiteId): array
    {
        $adapter = $this->_getReadAdapter();
        return array_map(intval(...), $adapter->fetchCol(
            $adapter->select()
                ->distinct()
                ->from($this->getTable('pricehistory/reference'), ['customer_group_id'])
                ->where('website_id = ?', $websiteId),
        ));
    }

    /**
     * Delete the history and the reference rows of some products, for one website and one customer group.
     *
     * @param list<int> $productIds
     */
    public function deleteSeries(int $websiteId, int $customerGroupId, array $productIds): void
    {
        $adapter = $this->_getWriteAdapter();
        foreach ([$this->getMainTable(), $this->getTable('pricehistory/reference')] as $table) {
            foreach (array_chunk($productIds, 500) as $chunk) {
                $adapter->delete($table, [
                    'website_id = ?' => $websiteId,
                    'customer_group_id = ?' => $customerGroupId,
                    'product_id IN (?)' => $chunk,
                ]);
            }
        }
    }
}
