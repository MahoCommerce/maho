<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * The price that each option value adds to a configurable product. A variant costs the price of the parent plus the
 * prices of its option values, so these rows and the rows of the parent give the history of every variant.
 *
 * @phpstan-type OptionRow array{product_id: int, website_id: int, customer_group_id: int, attribute_id: int, value_index: int, price: float, final_price: float, recorded_at: string}
 */
class Maho_PriceHistory_Model_Resource_Option extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('pricehistory/option', 'option_history_id');
    }

    /**
     * The option prices that differ from the last recorded row, or that have no row yet. An option value without a
     * price gets a row with 0, so that a new option value differs from an option value that was free.
     *
     * @param list<int> $customerGroupIds
     * @param list<int> $productIds
     * @return list<OptionRow>
     */
    public function getChangedRows(int $websiteId, array $customerGroupIds, array $productIds, string $recordedAt): array
    {
        $values = $this->getUsedValues($productIds);
        if ($values === []) {
            return [];
        }
        $parentIds = array_values(array_unique(array_column($values, 'product_id')));
        $prices = $this->getOptionPrices($websiteId, $parentIds);
        $basePrices = $this->getIndexPrices($websiteId, $customerGroupIds, $parentIds);
        $ruleParents = $this->getOptionRuleParents($parentIds);
        $last = [];
        foreach ($this->getRows($websiteId, $parentIds) as $row) {
            $last["{$row['product_id']}-{$row['customer_group_id']}-{$row['attribute_id']}-{$row['value_index']}"] = $row;
        }

        $valuesByProduct = [];
        foreach ($values as $value) {
            $valuesByProduct[$value['product_id']][] = $value;
        }

        $rows = [];
        foreach ($basePrices as ['product_id' => $productId, 'customer_group_id' => $groupId, 'price' => $basePrice, 'final_price' => $baseFinalPrice]) {
            foreach ($valuesByProduct[$productId] ?? [] as $value) {
                $pricing = $prices["{$value['super_attribute_id']}-{$value['value_index']}"] ?? ['value' => 0.0, 'is_percent' => false];
                $price = $this->getAmount($pricing, $basePrice);
                $finalPrice = $this->getAmount($pricing, $baseFinalPrice);
                if ($finalPrice !== 0.0 && isset($ruleParents[$productId])) {
                    $finalPrice = $this->applyRules($productId, $websiteId, $groupId, $finalPrice);
                }
                $recorded = $last["{$productId}-{$groupId}-{$value['attribute_id']}-{$value['value_index']}"] ?? null;
                if ($recorded !== null && $recorded['price'] === $price && $recorded['final_price'] === $finalPrice) {
                    continue;
                }
                $rows[] = [
                    'product_id' => $productId,
                    'website_id' => $websiteId,
                    'customer_group_id' => $groupId,
                    'attribute_id' => $value['attribute_id'],
                    'value_index' => $value['value_index'],
                    'price' => $price,
                    'final_price' => $finalPrice,
                    'recorded_at' => $recordedAt,
                ];
            }
        }
        return $rows;
    }

    /**
     * @param list<OptionRow> $rows
     */
    public function insertRows(array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            $this->_getWriteAdapter()->insertMultiple($this->getMainTable(), $chunk);
        }
    }

    /**
     * Every option row of the products, oldest first.
     *
     * @param list<int> $productIds
     * @return list<OptionRow>
     */
    public function getRows(int $websiteId, array $productIds, ?int $customerGroupId = null): array
    {
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()
            ->from($this->getMainTable())
            ->where('website_id = ?', $websiteId)
            ->where('product_id IN (?)', $productIds)
            ->order(['recorded_at', 'option_history_id']);
        if ($customerGroupId !== null) {
            $select->where('customer_group_id = ?', $customerGroupId);
        }
        return array_map(static fn(array $row): array => [
            'product_id' => (int) $row['product_id'],
            'website_id' => (int) $row['website_id'],
            'customer_group_id' => (int) $row['customer_group_id'],
            'attribute_id' => (int) $row['attribute_id'],
            'value_index' => (int) $row['value_index'],
            'price' => round((float) $row['price'], 4),
            'final_price' => round((float) $row['final_price'], 4),
            'recorded_at' => (string) $row['recorded_at'],
        ], $adapter->fetchAll($select));
    }

    /**
     * Delete the rows that ended before the rows of the parent start.
     */
    public function deleteEnded(): int
    {
        $adapter = $this->_getWriteAdapter();
        $starts = $adapter->select()
            ->from($this->getTable('pricehistory/history'), [
                'product_id',
                'website_id',
                'customer_group_id',
                'started_at' => new Maho\Db\Expr('MIN(recorded_at)'),
            ])
            ->group(['product_id', 'website_id', 'customer_group_id']);
        $select = $adapter->select()
            ->from(['o' => $this->getMainTable()], ['option_history_id', 'product_id', 'website_id', 'customer_group_id', 'attribute_id', 'value_index'])
            ->join(
                ['h' => $starts],
                'h.product_id = o.product_id AND h.website_id = o.website_id AND h.customer_group_id = o.customer_group_id',
                [],
            )
            ->where('o.recorded_at <= h.started_at')
            ->order(['o.recorded_at', 'o.option_history_id']);

        $kept = [];
        $ended = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $key = "{$row['product_id']}-{$row['website_id']}-{$row['customer_group_id']}-{$row['attribute_id']}-{$row['value_index']}";
            if (isset($kept[$key])) {
                $ended[] = $kept[$key];
            }
            $kept[$key] = (int) $row['option_history_id'];
        }
        $deleted = 0;
        foreach (array_chunk($ended, 500) as $ids) {
            $deleted += $adapter->delete($this->getMainTable(), ['option_history_id IN (?)' => $ids]);
        }
        return $deleted;
    }

    /**
     * The option values that the variants of the configurable products use.
     *
     * @param list<int> $productIds
     * @return list<array{product_id: int, super_attribute_id: int, attribute_id: int, value_index: int}>
     */
    protected function getUsedValues(array $productIds): array
    {
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()
            ->distinct()
            ->from(['a' => $this->getTable('catalog/product_super_attribute')], ['product_id', 'product_super_attribute_id', 'attribute_id'])
            ->join(['l' => $this->getTable('catalog/product_super_link')], 'l.parent_id = a.product_id', [])
            ->join(
                ['v' => $this->getValueTable('catalog/product', 'int')],
                'v.entity_id = l.product_id AND v.attribute_id = a.attribute_id AND v.store_id = 0',
                ['value'],
            )
            ->where('a.product_id IN (?)', $productIds)
            ->where('v.value IS NOT NULL');
        return array_map(static fn(array $row): array => [
            'product_id' => (int) $row['product_id'],
            'super_attribute_id' => (int) $row['product_super_attribute_id'],
            'attribute_id' => (int) $row['attribute_id'],
            'value_index' => (int) $row['value'],
        ], $adapter->fetchAll($select));
    }

    /**
     * @param list<int> $productIds
     * @return array<string, array{value: float, is_percent: bool}> keyed by super attribute ID and option value
     */
    protected function getOptionPrices(int $websiteId, array $productIds): array
    {
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()
            ->from(['p' => $this->getTable('catalog/product_super_attribute_pricing')], ['product_super_attribute_id', 'value_index', 'is_percent', 'pricing_value'])
            ->join(['a' => $this->getTable('catalog/product_super_attribute')], 'a.product_super_attribute_id = p.product_super_attribute_id', [])
            ->where('a.product_id IN (?)', $productIds)
            ->where('p.website_id IN (?)', Mage::helper('catalog')->isPriceGlobal() ? [0] : [0, $websiteId])
            ->order('p.website_id');
        $prices = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $prices[(int) $row['product_super_attribute_id'] . '-' . (int) $row['value_index']] = [
                'value' => (float) $row['pricing_value'],
                'is_percent' => (bool) $row['is_percent'],
            ];
        }
        return $prices;
    }

    /**
     * @param list<int> $customerGroupIds
     * @param list<int> $productIds
     * @return list<array{product_id: int, customer_group_id: int, price: float, final_price: float}>
     */
    protected function getIndexPrices(int $websiteId, array $customerGroupIds, array $productIds): array
    {
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()
            ->from($this->getTable('catalog/product_index_price'), ['entity_id', 'customer_group_id', 'price', 'final_price'])
            ->where('website_id = ?', $websiteId)
            ->where('customer_group_id IN (?)', $customerGroupIds)
            ->where('entity_id IN (?)', $productIds);
        return array_map(static fn(array $row): array => [
            'product_id' => (int) $row['entity_id'],
            'customer_group_id' => (int) $row['customer_group_id'],
            'price' => (float) $row['price'],
            'final_price' => (float) $row['final_price'],
        ], $adapter->fetchAll($select));
    }

    /**
     * The configurable products whose catalog price rules change the option prices.
     *
     * @param list<int> $productIds
     * @return array<int, true>
     */
    protected function getOptionRuleParents(array $productIds): array
    {
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()
            ->distinct()
            ->from($this->getTable('catalogrule/rule_product'), ['product_id'])
            ->where('product_id IN (?)', $productIds)
            ->where('sub_simple_action IS NOT NULL')
            ->where('sub_simple_action <> ?', '');
        return array_fill_keys(array_map(intval(...), $adapter->fetchCol($select)), true);
    }

    /**
     * @param array{value: float, is_percent: bool} $pricing
     */
    private function getAmount(array $pricing, float $basePrice): float
    {
        return round($pricing['is_percent'] ? $basePrice * $pricing['value'] / 100 : $pricing['value'], 4);
    }

    /**
     * Apply the catalog price rules to an option price, as the product page and the cart do.
     */
    private function applyRules(int $productId, int $websiteId, int $customerGroupId, float $price): float
    {
        $product = Mage::getModel('catalog/product')
            ->setId($productId)
            ->setStoreId((int) Mage::app()->getWebsite($websiteId)->getDefaultStore()?->getId())
            ->setCustomerGroupId($customerGroupId)
            ->setConfigurablePrice($price);
        Mage::dispatchEvent('catalog_product_type_configurable_price', ['product' => $product]);
        return round((float) $product->getConfigurablePrice(), 4);
    }
}
