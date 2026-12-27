<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

$taxConfigPaths = [
    'tax/calculation/price_includes_tax',
    'tax/calculation/cross_border_trade_enabled',
    'tax/calculation/based_on',
    'tax/defaults/country',
    'shipping/origin/country_id',
];
$originalTaxConfig = [];

beforeEach(function () use ($taxConfigPaths, &$originalTaxConfig): void {
    $store = Mage::app()->getStore(1);
    foreach ($taxConfigPaths as $path) {
        $originalTaxConfig[$path] = $store->getConfig($path);
    }
});

afterEach(function () use (&$originalTaxConfig): void {
    $store = Mage::app()->getStore(1);
    foreach ($originalTaxConfig as $path => $value) {
        $store->setConfig($path, $value);
    }
});

/** Delete only a record that exists. A delete on an empty id runs a query with an empty id. */
function deleteTaxRecordByCode(string $model, string $code): void
{
    $record = Mage::getModel($model)->load($code, 'code');
    if ($record->getId()) {
        $record->delete();
    }
}

/** A feed is enough for the adjuster. It reads only the tax mode and the store. */
function taxFeed(string $taxMode): Maho_FeedManager_Model_Feed
{
    return Mage::getModel('feedmanager/feed')
        ->setPlatform('custom')
        ->setStoreId(1)
        ->setTaxMode($taxMode);
}

/** A product with a 22 percent rate already set, so the adjuster does not query a rate. */
function taxProduct(float $price = 20.00, ?int $taxClassId = 2): Mage_Catalog_Model_Product
{
    $product = Mage::getModel('catalog/product')
        ->setId(1)
        ->setTypeId('simple')
        ->setStoreId(1)
        ->setPrice($price);

    if ($taxClassId !== null) {
        $product->setTaxClassId($taxClassId)->setTaxPercent(22);
    }

    return $product;
}

describe('Feed tax mode', function (): void {
    it('adjusts the price to the tax mode of the feed', function (int $priceIncludesTax, ?int $crossBorderTrade, string $taxMode, float $price, float $expected): void {
        $store = Mage::app()->getStore(1);
        $store->setConfig('tax/calculation/price_includes_tax', $priceIncludesTax);
        if ($crossBorderTrade !== null) {
            $store->setConfig('tax/calculation/cross_border_trade_enabled', $crossBorderTrade);
        }

        $adjuster = new Maho_FeedManager_Model_Price_TaxAdjuster(taxFeed($taxMode));

        expect($adjuster->adjust(taxProduct(), $price))->toBe($expected);
    })->with([
        'adds tax when the store stores prices without tax and the feed asks for tax' => [0, null, 'incl', 20.00, 24.40],
        'adds tax to the price rounded to cents, as the cart does' => [0, null, 'incl', 11.4754, 14.01],
        'leaves the price alone when the feed asks for the mode the store already stores' => [0, null, 'excl', 20.00, 20.00],
        'removes tax when the store stores prices with tax and the feed asks for none' => [1, 1, 'excl', 24.40, 20.00],
        'keeps a tax inclusive price when the feed asks for tax' => [1, null, 'incl', 24.40, 24.40],
    ]);

    it('treats a missing tax mode as "include tax"', function (): void {
        Mage::app()->getStore(1)->setConfig('tax/calculation/price_includes_tax', 0);

        $feed = Mage::getModel('feedmanager/feed')->setPlatform('custom')->setStoreId(1);
        $adjuster = new Maho_FeedManager_Model_Price_TaxAdjuster($feed);

        expect($adjuster->adjust(taxProduct(), 20.00))->toBe(24.40);
    });

    it('leaves a product without a tax class alone', function (): void {
        Mage::app()->getStore(1)->setConfig('tax/calculation/price_includes_tax', 0);

        $adjuster = new Maho_FeedManager_Model_Price_TaxAdjuster(taxFeed('incl'));

        expect($adjuster->adjust(taxProduct(20.00, null), 20.00))->toBe(20.00);
    });

    it('returns null for a price that is not a number', function (): void {
        Mage::app()->getStore(1)->setConfig('tax/calculation/price_includes_tax', 0);

        $adjuster = new Maho_FeedManager_Model_Price_TaxAdjuster(taxFeed('incl'));

        expect($adjuster->adjust(taxProduct(), null))->toBeNull();
        expect($adjuster->adjust(taxProduct(), ''))->toBeNull();
    });
});

describe('Feed tax destination', function (): void {
    /**
     * The sample data has no rate for this country, so only this test resolves the rate.
     * The rule links the rate to the default customer class and to product class 2.
     */
    beforeEach(function (): void {
        deleteTaxRecordByCode('tax/calculation_rule', 'feedmanager-test-rule');
        deleteTaxRecordByCode('tax/calculation_rate', 'feedmanager-test-at');

        $rate = Mage::getModel('tax/calculation_rate')
            ->setCode('feedmanager-test-at')
            ->setTaxCountryId('AT')
            ->setTaxRegionId(0)
            ->setTaxPostcode('*')
            ->setRate(50)
            ->save();

        Mage::getModel('tax/calculation_rule')
            ->setCode('feedmanager-test-rule')
            ->setPriority(0)
            ->setPosition(0)
            ->setTaxRate([$rate->getId()])
            ->setTaxCustomerClass([Mage::getSingleton('tax/calculation')->getDefaultCustomerTaxClass(Mage::app()->getStore(1))])
            ->setTaxProductClass([2])
            ->save();
    });

    afterEach(function (): void {
        deleteTaxRecordByCode('tax/calculation_rule', 'feedmanager-test-rule');
        deleteTaxRecordByCode('tax/calculation_rate', 'feedmanager-test-at');
    });

    it('uses the shipping origin when "based on" is origin', function (): void {
        $store = Mage::app()->getStore(1);
        $store->setConfig('tax/calculation/price_includes_tax', 0);
        $store->setConfig('tax/calculation/based_on', 'origin');
        $store->setConfig('shipping/origin/country_id', 'AT');
        $store->setConfig('tax/defaults/country', 'US');

        $adjuster = new Maho_FeedManager_Model_Price_TaxAdjuster(taxFeed('incl'));

        expect($adjuster->adjust(taxProduct(20.00, 2)->unsetData('tax_percent'), 20.00))->toBe(30.00);
    });

    it('uses the tax defaults when "based on" is not origin', function (): void {
        $store = Mage::app()->getStore(1);
        $store->setConfig('tax/calculation/price_includes_tax', 0);
        $store->setConfig('tax/calculation/based_on', 'shipping');
        $store->setConfig('shipping/origin/country_id', 'US');
        $store->setConfig('tax/defaults/country', 'AT');

        $adjuster = new Maho_FeedManager_Model_Price_TaxAdjuster(taxFeed('incl'));

        expect($adjuster->adjust(taxProduct(20.00, 2)->unsetData('tax_percent'), 20.00))->toBe(30.00);
    });
});
