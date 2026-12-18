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
 * A product with the tax rate of the customer (10%) and a tax class with no rate at the store origin.
 */
function priceBeforeCustomPriceProduct(): Mage_Catalog_Model_Product
{
    return Mage::getModel('catalog/product')->setTaxClassId(999999)->setTaxPercent(10.0);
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
    $item = priceBeforeCustomPriceItem(39.6, 35.64);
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

it('returns null when the customer pays the converted catalog price', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '1');
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_CROSS_BORDER_TRADE_ENABLED, '0');
    $item = priceBeforeCustomPriceItem(39.6, 39.6)
        ->setData('product', priceBeforeCustomPriceProduct())
        ->setData('price_incl_tax', 43.56);
    $block = priceBeforeCustomPriceBlock();

    expect($block->getPriceBeforeCustomPrice($item, true))->toBeNull();

    $item->setData('price_incl_tax', 47.92);
    expect($block->getPriceBeforeCustomPrice($item, true))->toEqualWithDelta(43.56, 0.0001);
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

it('takes the price that the customer pays from the row total when the item has no unit price', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '1');
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_CROSS_BORDER_TRADE_ENABLED, '1');
    $item = priceBeforeCustomPriceItem(39.6, 39.6)->addData(['qty' => 2, 'row_total_incl_tax' => 79.2]);

    expect(priceBeforeCustomPriceBlock()->getPriceBeforeCustomPrice($item, true))->toBeNull();
});

it('compares the typed custom price when the tax applies to the original price', function (): void {
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_PRICE_INCLUDES_TAX, '1');
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_CROSS_BORDER_TRADE_ENABLED, '0');
    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_APPLY_ON, '1');
    $item = priceBeforeCustomPriceItem(39.6, 39.6)
        ->setData('product', priceBeforeCustomPriceProduct())
        ->setData('price_incl_tax', 43.56);
    $block = priceBeforeCustomPriceBlock();

    expect($block->getPriceBeforeCustomPrice($item, true))->toEqualWithDelta(43.56, 0.0001);

    $item->setData('original_custom_price', 43.56)->setData('custom_price', 43.56);
    expect($block->getPriceBeforeCustomPrice($item, true))->toBeNull();

    $this->store->setConfig(Mage_Tax_Model_Config::CONFIG_XML_PATH_CROSS_BORDER_TRADE_ENABLED, '1');
    expect($block->getPriceBeforeCustomPrice(priceBeforeCustomPriceItem(10.0, 9.995), true))->toBeNull();
});
