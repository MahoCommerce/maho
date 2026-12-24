<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * Record the prices of the price index as the shopper sees them, and compute the reference price of each product.
 *
 * The recorder reads catalog_product_index_price, which already applies the dates of the special price and the
 * catalog price rules. It adds a row only when a price changed since the last row.
 *
 * @phpstan-import-type HistoryRow from Maho_PriceHistory_Model_Resource_History
 * @phpstan-import-type ReferenceRow from Maho_PriceHistory_Model_Resource_Reference
 */
class Maho_PriceHistory_Model_Recorder
{
    public const int CHUNK_SIZE = 500;
    public const string FLAG_SETTINGS = 'price_history_settings';

    /** @var array<int, string>|null */
    protected ?array $computedFingerprints = null;

    /**
     * A partial reindex dispatches the event inside its transaction, so the history rolls back with the index. A full
     * reindex commits the index first.
     */
    #[Maho\Config\Observer('catalog_product_index_price_update_after', id: 'pricehistory_record')]
    public function recordIndexUpdate(\Maho\Event\Observer $observer): void
    {
        $entityIds = $observer->getEvent()->getData('entity_ids');
        $this->record(is_array($entityIds) ? array_values(array_map(intval(...), $entityIds)) : null);
    }

    /**
     * @param list<int>|null $productIds null records every product of the index
     */
    public function record(?array $productIds = null): void
    {
        $helper = Mage::helper('pricehistory');
        $resource = $this->getHistoryResource();
        $recordedAt = Mage::app()->getLocale()->formatDateForDb('now');

        $recorded = [];
        foreach ($helper->getRecordedWebsiteIds() as $websiteId) {
            $recorded[$websiteId] = $helper->getCustomerGroupIds($websiteId);
        }
        $this->deleteGaps($recorded, $productIds);
        if ($recorded === []) {
            return;
        }
        $fingerprints = $helper->getSettingsFingerprints();
        $computed = (array) $this->getSettingsFlag()->getFlagData();
        if (array_diff_key($fingerprints, $computed) !== []) {
            $computed = array_replace($fingerprints, $computed);
            $this->saveComputedFingerprints($computed);
        }
        $changedIds = [];

        foreach ($recorded as $websiteId => $customerGroupIds) {
            if ($customerGroupIds === []) {
                continue;
            }
            $ids = $productIds ?? $resource->getIndexedProductIds($websiteId);
            foreach (array_chunk($ids, self::CHUNK_SIZE) as $chunk) {
                $changed = $resource->getChangedIndexRows($websiteId, $customerGroupIds, $chunk, $resource->getBundles($websiteId, $chunk));
                $options = $this->getOptionResource()->getChangedRows($websiteId, $customerGroupIds, $chunk, $recordedAt);
                if ($changed === [] && $options === []) {
                    continue;
                }
                if ($computed[$websiteId] !== '' && $computed[$websiteId] !== $fingerprints[$websiteId]) {
                    // The rows of this website now follow two settings, so only a rebuild makes them valid again
                    $computed[$websiteId] = '';
                    $this->saveComputedFingerprints($computed);
                }
                $rows = array_map(static fn(array $row): array => $row + ['recorded_at' => $recordedAt], $changed);
                $resource->beginTransaction();
                try {
                    $resource->insertRows($rows);
                    $this->getOptionResource()->insertRows($options);
                    if ($changed !== []) {
                        $this->recalculate($websiteId, array_values(array_unique(array_column($changed, 'product_id'))));
                    }
                    $resource->commit();
                } catch (\Throwable $e) {
                    $resource->rollBack();
                    throw $e;
                }
                $changedIds += array_flip([...array_column($changed, 'product_id'), ...array_column($options, 'product_id')]);
            }
        }
        if ($changedIds !== []) {
            $this->cleanCache($productIds === null ? null : array_keys($changedIds));
        }
    }

