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
 * and the custom price $customPrice.
 */
function priceBeforeCustomPriceItem(float $catalogPrice, float $customPrice): Mage_Sales_Model_Quote_Item
{
    $quote = Mage::getModel('sales/quote')->setStoreId((int) Mage::app()->getDefaultStoreView()->getId());
    return Mage::getModel('sales/quote_item')->setQuote($quote)->addData([
        'product_id' => 1,
        'name' => 'Test product',
        'base_original_price' => $catalogPrice,
        'tax_percent' => 10.0,
        'original_custom_price' => $customPrice,
        'custom_price' => $customPrice,
    ]);
}

/**
 * A product with a tax class that has no rate at the store origin: no tax class uses this ID,
 * which is in the smallint range of the tax calculation table.
 */
function priceBeforeCustomPriceProduct(): Mage_Catalog_Model_Product
{
    return Mage::getModel('catalog/product')->setTaxClassId(32000);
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
        Mage_Tax_Model_Config::CONFIG_XML_PATH_APPLY_ON,
        Mage_Weee_Helper_Data::XML_PATH_FPT_ENABLED,
        'tax/weee/display_sales',
    ] as $path) {
        $this->previousConfig[$path] = $this->store->getConfig($path);
    }
});

afterEach(function (): void {
    foreach ($this->previousConfig as $path => $value) {
        $this->store->setConfig($path, $value);
    }
});

it('returns null for a custom line, whose custom price is its own price', function (): void {
    $item = priceBeforeCustomPriceItem(36.0, 32.4)->setData('product_id');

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
    $item = priceBeforeCustomPriceItem(39.6, 35.64)->setData('product', priceBeforeCustomPriceProduct());
    $block = priceBeforeCustomPriceBlock();

    expect($block->getPriceBeforeCustomPrice($item, true))->toEqualWithDelta(39.6, 0.0001)
        ->and($block->getPriceBeforeCustomPrice($item, false))->toEqualWithDelta(36.0, 0.0001);
});

it('converts the catalog price to the tax rate of the item when cross border trade is off', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '1');
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_CROSS_BORDER_TRADE_ENABLED, '0');
    $item = priceBeforeCustomPriceItem(39.6, 35.64)
        ->setData('product', priceBeforeCustomPriceProduct());
    $block = priceBeforeCustomPriceBlock();

    expect($block->getPriceBeforeCustomPrice($item, true))->toEqualWithDelta(43.56, 0.0001)
        ->and($block->getPriceBeforeCustomPrice($item, false))->toEqualWithDelta(39.6, 0.0001);
});

it('rounds the price excl. tax as the tax collector does, with another rate for the customer', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '1');
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_CROSS_BORDER_TRADE_ENABLED, '0');
    // The sample data taxes "Taxable Goods" with 8.25% at the store origin (California)
    $item = priceBeforeCustomPriceItem(28.0, 20.0)
        ->setData('tax_percent', 8.375)
        ->setData('product', Mage::getModel('catalog/product')->setTaxClassId(2));
    $block = priceBeforeCustomPriceBlock();

    // 28 / 1.0825 * 1.08375 = 28.03, and 28.03 less its rounded tax of 2.17 is 25.86, not 28 / 1.0825 = 25.87
    expect($block->getPriceBeforeCustomPrice($item, true))->toEqualWithDelta(28.03, 0.0001)
        ->and($block->getPriceBeforeCustomPrice($item, false))->toEqualWithDelta(25.86, 0.0001);
});

it('returns null when the custom price as typed is equal to the catalog price, with another rate for the customer', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '1');
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_CROSS_BORDER_TRADE_ENABLED, '0');
    $item = priceBeforeCustomPriceItem(39.6, 39.6)
        ->setData('product', priceBeforeCustomPriceProduct());

    expect(priceBeforeCustomPriceBlock()->getPriceBeforeCustomPrice($item, true))->toBeNull();
});

it('adds the fixed product tax to the catalog price, as the Price column does', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '0');
    $this->store->setConfig(Mage_Weee_Helper_Data::XML_PATH_FPT_ENABLED, '1');
    $this->store->setConfig('tax/weee/display_sales', '0');
    $item = priceBeforeCustomPriceItem(36.0, 32.4)->addData([
        'weee_tax_applied_amount' => 2.0,
        'weee_tax_disposition' => 0.0,
        'weee_tax_applied' => Mage::helper('core')->jsonEncode([['amount' => 2.0, 'amount_incl_tax' => 2.2]]),
    ]);
    $block = priceBeforeCustomPriceBlock();

    expect($block->getPriceBeforeCustomPrice($item, false))->toEqualWithDelta(38.0, 0.0001)
        ->and($block->getPriceBeforeCustomPrice($item, true))->toEqualWithDelta(41.8, 0.0001);
});

it('rounds the custom price as typed before it compares it', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '0');

    expect(priceBeforeCustomPriceBlock()->getPriceBeforeCustomPrice(priceBeforeCustomPriceItem(10.0, 9.995), true))->toBeNull();
});
