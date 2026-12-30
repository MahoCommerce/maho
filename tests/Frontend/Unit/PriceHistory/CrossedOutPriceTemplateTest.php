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

it('crosses out the regular price without a price history', function () use ($product, $render, $money): void {
    $html = $render($product());

    expect($html)->toContain('old-price')
        ->toContain($money(100.0))
        ->toContain('-20%');
});

it('crosses out the price that the price history sets, and computes the discount from it', function () use ($product, $render, $money): void {
    $html = $render($product()->setCrossedOutPrice(90.0));

    expect($html)->toContain('old-price')
        ->toContain($money(90.0))
        ->toContain('-11%')
        ->not->toContain($money(100.0))
        ->not->toContain('-20%');
});

it('shows only the final price when the price history announces no reduction', function () use ($product, $render, $money): void {
    $html = $render($product()->setCrossedOutPrice(null));

    expect($html)->not->toContain('old-price')
        ->not->toContain('discount-percent')
        ->not->toContain($money(100.0))
        ->toContain($money(80.0));
});

it('shows no reduction when the crossed-out price is not above the final price', function () use ($product, $render): void {
    $html = $render($product()->setCrossedOutPrice(80.0));

    expect($html)->not->toContain('old-price')
        ->not->toContain('discount-percent');
});

it('gives the product page script the crossed-out price as the old price', function () use ($product): void {
    $helper = Mage::helper('catalog/product_type_composite');

    expect($helper->prepareJsonProductConfig($product())['productOldPrice'])->toBe(100.0)
        ->and($helper->prepareJsonProductConfig($product()->setCrossedOutPrice(90.0))['productOldPrice'])->toBe(90.0)
        ->and($helper->prepareJsonProductConfig($product()->setCrossedOutPrice(null))['productOldPrice'])->toBe(80.0)
        ->and($helper->prepareOldPrice($product()->setCrossedOutPrice(90.0), 10.0, true))->toBe('9');
});

it('renders the lowest price notice, with the amount when the store shows it', function () use ($product, $money): void {
    $store = Mage::app()->getStore();
    $notice = static fn(int $days = 30): string => Mage::app()->getLayout()->createBlock('pricehistory/notice')
        ->setProduct($product()->setCrossedOutPrice(90.0)->setCrossedOutPricePeriodDays($days))
        ->toHtml();

    expect($notice())->toContain('Lowest price in the 30 days before the reduction: ' . $money(90.0))
        // The history is shorter than the period, so the notice must not name 30 days
        ->and($notice(0))->toContain('Lowest recorded price before the reduction: ' . $money(90.0))
        ->not->toContain('days');

    $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_NOTICE_SHOWS_AMOUNT, '0');
    try {
        expect($notice())->toContain('Lowest price in the 30 days before the reduction.')
            ->not->toContain($money(90.0));
    } finally {
        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_NOTICE_SHOWS_AMOUNT, '1');
    }
});

it('appends the notice after a price box that crosses out the price of the history', function () use ($product): void {
    $store = Mage::app()->getStore();
    $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED, '1');
    $append = static function (Mage_Catalog_Model_Product $product, string $idSuffix = '', string $html = '<p class="old-price"></p>', bool $showsCrossedOutPrice = true): string {
        $block = Mage::app()->getLayout()->createBlock('catalog/product_price')->setProduct($product)->setIdSuffix($idSuffix)
            ->setData('shows_crossed_out_price', $showsCrossedOutPrice);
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
            ->and($append($withReference(90.0), showsCrossedOutPrice: false))->not->toContain('price-history-notice')
            ->and(substr_count($append($withReference(90.0), '', '<p class="old-price"></p><p class="price-history-notice"></p>'), 'price-history-notice'))->toBe(1)
            ->and($append($product()))->not->toContain('price-history-notice');

        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_SHOW_NOTICE, '0');
        expect($append($withReference(90.0)))->not->toContain('price-history-notice');
    } finally {
        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED, '0');
        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_SHOW_NOTICE, '1');
    }
});

it('crosses out the price of the history in the price alert and the stock alert emails', function (string $block) use ($product, $money): void {
    $render = static function (Mage_Catalog_Model_Product $product) use ($block): string {
        $alert = Mage::app()->getLayout()->createBlock($block);
        $alert->addProduct($product->setName('Alert Product'));
        return $alert->toHtml();
    };

    expect($render($product()->setCrossedOutPrice(90.0)->setCrossedOutPricePeriodDays(30)))->toContain('line-through')
        ->toContain('Lowest price in the 30 days before the reduction:')
        ->not->toContain('Regular Price:')
        ->and($render($product()->setCrossedOutPrice(90.0)->setCrossedOutPricePeriodDays(0)))
        ->toContain('Lowest recorded price before the reduction:')
        ->toContain($money(90.0))
        ->and($render($product()->setCrossedOutPrice(null)))->not->toContain('line-through')
        ->toContain($money(80.0))
        ->not->toContain($money(100.0));
})->with(['productalert/email_price', 'productalert/email_stock']);

it('shows no reduction when the crossed-out price belongs to another final price', function () use ($product, $render): void {
    $current = $product()->setCrossedOutPrice(90.0)->setCrossedOutFinalPrice(80.0);
    $outdated = $product()->setCrossedOutPrice(100.0)->setCrossedOutFinalPrice(90.0);

    expect($render($current))->toContain('old-price')
        ->and($outdated->getCrossedOutPrice())->toBeNull()
        ->and($render($outdated))->not->toContain('old-price');
});