    /**
     * Pages, widgets and API responses in the cache still show the previous reference prices.
     *
     * @param list<int>|null $productIds null cleans every product
     */
    protected function cleanCache(?array $productIds): void
    {
        $tags = $productIds === null
            ? [Mage_Catalog_Model_Product::CACHE_TAG]
            : array_map(static fn(int $id): string => Mage_Catalog_Model_Product::CACHE_TAG . '_' . $id, $productIds);
        Mage::app()->cleanCache([...$tags, 'API_PRODUCTS']);
    }

    /**
     * A price that changes while the store does not record its history leaves a gap in that history. The history of
     * such a product starts again, so that the store does not compare a price with an incomplete period.
     *
     * @param array<int, list<int>> $recorded the recorded customer group IDs, keyed by recorded website ID
     * @param list<int>|null $productIds
     */
    protected function deleteGaps(array $recorded, ?array $productIds): void
    {
        $resource = $this->getHistoryResource();
        foreach (Mage::app()->getWebsites() as $website) {
            $websiteId = (int) $website->getId();
            $groupIds = array_values(array_diff($resource->getReferenceGroupIds($websiteId), $recorded[$websiteId] ?? []));
            if ($groupIds === []) {
                continue;
            }
            foreach (array_chunk($productIds ?? $resource->getRecordedProductIds($websiteId), self::CHUNK_SIZE) as $chunk) {
                $changed = [];
                foreach ([
                    ...$resource->getChangedIndexRows($websiteId, $groupIds, $chunk),
                    ...$this->getOptionResource()->getChangedRows($websiteId, $groupIds, $chunk, ''),
                ] as $row) {
                    $changed[$row['customer_group_id']][] = $row['product_id'];
                }
                foreach ($changed as $groupId => $ids) {
                    $resource->deleteSeries($websiteId, $groupId, array_values(array_unique($ids)));
                }
            }
        }
    }

    /**
     * Compute the reference rows again from the history, for example after a change of the period.
     */
    public function rebuild(): void
    {
        $resource = $this->getHistoryResource();
        foreach (Mage::app()->getWebsites() as $website) {
            $websiteId = (int) $website->getId();
            foreach (array_chunk($resource->getRecordedProductIds($websiteId), self::CHUNK_SIZE) as $chunk) {
                $this->recalculate($websiteId, $chunk);
            }
        }
        $this->saveComputedFingerprints(Mage::helper('pricehistory')->getSettingsFingerprints());
        $this->cleanCache(null);
    }

    /**
     * Ask for a rebuild in Index Management when a setting changed that the reference prices depend on, or when a
     * website or a customer group has no recorded price yet.
     */
    #[Maho\Config\Observer('admin_system_config_changed_section_catalog', area: 'adminhtml', id: 'pricehistory_settings_changed')]
    public function checkSettings(): void
    {
        $helper = Mage::helper('pricehistory');
        $websiteIds = $helper->getRecordedWebsiteIds();
        if ($websiteIds === []) {
            return;
        }
        $isRecorded = fn(int $websiteId): bool => array_diff(
            $helper->getCustomerGroupIds($websiteId),
            $this->getHistoryResource()->getReferenceGroupIds($websiteId),
        ) === [];
        if ($this->getSettingsFlag()->getFlagData() === $helper->getSettingsFingerprints() && array_all($websiteIds, $isRecorded)) {
            return;
        }
        $process = Mage::getSingleton('index/indexer')->getProcessByCode('price_history');
        if ($process) {
            $process->changeStatus(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX);
        }
    }

    public function getSettingsFlag(): Mage_Core_Model_Flag
    {
        return Mage::getModel('core/flag', ['flag_code' => self::FLAG_SETTINGS])->loadSelf();
    }

    /**
     * The settings fingerprints of the last computation of the reference rows, keyed by website ID. A page reads the
     * flag once.
     *
     * @return array<int, string>
     */
    public function getComputedFingerprints(): array
    {
        return $this->computedFingerprints ??= (array) $this->getSettingsFlag()->getFlagData();
    }

