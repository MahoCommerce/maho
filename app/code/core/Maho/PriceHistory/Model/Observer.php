<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

class Maho_PriceHistory_Model_Observer
{
    /**
     * Global, so that the price alert email of the cron and the API get the same prices as the storefront.
     */
    #[Maho\Config\Observer('catalog_product_collection_load_after', id: 'pricehistory_apply_collection')]
    public function applyToCollection(\Maho\Event\Observer $observer): void
    {
        $collection = $observer->getEvent()->getData('collection');
        if ($collection instanceof Mage_Catalog_Model_Resource_Product_Collection) {
            Mage::getSingleton('pricehistory/applier')->apply($collection->getItems(), Mage::app()->getStore($collection->getStoreId()));
        }
    }

    /**
     * The price alert email sets the customer group of the recipient after the load, so it asks again.
     */
    #[Maho\Config\Observer('catalog_product_load_after', id: 'pricehistory_apply_product')]
    #[Maho\Config\Observer('catalog_product_customer_group_set_after', id: 'pricehistory_apply_customer_group')]
    public function applyToProduct(\Maho\Event\Observer $observer): void
    {
        $product = $observer->getEvent()->getData('product');
        if ($product instanceof Mage_Catalog_Model_Product) {
            Mage::getSingleton('pricehistory/applier')->apply([$product], $product->getStore());
        }
    }

    /**
     * Put the notice after the price box. The price box of a product option copy (the "_clone" suffix) gets none.
     */
    #[Maho\Config\Observer('core_block_abstract_to_html_after', area: 'frontend', id: 'pricehistory_notice')]
    public function appendNotice(\Maho\Event\Observer $observer): void
    {
        $block = $observer->getEvent()->getData('block');
        if (!$block instanceof Mage_Catalog_Block_Product_Price) {
            return;
        }
        // A tier price, an MSRP and the price template of an older theme do not show the price of the history.
        // One block renders the price and then the tier prices, so the value counts for one render only.
        $showsCrossedOutPrice = $block->getData('shows_crossed_out_price');
        $block->unsetData('shows_crossed_out_price');
        if (!$showsCrossedOutPrice || $block->getIdSuffix()) {
            return;
        }
        $product = $block->getProduct();
        if (!$product instanceof Mage_Catalog_Model_Product) {
            return;
        }
        $reference = $product->getData(Maho_PriceHistory_Model_Applier::DATA_KEY_REFERENCE);
        if (!$reference instanceof Maho_PriceHistory_Model_Reference || !Mage::helper('pricehistory')->isNoticeEnabled()) {
            return;
        }

        $transport = $observer->getEvent()->getData('transport');
        $html = (string) $transport->getHtml();
        if (str_contains($html, 'price-history-notice')) {
            return;
        }
        $notice = $block->getLayout()->createBlock('pricehistory/notice')
            ->setProduct($product)
            ->setReference($reference);
        $transport->setHtml($html . $notice->toHtml());
    }

    #[Maho\Config\Observer('rss_catalog_special_collection_prepare', area: 'frontend', id: 'pricehistory_rss_special_collection')]
    public function joinRssReferencePrice(\Maho\Event\Observer $observer): void
    {
        $collection = $observer->getEvent()->getData('collection');
        if ($collection instanceof Mage_Catalog_Model_Resource_Product_Collection) {
            Mage::getSingleton('pricehistory/applier')->joinReferencePrice(
                $collection,
                Mage::app()->getStore((int) $observer->getEvent()->getData('store_id')),
                (int) $observer->getEvent()->getData('customer_group_id'),
            );
        }
    }