it('adds the notice to the price template, but not to an MSRP', function (string $template, bool $hasNotice) use ($product): void {
    Mage::app()->loadAreaPart(Mage_Core_Model_App_Area::AREA_FRONTEND, Mage_Core_Model_App_Area::PART_EVENTS);
    $store = Mage::app()->getStore();
    $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED, '1');
    try {
        $html = Mage::app()->getLayout()->createBlock('catalog/product_price')
            ->setTemplate($template)
            ->setProduct($product()->setData('msrp', 150.0)->setCrossedOutPrice(90.0)
                ->setData(Maho_PriceHistory_Model_Applier::DATA_KEY_REFERENCE, Mage::getModel('pricehistory/reference')))
            ->toHtml();
        expect($html)->toContain('old-price')
            ->and(str_contains($html, 'price-history-notice'))->toBe($hasNotice);
    } finally {
        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED, '0');
    }
})->with([
    'price' => ['catalog/product/price.phtml', true],
    'MSRP' => ['catalog/product/price_msrp_noform.phtml', false],
]);

it('gives the Markdown product page the crossed-out price', function () use ($product, $money): void {
    $price = static fn(Mage_Catalog_Model_Product $product): string => new ReflectionMethod(Maho_ContentNegotiation_Model_Renderer_Product::class, 'price')
        ->invoke(new Maho_ContentNegotiation_Model_Renderer_Product(), $product);

    expect($price($product()))->toContain('regular price')
        ->and($price($product()->setCrossedOutPrice(90.0)->setCrossedOutPricePeriodDays(30)))
        ->toContain('lowest price in the 30 days before the reduction: ')
        ->not->toContain('regular price')
        ->and($price($product()->setCrossedOutPrice(null)))->not->toContain('(');
});

it('adds the notice one time when the same block renders the tier prices after the price', function () use ($product): void {
    Mage::app()->loadAreaPart(Mage_Core_Model_App_Area::AREA_FRONTEND, Mage_Core_Model_App_Area::PART_EVENTS);
    $store = Mage::app()->getStore();
    $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED, '1');
    try {
        $block = Mage::app()->getLayout()->createBlock('catalog/product_price')
            ->setProduct($product()->setCrossedOutPrice(90.0)
                ->setData(Maho_PriceHistory_Model_Applier::DATA_KEY_REFERENCE, Mage::getModel('pricehistory/reference')));
        $html = $block->setTemplate('catalog/product/price.phtml')->toHtml()
            . $block->setTemplate('catalog/product/view/tierprices.phtml')->toHtml();
        expect(substr_count($html, 'price-history-notice'))->toBe(1);
    } finally {
        $store->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED, '0');
    }
});

describe('the notice in report mode', function () use ($product, $render, $money): void {
    $config = [
        Maho_PriceHistory_Helper_Data::XML_PATH_ENABLED => '1',
        Maho_PriceHistory_Helper_Data::XML_PATH_DISPLAY_MODE => Maho_PriceHistory_Helper_Data::DISPLAY_MODE_REPORT_ONLY,
        Maho_PriceHistory_Helper_Data::XML_PATH_REPORT_ONLY_NOTICE => '1',
    ];
    $original = [];

    beforeEach(function () use ($config, &$original): void {
        Mage::app()->loadAreaPart(Mage_Core_Model_App_Area::AREA_FRONTEND, Mage_Core_Model_App_Area::PART_EVENTS);
        foreach ($config as $path => $value) {
            $original[$path] = Mage::app()->getStore()->getConfig($path);
            Mage::app()->getStore()->setConfig($path, $value);
        }
    });

    afterEach(function () use (&$original): void {
        foreach ($original as $path => $value) {
            Mage::app()->getStore()->setConfig($path, $value);
        }
    });

    $withRow = static fn(?float $lowestPrice, float $finalPrice = 80.0, bool $isReduced = true): Mage_Catalog_Model_Product => $product()->setData(
        Maho_PriceHistory_Model_Applier::DATA_KEY_REFERENCE,
        Mage::getModel('pricehistory/reference')->setFinalPrice($finalPrice)->setLowestPrice($lowestPrice)->setIsReduced($isReduced),
    );

    it('keeps the prices of the store and names the period without an amount', function () use ($withRow, $render, $money): void {
        $html = $render($withRow(100.0));

        expect($html)->toContain($money(100.0))
            ->toContain('-20%')
            ->toContain('Lowest price in the 30 days before the reduction.')
            ->not->toContain('before the reduction:');
    });

    it('shows only when the history does not disprove the statement', function (Closure $getProduct, bool $shows) use ($render): void {
        $html = $render($getProduct());

        expect($html)->toContain('old-price')
            ->and(str_contains($html, 'price-history-notice'))->toBe($shows);
    })->with([
        'the row has no lowest price' => [fn(): Mage_Catalog_Model_Product => $withRow(null), true],
        'the product has no row' => [fn(): Mage_Catalog_Model_Product => $product()->setData(Maho_PriceHistory_Model_Applier::DATA_KEY_REFERENCE, null), true],
        'the crossed-out price is above the lowest price' => [fn(): Mage_Catalog_Model_Product => $withRow(90.0), false],
        'the row belongs to the previous price' => [fn(): Mage_Catalog_Model_Product => $withRow(null, 85.0), false],
        'the row has the same price without a reduction' => [fn(): Mage_Catalog_Model_Product => $withRow(100.0, 80.0, false), false],
        'the rows are outdated or the customer group is not tracked' => [$product, false],
    ]);

    it('is off by default', function () use ($withRow, $render): void {
        Mage::app()->getStore()->setConfig(Maho_PriceHistory_Helper_Data::XML_PATH_REPORT_ONLY_NOTICE, '0');

        expect((string) Mage::getConfig()->getNode('default/' . Maho_PriceHistory_Helper_Data::XML_PATH_REPORT_ONLY_NOTICE))->toBe('0')
            ->and($render($withRow(null)))->not->toContain('price-history-notice');
    });
});