    /**
     * @param array<int, string> $fingerprints
     */
    public function saveComputedFingerprints(array $fingerprints): void
    {
        $this->getSettingsFlag()->setFlagData($fingerprints)->save();
        $this->computedFingerprints = null;
    }

    /**
     * @param list<int> $productIds
     */
    public function recalculate(int $websiteId, array $productIds): void
    {
        $helper = Mage::helper('pricehistory');
        $calculator = Mage::getSingleton('pricehistory/calculator');
        $periodDays = $helper->getPeriodDays($websiteId);
        $useKnownHistory = $helper->useKnownHistory($websiteId);
        $computedAt = Mage::app()->getLocale()->formatDateForDb('now');

        $types = Mage::getResourceSingleton('pricehistory/reference')->getProductTypeIds($productIds);
        $series = [];
        foreach ($this->getHistoryResource()->getRows($websiteId, $productIds) as $row) {
            $series[$row['product_id'] . '-' . $row['customer_group_id']][] = $row;
        }

        $references = [];
        foreach ($series as $rows) {
            $current = array_last($rows);
            $isBundle = ($types[$current['product_id']] ?? '') === Mage_Catalog_Model_Product_Type::TYPE_BUNDLE;
            $result = $calculator->calculate($isBundle ? $this->getBundleRows($rows) : $rows, $periodDays, $useKnownHistory);
            $references[] = [
                'product_id' => $current['product_id'],
                'website_id' => $websiteId,
                'customer_group_id' => $current['customer_group_id'],
                'price' => $current['price'] === null ? null : (float) $current['price'],
                'final_price' => $current['final_price'] === null ? null : (float) $current['final_price'],
                'min_price' => $current['min_price'] === null ? null : (float) $current['min_price'],
                'is_reduced' => $isBundle ? $current['is_reduced'] : (int) ($result['final_price'] !== null && $result['final_price'] < (float) $result['price']),
                'compared_price' => $result['final_price'],
                'lowest_price' => $result['lowest_price'],
                'reference_price' => $result['reference_price'],
                'discount_percent' => $result['discount_percent'],
                'reduction_started_at' => $result['reduction_started_at'],
                'period_started_at' => $result['period_started_at'],
                'coverage_complete' => (int) $result['coverage_complete'],
                // The store never crosses out the regular price of a bundle
                'is_noncompliant' => (int) (!$isBundle && $result['is_noncompliant']),
                'computed_at' => $computedAt,
            ];
        }
        Mage::getResourceSingleton('pricehistory/reference')->saveRows($references);
    }

    /**
     * The rule compares the lowest configuration price of a bundle. A bundle has no regular price to compare it with,
     * so only its special price makes a reduction.
     *
     * @param non-empty-list<HistoryRow> $rows
     * @return non-empty-list<array{recorded_at: string, price: ?float, final_price: ?float}>
     */
    protected function getBundleRows(array $rows): array
    {
        return array_map(static function (array $row): array {
            $price = $row['min_price'] === null ? null : (float) $row['min_price'];
            return [
                'recorded_at' => $row['recorded_at'],
                'price' => $row['is_reduced'] ? INF : $price,
                'final_price' => $price,
            ];
        }, $rows);
    }

    #[Maho\Config\CronJob('price_history_cleanup', schedule: '30 3 * * *')]
    public function cleanup(): int
    {
        $days = Mage::helper('pricehistory')->getRetentionDays();
        $cutoff = Mage::app()->getLocale()->formatDateForDb(sprintf('-%d days', $days));
        return $this->getHistoryResource()->deleteEndedBefore($cutoff) + $this->getOptionResource()->deleteEndedBefore($cutoff);
    }

    protected function getHistoryResource(): Maho_PriceHistory_Model_Resource_History
    {
        return Mage::getResourceSingleton('pricehistory/history');
    }

    protected function getOptionResource(): Maho_PriceHistory_Model_Resource_Option
    {
        return Mage::getResourceSingleton('pricehistory/option');
    }
}
