<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

$taxConfigPaths = ['tax/calculation/price_includes_tax', 'tax/display/type'];
$originalTaxConfig = [];

beforeEach(function () use ($taxConfigPaths, &$originalTaxConfig): void {
    $store = Mage::app()->getStore();
    foreach ($taxConfigPaths as $path) {
        $originalTaxConfig[$path] = $store->getConfig($path);
    }
    $store->setConfig('tax/calculation/price_includes_tax', '1');
    $store->setConfig('tax/display/type', (string) Mage_Tax_Model_Config::DISPLAY_TYPE_INCLUDING_TAX);
});

afterEach(function () use (&$originalTaxConfig): void {
    $store = Mage::app()->getStore();
    foreach ($originalTaxConfig as $path => $value) {
        $store->setConfig($path, $value);
    }
});

$product = static fn(): Mage_Catalog_Model_Product => Mage::getModel('catalog/product')
    ->setId(1)
    ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
    ->setStoreId(Mage::app()->getStore()->getId())
    ->setTaxPercent(0)
    ->setAppliedRates([])
    ->addData(['price' => 100.0, 'final_price' => 80.0]);

$render = static fn(Mage_Catalog_Model_Product $product): string => Mage::app()->getLayout()
    ->createBlock('catalog/product_price')
    ->setTemplate('catalog/product/price.phtml')
    ->setProduct($product)
    ->toHtml();

$money = static fn(float $price): string => trim(strip_tags(Mage::helper('core')->formatPrice($price, false)));

it('crosses out the regular price without a price history', function () use ($product, $render, $money) {
    $html = $render($product());

    expect($html)->toContain('old-price')
        ->toContain($money(100.0))
        ->toContain('-20%');
});

it('crosses out the price that the price history sets, and computes the discount from it', function () use ($product, $render, $money) {
    $html = $render($product()->setCrossedOutPrice(90.0));

    expect($html)->toContain('old-price')
        ->toContain($money(90.0))
        ->toContain('-11%')
        ->not->toContain($money(100.0))
        ->not->toContain('-20%');
});

it('shows only the final price when the price history announces no reduction', function () use ($product, $render, $money) {
    $html = $render($product()->setCrossedOutPrice(null));

    expect($html)->not->toContain('old-price')
        ->not->toContain('discount-percent')
        ->not->toContain($money(100.0))
        ->toContain($money(80.0));
});

it('shows no reduction when the crossed-out price is not above the final price', function () use ($product, $render) {
    $html = $render($product()->setCrossedOutPrice(80.0));

    expect($html)->not->toContain('old-price')
        ->not->toContain('discount-percent');
});

it('gives the product page script the crossed-out price as the old price', function () use ($product) {
    $helper = Mage::helper('catalog/product_type_composite');

    expect($helper->prepareJsonProductConfig($product())['productOldPrice'])->toBe(100.0)
        ->and($helper->prepareJsonProductConfig($product()->setCrossedOutPrice(90.0))['productOldPrice'])->toBe(90.0)
        ->and($helper->prepareJsonProductConfig($product()->setCrossedOutPrice(null))['productOldPrice'])->toBe(80.0)
        ->and($helper->prepareOldPrice($product()->setCrossedOutPrice(90.0), 10.0, true))->toBe('9');
});

it('renders the lowest price notice, with the amount when the store shows it', function () use ($product, $money) {
    $store = Mage::app()->getStore();
    $notice = static fn(): string => Mage::app()->getLayout()->createBlock('pricehistory/notice')
        ->setProduct($product()->setCrossedOutPrice(90.0))
        ->toHtml();

    expect($notice())->toContain('Lowest price in the last 30 days.')
        ->not->toContain($money(90.0));

    $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_NOTICE_SHOWS_AMOUNT, '1');
    try {
        expect($notice())->toContain('Lowest price in the last 30 days: ' . $money(90.0));
    } finally {
        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_NOTICE_SHOWS_AMOUNT, '0');
    }
});

it('appends the notice after a price box that crosses out the price of the history', function () use ($product) {
    $store = Mage::app()->getStore();
    $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED, '1');
    $append = static function (Mage_Catalog_Model_Product $product, string $idSuffix = '', string $html = '<div class="price-box"><p class="old-price"></p></div>'): string {
        $block = Mage::app()->getLayout()->createBlock('catalog/product_price')->setProduct($product)->setIdSuffix($idSuffix);
        $transport = new \Maho\DataObject(['html' => $html]);
        $event = new \Maho\Event\Observer();
        $event->setEvent(new \Maho\Event(['block' => $block, 'transport' => $transport]));
        new Maho_PriceHistory_Model_Observer()->appendNotice($event);
        return (string) $transport->getHtml();
    };
    $withReference = static fn(?float $crossedOutPrice): Mage_Catalog_Model_Product => $product()
        ->setCrossedOutPrice($crossedOutPrice)
        ->setData(Maho_PriceHistory_Model_Applier::DATA_KEY_REFERENCE, Mage::getModel('pricehistory/reference'));

    try {
        expect($append($withReference(90.0)))->toContain('price-history-notice')
            ->and($append($withReference(90.0), '_clone'))->not->toContain('price-history-notice')
            ->and($append($withReference(90.0), '', ''))->not->toContain('price-history-notice')
            ->and(substr_count($append($withReference(90.0), '', '<p class="old-price"></p><p class="price-history-notice"></p>'), 'price-history-notice'))->toBe(1)
            ->and($append($withReference(null)))->not->toContain('price-history-notice')
            ->and($append($product()))->not->toContain('price-history-notice');

        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_SHOW_NOTICE, '0');
        expect($append($withReference(90.0)))->not->toContain('price-history-notice');
    } finally {
        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED, '0');
        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_SHOW_NOTICE, '1');
    }
});

it('crosses out the price of the history in the price alert and the stock alert emails', function (string $block) use ($product, $money) {
    $render = static function (Mage_Catalog_Model_Product $product) use ($block): string {
        $alert = Mage::app()->getLayout()->createBlock($block);
        $alert->addProduct($product->setName('Alert Product'));
        return $alert->toHtml();
    };

    expect($render($product()->setCrossedOutPrice(90.0)))->toContain('line-through')
        ->toContain($money(90.0))
        ->and($render($product()->setCrossedOutPrice(null)))->not->toContain('line-through')
        ->toContain($money(80.0))
        ->not->toContain($money(100.0));
})->with(['productalert/email_price', 'productalert/email_stock']);
