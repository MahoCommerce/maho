<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A configurable product whose own Stock Availability is In Stock, and that the stock index
 * marks as out of stock because all its children are sold out.
 */
function soldOutConfigurable(): Mage_Catalog_Model_Product
{
    $product = Mage::getResourceModel('catalog/product_collection')
        ->setStoreId(1)
        ->addAttributeToSelect('*')
        ->addAttributeToFilter('type_id', 'configurable')
        ->setPageSize(1)
        ->getFirstItem();
    expect((int) $product->getId())->toBeGreaterThan(0);

    return $product
        ->setStockItem(Mage::getModel('cataloginventory/stock_item')->setIsInStock(true)->setQty(0))
        ->setIsSalable(false);
}

describe('Feed stock status of a composite product with all children sold out', function (): void {
    it('writes out of stock in the feed row', function (): void {
        $feed = Mage::getModel('feedmanager/feed')->setPlatform('google')->setStoreId(1);
        $row = (new Maho_FeedManager_Model_Mapper($feed))->extractProductData(soldOutConfigurable());

        expect($row['is_in_stock'])->toBe(0)
            ->and($row['stock_status'])->toBe(0);
    });

    it('fails a Stock Availability condition that asks for in stock', function (): void {
        $condition = Mage::getModel('feedmanager/rule_condition_product')
            ->setAttribute('is_in_stock')
            ->setOperator('==')
            ->setValue('1');

        expect($condition->validate(soldOutConfigurable()))->toBeFalse();
    });

    it('outputs 0 for the Is In Stock attribute of a dynamic rule', function (): void {
        $method = new ReflectionMethod(Maho_FeedManager_Model_DynamicRule::class, '_getProductAttributeValue');

        expect($method->invoke(Mage::getModel('feedmanager/dynamicRule'), soldOutConfigurable(), 'is_in_stock'))
            ->toBe('0');
    });
});

describe('The stock field of a platform preset', function (): void {
    // The XML and JSON builders write this value without the transform of the platform
    it('gives the value that the platform accepts', function (string $platform, string $field, string $inStock, string $outOfStock): void {
        $config = Maho_FeedManager_Model_Platform::getAdapter($platform)->getDefaultMappings()[$field];
        $mapper = new Maho_FeedManager_Model_Mapper(Mage::getModel('feedmanager/feed')->setPlatform($platform)->setStoreId(1));
        $product = Mage::getModel('catalog/product');

        expect($mapper->resolveFieldValue($config, ['is_in_stock' => 1], $product))->toBe($inStock)
            ->and($mapper->resolveFieldValue($config, ['is_in_stock' => 0], $product))->toBe($outOfStock);
    })->with([
        'google' => ['google', 'availability', 'in_stock', 'out_of_stock'],
        'google_local_inventory' => ['google_local_inventory', 'availability', 'in_stock', 'out_of_stock'],
        'openai' => ['openai', 'availability', 'in_stock', 'out_of_stock'],
        'facebook' => ['facebook', 'availability', 'in stock', 'out of stock'],
        'bing' => ['bing', 'availability', 'in stock', 'out of stock'],
        'pinterest' => ['pinterest', 'availability', 'in stock', 'out of stock'],
        'trovaprezzi' => ['trovaprezzi', 'Stock', 'Y', 'N'],
    ]);

    it('has the same value after the transform of the platform', function (string $platform, string $field): void {
        $adapter = Maho_FeedManager_Model_Platform::getAdapter($platform);
        $config = $adapter->getDefaultMappings()[$field];
        $mapper = new Maho_FeedManager_Model_Mapper(Mage::getModel('feedmanager/feed')->setPlatform($platform)->setStoreId(1));

        foreach ([1, 0] as $isInStock) {
            $value = $mapper->resolveFieldValue($config, ['is_in_stock' => $isInStock], Mage::getModel('catalog/product'));
            expect($adapter->transformProductData([$field => $value])[$field])->toBe($value);
        }
    })->with([
        ['google', 'availability'], ['google_local_inventory', 'availability'], ['openai', 'availability'],
        ['facebook', 'availability'], ['bing', 'availability'], ['pinterest', 'availability'], ['trovaprezzi', 'Stock'],
    ]);
});
