<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * Set the crossed-out price of the products from their reference rows, for the website and the customer group of
 * the shopper.
 */
class Maho_PriceHistory_Model_Applier
{
    public const string DATA_KEY_REFERENCE = 'price_reference';
    public const string ROW_KEY_REFERENCE_PRICE = 'price_history_reference_price';
    public const string ROW_KEY_COVERAGE_COMPLETE = 'price_history_coverage_complete';

    /**
     * The types that have one final price. A bundle crosses out its lowest configuration price, and a grouped product
     * crosses out nothing.
     *
     * @var list<string>
     */
    public const array PRODUCT_TYPES = [
        Mage_Catalog_Model_Product_Type::TYPE_SIMPLE,
        Mage_Catalog_Model_Product_Type::TYPE_VIRTUAL,
        Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE,
        Mage_Downloadable_Model_Product_Type::TYPE_DOWNLOADABLE,
    ];

    /**
     * @param iterable<Mage_Catalog_Model_Product> $products
     */
    public function apply(iterable $products, ?Mage_Core_Model_Store $store = null): void
    {
        $store ??= Mage::app()->getStore();
        $helper = Mage::helper('pricehistory');
        $isOverride = $helper->isOverrideEnabled($store);
        if ($store->isAdmin() || (!$isOverride && !$helper->isNoticeEnabledInReportMode($store))) {
            return;
        }

        $websiteId = $store->getWebsiteId();
        $byGroup = [];
        foreach ($products as $product) {
            if ($product->getId() && self::hasHistoryPrice($product->getTypeId())) {
                $groupId = $product->getCustomerGroupId() ?? Mage::helper('customer')->getCurrentGroupId();
                $byGroup[$groupId][(int) $product->getId()][] = $product;
            }
        }

        foreach ($byGroup as $groupId => $productsById) {
            if (!$helper->isCustomerGroupTracked($websiteId, $groupId)) {
                foreach ($productsById as $sameProducts) {
                    foreach ($sameProducts as $product) {
                        $product->unsetData('crossed_out_price')
                            ->unsetData('crossed_out_final_price')
                            ->unsetData('crossed_out_minimal_price')
                            ->unsetData('crossed_out_price_period_days')
                            ->unsetData(self::DATA_KEY_REFERENCE);
                    }
                }
                continue;
            }
            if (!$isOverride) {
                $this->loadHistoryForNotice($productsById, $websiteId, $groupId);
                continue;
            }
            $references = $this->loadReferences($websiteId, $groupId, array_keys($productsById));
            $periodDays = $helper->getPeriodDays($websiteId);
            foreach ($productsById as $productId => $sameProducts) {
                $reference = $references[$productId] ?? null;
                foreach ($sameProducts as $product) {
                    // The final price of a bundle has no options, so the store must not compare it with the history
                    $isBundle = $product->getTypeId() === Mage_Catalog_Model_Product_Type::TYPE_BUNDLE;
                    $product->setCrossedOutPrice($isBundle ? null : $reference?->getReferencePrice())
                        ->setCrossedOutFinalPrice($isBundle ? null : $reference?->getFinalPrice())
                        ->setCrossedOutMinimalPrice($isBundle ? $reference?->getReferencePrice() : null)
                        ->setCrossedOutPricePeriodDays($reference?->getCoverageComplete() ? $periodDays : 0);
                    $product->setData(self::DATA_KEY_REFERENCE, $reference);
                }
            }
        }
    }

    /**
     * Load the history row of each product for the notice, and do not change the prices.
     *
     * @param array<int, list<Mage_Catalog_Model_Product>> $productsById
     */
    protected function loadHistoryForNotice(array $productsById, int $websiteId, int $customerGroupId): void
    {
        if (!$this->areReferencesCurrent($websiteId)) {
            foreach (array_merge(...$productsById) as $product) {
                $product->unsetData(self::DATA_KEY_REFERENCE);
            }
            return;
        }

        $references = $this->loadReferences($websiteId, $customerGroupId, array_keys($productsById));
        foreach ($productsById as $productId => $sameProducts) {
            foreach ($sameProducts as $product) {
                // null means that the product has no history. A missing key means that the history is outdated.
                $product->setData(self::DATA_KEY_REFERENCE, $references[$productId] ?? null);
            }
        }
    }

