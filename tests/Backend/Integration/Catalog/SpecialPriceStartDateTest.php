<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A special price without a start date starts on the store day of the save. The start date is a
 * day: a store time in the hour that a DST change repeats reads back one hour later, so the
 * special price did not apply in that hour.
 */
it('sets the store day without a time as the start date of a new special price', function (): void {
    $product = Mage::getModel('catalog/product')->setSpecialPrice(39.99);
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'special_from_date');

    $attribute->getBackend()->beforeSave($product);

    $storeDay = Mage::app()->getLocale()->utcToStore()->format(Mage_Core_Model_Locale::DATE_FORMAT);
    expect($product->getSpecialFromDate())->toBe($storeDay . ' 00:00:00')
        ->and(Mage::app()->getLocale()->isStoreDateInInterval(null, $product->getSpecialFromDate()))->toBeTrue();
});

it('keeps an empty start date when the product has no special price', function (): void {
    $product = Mage::getModel('catalog/product');
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'special_from_date');

    $attribute->getBackend()->beforeSave($product);

    expect($product->getSpecialFromDate())->toBeNull();
});

it('charges the same price in the cart as in the price index', function (float $specialPrice, float $expected): void {
    $product = Mage::getModel('catalog/product')
        ->setStoreId(0)
        ->setSku('special-price-' . uniqid())
        ->setName('Special Price')
        ->setPrice(10.0)
        ->setSpecialPrice($specialPrice)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setAttributeSetId(4)
        ->setWebsiteIds([1])
        ->setData('stock_data', ['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1])
        ->save();

    try {
        Mage::getResourceSingleton('catalog/product_indexer_price')->reindexProductIds([(int) $product->getId()]);
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $indexPrice = $adapter->fetchOne(
            $adapter->select()
                ->from($resource->getTableName('catalog/product_index_price'), ['final_price'])
                ->where('entity_id = ?', $product->getId())
                ->where('website_id = ?', 1)
                ->where('customer_group_id = ?', Mage_Customer_Model_Group::NOT_LOGGED_IN_ID),
        );

        $quote = Mage::getModel('sales/quote')->setStoreId(1);
        $item = $quote->addProduct(
            Mage::getModel('catalog/product')->setStoreId(1)->load($product->getId()),
            new \Maho\DataObject(['qty' => 2]),
        );
        $quote->getShippingAddress()->setCountryId('US');
        $quote->getBillingAddress()->setCountryId('US');
        $quote->collectTotals();

        expect(['cart' => (float) $item->getPrice(), 'index' => is_numeric($indexPrice) ? (float) $indexPrice : null])
            ->toBe(['cart' => $expected, 'index' => $expected]);
    } finally {
        Mage::register('isSecureArea', true, true);
        $product->delete();
        Mage::unregister('isSecureArea');
    }
})->with([
    'a special price of 0' => [0.0, 0.0],
    'a negative special price' => [-5.0, 10.0],
]);
