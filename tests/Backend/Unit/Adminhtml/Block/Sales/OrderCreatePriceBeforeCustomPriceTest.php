<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A quote item of the default store view with a catalog price of $catalogPrice, a tax rate of 10%,
 * and the custom price $customPrice when it is not null.
 */
function priceBeforeCustomPriceItem(float $catalogPrice, ?float $customPrice): Mage_Sales_Model_Quote_Item
{
    $quote = Mage::getModel('sales/quote')->setStoreId((int) Mage::app()->getDefaultStoreView()->getId());
    $item = Mage::getModel('sales/quote_item')->setQuote($quote)->addData([
        'product_id' => 1,
        'name' => 'Test product',
        'base_original_price' => $catalogPrice,
        'tax_percent' => 10.0,
    ]);
    if ($customPrice !== null) {
        $item->setData('original_custom_price', $customPrice)->setData('custom_price', $customPrice);
    }
    return $item;
}

function priceBeforeCustomPriceBlock(): Mage_Adminhtml_Block_Sales_Order_Create_Items_Grid
{
    return Mage::app()->getLayout()->createBlock('adminhtml/sales_order_create_items_grid');
}

beforeEach(function (): void {
    $this->store = Mage::app()->getDefaultStoreView();
    $this->previousConfig = [];
    foreach ([
        Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX,
        Mage_Tax_Model_Config::CONFIG_XML_PATH_CROSS_BORDER_TRADE_ENABLED,
    ] as $path) {
        $this->previousConfig[$path] = $this->store->getConfig($path);
    }
});

afterEach(function (): void {
    foreach ($this->previousConfig as $path => $value) {
        $this->store->setConfig($path, $value);
    }
});

it('returns null for an item without a custom price', function (): void {
    $item = priceBeforeCustomPriceItem(36.0, null);

    expect(priceBeforeCustomPriceBlock()->getPriceBeforeCustomPrice($item, false))->toBeNull();
});

it('returns null for a custom line, whose custom price is its own price', function (): void {
    $item = priceBeforeCustomPriceItem(36.0, 32.4)->setData('product_id', null);

    expect(priceBeforeCustomPriceBlock()->getPriceBeforeCustomPrice($item, false))->toBeNull();
});

it('returns null when the custom price is equal to the catalog price', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '0');
    $item = priceBeforeCustomPriceItem(36.0, 36.0);

    expect(priceBeforeCustomPriceBlock()->getPriceBeforeCustomPrice($item, false))->toBeNull();
});

it('returns the catalog price when the catalog prices exclude tax', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '0');
    $item = priceBeforeCustomPriceItem(36.0, 32.4);
    $block = priceBeforeCustomPriceBlock();

    expect($block->getPriceBeforeCustomPrice($item, false))->toEqualWithDelta(36.0, 0.0001)
        ->and($block->getPriceBeforeCustomPrice($item, true))->toEqualWithDelta(39.6, 0.0001);
});

it('returns the catalog price when the catalog prices include tax', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '1');
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_CROSS_BORDER_TRADE_ENABLED, '1');
    $item = priceBeforeCustomPriceItem(39.6, 35.64);
    $block = priceBeforeCustomPriceBlock();

    expect($block->getPriceBeforeCustomPrice($item, true))->toEqualWithDelta(39.6, 0.0001)
        ->and($block->getPriceBeforeCustomPrice($item, false))->toEqualWithDelta(36.0, 0.0001);
});
