<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/** @param array<string, mixed> $data */
function computedValueRow(array $data, string $taxMode = 'excl'): array
{
    $product = Mage::getResourceModel('catalog/product_collection')
        ->setStoreId(1)
        ->addAttributeToSelect('*')
        ->addAttributeToFilter('type_id', 'virtual')
        ->setPageSize(1)
        ->getFirstItem();
    if (!$product->getId()) {
        $product = Mage::getModel('catalog/product')->setTypeId('virtual')->setId(987654321)->setStoreId(1);
    }
    $feed = Mage::getModel('feedmanager/feed')->setPlatform('custom')->setStoreId(1)->setTaxMode($taxMode);
    $mapper = new Maho_FeedManager_Model_Mapper($feed);
    $mapper->setExtractGallery(false);

    return $mapper->extractProductData($product->addData($data + ['tax_class_id' => 0]));
}

describe('A computed value of the feed row', function (): void {
    it('gives the stock as text in both formats', function (bool $isSalable, string $text, string $underscore): void {
        $row = computedValueRow(['is_salable' => $isSalable]);

        expect($row['_availability'])->toBe($text)
            ->and($row['_availability_underscore'])->toBe($underscore);
    })->with([
        'in stock' => [true, 'in stock', 'in_stock'],
        'sold out' => [false, 'out of stock', 'out_of_stock'],
    ]);

    it('tells if the product has a GTIN or an MPN', function (?string $gtin, ?string $mpn, string $expected): void {
        $method = new ReflectionMethod(Maho_FeedManager_Model_Mapper::class, '_getComputedValues');

        expect($method->invoke(null, ['gtin' => $gtin, 'mpn' => $mpn], true)['_identifier_exists'])->toBe($expected);
    })->with([
        'a GTIN' => ['4006381333931', null, 'yes'],
        'an MPN' => [null, 'AB-1', 'yes'],
        'both' => ['4006381333931', 'AB-1', 'yes'],
        'neither' => [null, '', 'no'],
        'only spaces' => [' ', ' ', 'no'],
    ]);

    it('tells if the GTIN or the MPN that the feed exports exists', function (string $mode, array $row, string $expected): void {
        expect(Maho_FeedManager_Model_Mapper::getValueWithParentMode('_identifier_exists', $row, $mode))->toBe($expected);
    })->with([
        'the MPN of the parent' => ['if_empty', ['_mpn' => '', '_identifier_exists' => 'no', 'parent__mpn' => 'P-1'], 'yes'],
        'a SKU that an item template writes into the MPN' => ['if_empty', ['mpn' => 'SKU-1', '_mpn' => '', '_identifier_exists' => 'no', 'parent_mpn' => 'SKU-2', 'parent__mpn' => ''], 'no'],
        'the MPN of the variant' => ['if_empty', ['_mpn' => 'V-1', '_identifier_exists' => 'yes', 'parent__mpn' => null], 'yes'],
        'no identifier' => ['if_empty', ['_mpn' => '', '_identifier_exists' => 'no', 'parent__mpn' => ''], 'no'],
        'the parent has none, so the feed exports that of the variant' => [
            'always',
            ['_mpn' => 'V-1', '_identifier_exists' => 'yes', 'parent__mpn' => null, 'parent__identifier_exists' => 'no'],
            'yes',
        ],
        'only the variant counts' => ['', ['_mpn' => '', '_identifier_exists' => 'no', 'parent__mpn' => 'P-1'], 'no'],
    ]);

    it('gives no number for an empty value in a JSON feed', function (string $value, ?float $expected): void {
        $mapper = new Maho_FeedManager_Model_Mapper(Mage::getModel('feedmanager/feed')->setPlatform('custom')->setStoreId(1));
        $structure = ['sale_price' => ['type' => 'number', 'source_type' => 'static', 'source_value' => $value]];

        expect($mapper->mapProductToJsonStructure(Mage::getModel('catalog/product')->setStoreId(1), $structure))
            ->toBe(['sale_price' => $expected]);
    })->with(['empty' => ['', null], 'zero' => ['0', 0.0], 'a price' => ['9.50', 9.5]]);

    it('gives the current price only when it is lower than the regular price', function (float $regular, float $final, string $expected): void {
        expect(computedValueRow(['price' => $regular, 'final_price' => $final])['_sale_price'])->toBe($expected);
    })->with([
        'a sale' => [10.0, 9.0, '9.00'],
        'no sale' => [10.0, 10.0, ''],
        'a higher price' => [10.0, 12.0, ''],
        'less than a cent' => [10.004, 10.001, ''],
        'a price of 0' => [10.0, 0.0, ''],
    ]);

    it('gives the sale price in the tax mode of the feed', function (): void {
        $store = Mage::app()->getStore(1);
        $original = $store->getConfig('tax/calculation/price_includes_tax');
        $store->setConfig('tax/calculation/price_includes_tax', 0);
        try {
            $data = ['price' => 20.0, 'final_price' => 10.0, 'tax_class_id' => 2, 'tax_percent' => 22];
            $row = computedValueRow($data, 'incl');
            expect($row['_sale_price'])->toBe('12.20');
        } finally {
            $store->setConfig('tax/calculation/price_includes_tax', $original);
        }
    });

    it('formats the sale price as the feed formats each other price', function (): void {
        $feed = Mage::getModel('feedmanager/feed')->setPlatform('custom')->setStoreId(1)
            ->setPriceDecimalPoint(',')->setPriceCurrency('EUR');
        $mapper = new Maho_FeedManager_Model_Mapper($feed);
        $config = ['source_type' => 'attribute', 'source_value' => '_sale_price'];
        $product = Mage::getModel('catalog/product');

        expect($mapper->resolveFieldValue($config, ['_sale_price' => '9.50'], $product))->toBe('9,50 EUR')
            ->and($mapper->resolveFieldValue($config, ['_sale_price' => ''], $product))->toBe('');
    });

    it('keeps the decimals of a price in a Number field', function (string $value, float $expected): void {
        $feed = Mage::getModel('feedmanager/feed')->setPlatform('custom')->setStoreId(1)
            ->setPriceDecimalPoint(',')->setPriceThousandsSep('.')->setPriceCurrency('EUR');
        $config = ['type' => 'number', 'source_type' => 'attribute', 'source_value' => 'regular_price'];

        expect(new Maho_FeedManager_Model_Mapper($feed)
            ->resolveFieldValue($config, ['regular_price' => $value], Mage::getModel('catalog/product')))->toBe($expected);
    })->with([['9.5000', 9.5], ['1234.5', 1234.5], ['7.4963', 7.5]]);

    it('follows the parent mode in a combined field', function (): void {
        $mapper = new Maho_FeedManager_Model_Mapper(Mage::getModel('feedmanager/feed')->setPlatform('custom')->setStoreId(1));
        $config = ['source_type' => 'combined', 'source_value' => '{{_availability}}', 'use_parent' => 'always'];
        $row = ['_availability' => 'in stock', 'parent__availability' => 'out of stock'];

        expect($mapper->resolveFieldValue($config, $row, Mage::getModel('catalog/product')))->toBe('out of stock');
    });

    it('is in the source list of the builders', function (): void {
        $block = Mage::app()->getLayout()->createBlock('feedmanager/adminhtml_feed_edit_tab_mapping_csv');
        $options = new ReflectionMethod($block, '_getProductAttributeOptionsForEditor')->invoke($block);
        $row = computedValueRow([]);

        foreach (['_availability', '_availability_underscore', '_identifier_exists', '_sale_price'] as $code) {
            expect($options)->toContain('value="' . $code . '"')
                ->and($row)->toHaveKey($code);
        }
    });
});