    /**
     * The RSS feed of special prices builds its rows without a product load, so it asks for each row here.
     */
    #[Maho\Config\Observer('rss_catalog_special_xml_callback', area: 'frontend', id: 'pricehistory_rss_special')]
    public function applyToRssRow(\Maho\Event\Observer $observer): void
    {
        $applier = Mage::getSingleton('pricehistory/applier');
        $store = Mage::app()->getStore((int) $observer->getEvent()->getData('store_id'));
        $groupId = (int) $observer->getEvent()->getData('customer_group_id');
        $row = $observer->getEvent()->getData('row');
        if (!$applier->isApplicable($store, $groupId) || !is_array($row) || empty($row['entity_id'])
            || !in_array($row['type_id'] ?? '', Maho_PriceHistory_Model_Applier::PRODUCT_TYPES, true)
        ) {
            return;
        }
        // A product whose reduction the store hides is not a special price, so the feed leaves it out
        $product = $observer->getEvent()->getData('product');
        $key = Maho_PriceHistory_Model_Applier::ROW_KEY_REFERENCE_PRICE;
        $referencePrice = array_key_exists($key, $row)
            ? ($row[$key] === null ? null : (float) $row[$key])
            : $applier->getReference((int) $row['entity_id'], $store, $groupId)?->getReferencePrice();
        if ($referencePrice === null) {
            $product->setData('allowed_in_rss', false);
            return;
        }
        $product->setData('crossed_out_price', $referencePrice);
        $product->setData('crossed_out_price_period_days', Mage::helper('pricehistory')->getPeriodDays((int) $store->getWebsiteId()));
    }

    /**
     * A list of reduced products, such as the Catalog On Sale Products widget, leaves out a hidden reduction.
     */
    #[Maho\Config\Observer('catalog_product_reduction_ids_filter', id: 'pricehistory_reduction_ids_filter')]
    public function filterReductionIds(\Maho\Event\Observer $observer): void
    {
        $transport = $observer->getEvent()->getData('transport');
        $store = $observer->getEvent()->getData('store');
        if (!$transport instanceof \Maho\DataObject || !$store instanceof Mage_Core_Model_Store) {
            return;
        }
        $productIds = array_values(array_map(intval(...), (array) $transport->getData('product_ids')));
        $transport->setData('product_ids', Mage::getSingleton('pricehistory/applier')->filterAnnouncedIds(
            $productIds,
            $store,
            (int) $observer->getEvent()->getData('customer_group_id'),
        ));
    }

    #[Maho\Config\Observer('api_product_dto_build', area: 'api', id: 'pricehistory_api_product')]
    public function addApiFields(\Maho\Event\Observer $observer): void
    {
        $product = $observer->getEvent()->getData('product');
        $dto = $observer->getEvent()->getData('dto');
        if (!$product instanceof Mage_Catalog_Model_Product || !$dto instanceof \Mage\Catalog\Api\Product
            || !in_array($product->getTypeId(), Maho_PriceHistory_Model_Applier::PRODUCT_TYPES, true)
        ) {
            return;
        }
        $applier = Mage::getSingleton('pricehistory/applier');
        $store = $product->getStore();
        $groupId = (int) $observer->getEvent()->getData('customer_group_id');
        if (!$applier->isApplicable($store, $groupId)) {
            return;
        }

        $reference = $product->getData(Maho_PriceHistory_Model_Applier::DATA_KEY_REFERENCE);
        // A row of the previous price says nothing about the current price
        $reference = $reference instanceof Maho_PriceHistory_Model_Reference && $product->isCrossedOutPriceCurrent() ? $reference : null;
        $referencePrice = $reference?->getReferencePrice();
        $announced = $referencePrice !== null && $dto->finalPrice !== null && $dto->finalPrice < $referencePrice;
        $dto->referencePrice = $announced ? $referencePrice : null;
        $dto->discountPercent = $announced ? (int) round(($referencePrice - $dto->finalPrice) / $referencePrice * 100) : null;
        $dto->lowestPrice = $reference?->getLowestPrice();
        $dto->lowestPricePeriodDays = Mage::helper('pricehistory')->getPeriodDays((int) $store->getWebsiteId());
    }
}
