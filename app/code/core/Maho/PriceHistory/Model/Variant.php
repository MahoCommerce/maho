<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * Find the price that the store may cross out for each variant of a configurable product.
 *
 * @phpstan-import-type OptionRow from Maho_PriceHistory_Model_Resource_Option
 * @phpstan-import-type HistoryRow from Maho_PriceHistory_Model_Resource_History
 * @phpstan-type Series array{parent: list<HistoryRow>, options: array<int, array<int, list<OptionRow>>>, attributes: array<int, string>}
 * @phpstan-type VariantHistoryRow array{recorded_at: string, price: float, final_price: float}
 */
class Maho_PriceHistory_Model_Variant
{
    /** @var WeakMap<Mage_Catalog_Model_Product, array<string, Series>>|null a feed asks for the variants one at a time */
    protected ?WeakMap $series = null;

    /**
     * @param iterable<Mage_Catalog_Model_Product> $children the variants, with the values of the configurable attributes
     * @return array<int, ?float> keyed by the ID of the variant. Null means that the store announces no reduction for it
     */
    public function getCrossedOutPrices(Mage_Catalog_Model_Product $parent, iterable $children, Mage_Core_Model_Store $store, int $customerGroupId): array
    {
        $websiteId = (int) $store->getWebsiteId();
        ['parent' => $parentRows, 'options' => $optionRows, 'attributes' => $attributeCodes]
            = $this->getSeries($parent, $store, $customerGroupId);

        $helper = Mage::helper('pricehistory');
        $calculator = Mage::getSingleton('pricehistory/calculator');
        $prices = [];
        foreach ($children as $child) {
            $series = [];
            foreach ($attributeCodes as $attributeId => $code) {
                $series[] = $optionRows[$attributeId][(int) $child->getData($code)] ?? [];
            }
            $rows = $parentRows === [] ? [] : $this->mergeRows($parentRows, $series);
            $prices[(int) $child->getId()] = $rows === [] ? null
                : $calculator->calculate($rows, $helper->getPeriodDays($websiteId), $helper->useKnownHistory($websiteId))['reference_price'];
        }
        return $prices;
    }

    /**
     * The history of the parent and of its option prices. It is empty when the store has no valid reference for the parent.
     *
     * @return Series
     */
    protected function getSeries(Mage_Catalog_Model_Product $parent, Mage_Core_Model_Store $store, int $customerGroupId): array
    {
        $parentId = (int) $parent->getId();
        $websiteId = (int) $store->getWebsiteId();
        $this->series ??= new WeakMap();
        $known = $this->series[$parent] ?? [];
        $key = "{$websiteId}-{$customerGroupId}";
        if (isset($known[$key])) {
            return $known[$key];
        }

        $series = ['parent' => [], 'options' => [], 'attributes' => []];
        if (Mage::getSingleton('pricehistory/applier')->getReference($parentId, $store, $customerGroupId) !== null && $parent->isCrossedOutPriceCurrent()) {
            $series['parent'] = array_values(array_filter(
                Mage::getResourceSingleton('pricehistory/history')->getRows($websiteId, [$parentId]),
                static fn(array $row): bool => $row['customer_group_id'] === $customerGroupId,
            ));
            foreach (Mage::getResourceSingleton('pricehistory/option')->getRows($websiteId, [$parentId], $customerGroupId) as $row) {
                $series['options'][$row['attribute_id']][$row['value_index']][] = $row;
            }
            /** @var Mage_Catalog_Model_Product_Type_Configurable $type */
            $type = $parent->getTypeInstance(true);
            foreach ($type->getConfigurableAttributesAsArray($parent) as $attribute) {
                $series['attributes'][(int) $attribute['attribute_id']] = (string) $attribute['attribute_code'];
            }
        }
        $this->series[$parent] = [$key => $series] + $known;
        return $series;
    }

    /**
     * The price of one variant over time: the price of the parent plus the price of each of its option values. The
     * history of a variant starts when the parent and all its option values have a row.
     *
     * @param list<array{recorded_at: string, price: ?string, final_price: ?string, ...}> $parentRows oldest first
     * @param list<list<OptionRow>> $optionSeries the rows of each option value of the variant, oldest first
     * @return list<VariantHistoryRow>
     */
    public function mergeRows(array $parentRows, array $optionSeries): array
    {
        $series = [$parentRows, ...$optionSeries];
        $times = array_unique(array_merge(...array_map(static fn(array $rows): array => array_column($rows, 'recorded_at'), $series)));
        sort($times);

        $current = array_fill(0, count($series), null);
        $next = array_fill(0, count($series), 0);
        $merged = [];
        foreach ($times as $time) {
            foreach ($series as $i => $rows) {
                while (isset($rows[$next[$i]]) && $rows[$next[$i]]['recorded_at'] <= $time) {
                    $current[$i] = $rows[$next[$i]++];
                }
            }
            if (in_array(null, $current, true)) {
                continue;
            }
            $merged[] = [
                'recorded_at' => $time,
                'price' => max(0.0, array_sum(array_map(static fn(array $row): float => (float) $row['price'], $current))),
                'final_price' => max(0.0, array_sum(array_map(static fn(array $row): float => (float) $row['final_price'], $current))),
            ];
        }
        return $merged;
    }
}