    public static function hasHistoryPrice(?string $typeId): bool
    {
        return $typeId === Mage_Catalog_Model_Product_Type::TYPE_BUNDLE || in_array($typeId, self::PRODUCT_TYPES, true);
    }

    /**
     * When this is false, the store keeps its native crossed-out price for the shopper.
     */
    public function isApplicable(Mage_Core_Model_Store $store, int $customerGroupId): bool
    {
        $helper = Mage::helper('pricehistory');
        return !$store->isAdmin()
            && $helper->isOverrideEnabled($store)
            && $helper->isCustomerGroupTracked($store->getWebsiteId(), $customerGroupId);
    }

    /**
     * The reference row of one product, or null when the history has no row for it yet.
     */
    public function getReference(int $productId, Mage_Core_Model_Store $store, int $customerGroupId): ?Maho_PriceHistory_Model_Reference
    {
        return $this->loadReferences($store->getWebsiteId(), $customerGroupId, [$productId])[$productId] ?? null;
    }

    /**
     * Read the reference price in the query of the collection, so that a long list needs no query for each row.
     */
    public function joinReferencePrice(Mage_Catalog_Model_Resource_Product_Collection $collection, Mage_Core_Model_Store $store, int $customerGroupId): void
    {
        $websiteId = $store->getWebsiteId();
        if (!$this->isApplicable($store, $customerGroupId) || !$this->areReferencesCurrent($websiteId)) {
            return;
        }
        $collection->getSelect()->joinLeft(
            ['price_history_reference' => $collection->getTable('pricehistory/reference')],
            implode(' AND ', [
                'price_history_reference.product_id = e.entity_id',
                "price_history_reference.website_id = {$websiteId}",
                "price_history_reference.customer_group_id = {$customerGroupId}",
            ]),
            [
                self::ROW_KEY_REFERENCE_PRICE => 'price_history_reference.reference_price',
                self::ROW_KEY_COVERAGE_COMPLETE => 'price_history_reference.coverage_complete',
            ],
        );
    }

    /**
     * Remove the products whose reduction the store hides, from a list of products that a page announces as reduced.
     *
     * @param list<int> $productIds
     * @return list<int>
     */
    public function filterAnnouncedIds(array $productIds, Mage_Core_Model_Store $store, int $customerGroupId): array
    {
        if ($productIds === [] || !$this->isApplicable($store, $customerGroupId)) {
            return $productIds;
        }
        $references = $this->loadReferences($store->getWebsiteId(), $customerGroupId, $productIds);
        $typeIds = Mage::getResourceSingleton('pricehistory/reference')->getProductTypeIds($productIds);
        return array_values(array_filter(
            $productIds,
            static fn(int $id): bool => !self::hasHistoryPrice($typeIds[$id] ?? '')
                || ($references[$id] ?? null)?->getReferencePrice() !== null,
        ));
    }

    /**
     * The reference rows of a website count only while they follow its current settings. After a change, the store
     * shows no reduction on that website until the Reference Prices index computes them again.
     *
     * @param list<int> $productIds
     * @return array<int, Maho_PriceHistory_Model_Reference>
     */
    protected function loadReferences(int $websiteId, int $customerGroupId, array $productIds): array
    {
        if (!$this->areReferencesCurrent($websiteId)) {
            return [];
        }
        return Mage::getResourceSingleton('pricehistory/reference')->loadForProducts($websiteId, $customerGroupId, $productIds);
    }

    protected function areReferencesCurrent(int $websiteId): bool
    {
        $computed = Mage::getSingleton('pricehistory/recorder')->getComputedFingerprints();
        $current = Mage::helper('pricehistory')->getSettingsFingerprints()[$websiteId] ?? null;
        return $current !== null && ($computed[$websiteId] ?? null) === $current;
    }
}
