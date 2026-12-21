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

    /**
     * The types whose price template crosses out a price. A bundle and a grouped product show none.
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
        if ($store->isAdmin() || !$helper->isOverrideEnabled($store)) {
            return;
        }

        $websiteId = (int) $store->getWebsiteId();
        $byGroup = [];
        foreach ($products as $product) {
            if ($product->getId() && in_array($product->getTypeId(), self::PRODUCT_TYPES, true)) {
                $groupId = $product->getCustomerGroupId() ?? Mage::helper('customer')->getCurrentGroupId();
                $byGroup[$groupId][(int) $product->getId()][] = $product;
            }
        }

        $resource = Mage::getResourceSingleton('pricehistory/reference');
        foreach ($byGroup as $groupId => $productsById) {
            if (!$helper->isCustomerGroupTracked($websiteId, $groupId)) {
                continue;
            }
            $references = $resource->loadForProducts($websiteId, $groupId, array_keys($productsById));
            foreach ($productsById as $productId => $sameProducts) {
                $reference = $references[$productId] ?? null;
                foreach ($sameProducts as $product) {
                    $product->setCrossedOutPrice($reference?->getReferencePrice());
                    $product->setData(self::DATA_KEY_REFERENCE, $reference);
                }
            }
        }
    }

    /**
     * When this is false, the store keeps its native crossed-out price for the shopper.
     */
    public function isApplicable(Mage_Core_Model_Store $store, int $customerGroupId): bool
    {
        $helper = Mage::helper('pricehistory');
        return !$store->isAdmin()
            && $helper->isOverrideEnabled($store)
            && $helper->isCustomerGroupTracked((int) $store->getWebsiteId(), $customerGroupId);
    }

    /**
     * The reference row of one product, or null when the history has no row for it yet.
     */
    public function getReference(int $productId, Mage_Core_Model_Store $store, int $customerGroupId): ?Maho_PriceHistory_Model_Reference
    {
        return Mage::getResourceSingleton('pricehistory/reference')
            ->loadForProducts((int) $store->getWebsiteId(), $customerGroupId, [$productId])[$productId] ?? null;
    }
}
