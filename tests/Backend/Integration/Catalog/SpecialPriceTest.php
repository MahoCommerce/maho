<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/** @return array<string, string> the from date and to date around today */
function specialPriceDates(): array
{
    $today = Mage::app()->getLocale()->utcToStore()->format(Mage_Core_Model_Locale::DATE_FORMAT);
    $day = static fn(int $offset): string => (new DateTimeImmutable($today))
        ->modify(sprintf('%+d days', $offset))
        ->format(Mage_Core_Model_Locale::DATE_FORMAT);

    return [
        'past' => $day(-3),
        'yesterday' => $day(-1),
        'today' => $today,
        'tomorrow' => $day(1),
        'future' => $day(3),
    ];
}

/**
 * @param array<string, mixed> $data
 */
function specialPriceSimpleProduct(string $name, array $data): Mage_Catalog_Model_Product
{
    return Mage::getModel('catalog/product')
        ->addData($data)
        ->setStoreId(0)
        ->setSku('special-price-' . $name . '-' . uniqid())
        ->setName('Special Price ' . ucfirst($name))
        ->setPrice(10.0)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setAttributeSetId(4)
        ->setWebsiteIds([1])
        ->save();
}

/**
 * @return array{0: Mage_Catalog_Model_Product, 1: Mage_Catalog_Model_Product} the bundle and its selection
 */
function specialPriceBundleProduct(string $name, string|int|float $specialPrice): array
{
    $child = Mage::getModel('catalog/product')
        ->setStoreId(0)
        ->setSku('special-price-child-' . uniqid())
        ->setName('Special Price Child')
        ->setPrice(50.0)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setAttributeSetId(4)
        ->setWebsiteIds([1])
        ->setData('stock_data', ['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1])
        ->save();
    $bundle = Mage::getModel('catalog/product')
        ->addData([
            'price' => 30.0,
            'price_type' => Mage_Bundle_Model_Product_Price::PRICE_TYPE_FIXED,
            'sku_type' => 0,
            'weight_type' => 0,
            'shipment_type' => 0,
            'price_view' => 0,
            'tax_class_id' => 0,
            'can_save_bundle_selections' => true,
            'stock_data' => ['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1],
            'bundle_options_data' => [[
                'title' => 'Option', 'option_id' => '', 'delete' => '', 'type' => 'select', 'required' => 1, 'position' => 0,
            ]],
            'bundle_selections_data' => [[[
                'product_id' => (int) $child->getId(),
                'delete' => '',
                'selection_price_value' => 20.0,
                'selection_price_type' => 0,
                'selection_qty' => 1,
                'selection_can_change_qty' => 0,
                'position' => 0,
                'is_default' => 1,
            ]]],
        ])
        ->setStoreId(0)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_BUNDLE)
        ->setAttributeSetId(4)
        ->setWebsiteIds([1])
        ->setSku('special-price-bundle-' . substr(md5($name), 0, 8) . '-' . uniqid())
        ->setName('Special Price Bundle')
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setData('special_price', $specialPrice)
        ->save();

    return [$bundle, $child];
}

function specialPriceIndexValue(int $productId, string $column): ?float
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_read');
    $value = $adapter->fetchOne(
        $adapter->select()
            ->from($resource->getTableName('catalog/product_index_price'), [$column])
            ->where('entity_id = ?', $productId)
            ->where('website_id = ?', 1)
            ->where('customer_group_id = ?', Mage_Customer_Model_Group::NOT_LOGGED_IN_ID),
    );

    return $value === false || $value === null ? null : (float) $value;
}

function specialPriceDeleteProducts(Mage_Catalog_Model_Product ...$products): void
{
    Mage::register('isSecureArea', true, true);
    try {
        foreach (array_reverse($products) as $product) {
            if (!$product->getId()) {
                continue;
            }
            $loaded = Mage::getModel('catalog/product')->setStoreId(0)->load($product->getId());
            if ($loaded->getId()) {
                $loaded->delete();
            }
        }
    } finally {
        Mage::unregister('isSecureArea');
    }
}

it('keeps the final price and the price index equal for a simple product special price', function (): void {
    $dates = specialPriceDates();
    $cases = [
        'empty' => [['special_price' => ''], 10.0],
        'zero' => [['special_price' => 0], 0.0],
        'zero in its dates' => [['special_price' => 0, 'special_from_date' => $dates['yesterday'], 'special_to_date' => $dates['tomorrow']], 0.0],
        'zero not started' => [['special_price' => 0, 'special_from_date' => $dates['future']], 10.0],
        'zero ended' => [['special_price' => 0, 'special_from_date' => $dates['past'], 'special_to_date' => $dates['yesterday']], 10.0],
        'negative' => [['special_price' => -5], 10.0],
        'positive' => [['special_price' => 5], 5.0],
    ];
    $products = [];
    try {
        foreach ($cases as $name => [$data, $expected]) {
            $product = specialPriceSimpleProduct(md5($name), $data);
            $products[] = $product;
            $productId = (int) $product->getId();
            Mage::getResourceSingleton('catalog/product_indexer_price')->reindexProductIds([$productId]);

            $loaded = Mage::getModel('catalog/product')->setStoreId(1)->load($productId);
            expect([
                'final' => $loaded->getFinalPrice(),
                'index' => specialPriceIndexValue($productId, 'final_price'),
            ])->toBe(['final' => $expected, 'index' => $expected], "special price of {$name}");
        }
    } finally {
        specialPriceDeleteProducts(...$products);
    }
});

it('charges a zero special price in the cart item price and subtotal', function (): void {
    $product = specialPriceSimpleProduct('cart', [
        'special_price' => 0,
        'stock_data' => ['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1],
    ]);
    $quote = Mage::getModel('sales/quote')->setStoreId(1)->setIsActive(true);
    try {
        $loaded = Mage::getModel('catalog/product')->setStoreId(1)->load($product->getId());
        $quote->addProduct($loaded, new \Maho\DataObject(['qty' => 2]));
        $quote->getShippingAddress()->setCountryId('US');
        $quote->getBillingAddress()->setCountryId('US');
        $quote->collectTotals();
        $items = array_values($quote->getAllVisibleItems());

        expect($items)->toHaveCount(1)
            ->and((float) $items[0]->getPrice())->toBe(0.0)
            ->and((float) $items[0]->getRowTotal())->toBe(0.0)
            ->and((float) $quote->getSubtotal())->toBe(0.0)
            ->and((float) $quote->getBaseSubtotal())->toBe(0.0);
    } finally {
        if ($quote->getId()) {
            $quote->delete();
        }
        specialPriceDeleteProducts($product);
    }
});

it('keeps the bundle final price, special price calculation and price index equal', function (): void {
    $cases = [
        'empty' => ['', null, 30.0, 50.0, 50.0],
        'zero' => [0, 0.0, 30.0, 50.0, 50.0],
        'fifty' => [50, 50.0, 15.0, 25.0, 25.0],
        'negative' => [-10, -10.0, 30.0, 50.0, 50.0],
    ];
    $products = [];
    try {
        foreach ($cases as $name => [$stored, $expectedSpecial, $expectedFinal, $expectedCalculated, $expectedMin]) {
            [$bundle, $child] = specialPriceBundleProduct(md5($name), $stored);
            $products[] = $bundle;
            $products[] = $child;
            $productId = (int) $bundle->getId();
            Mage::getResourceSingleton('catalog/product_indexer_price')->reindexProductIds([$productId]);

            $loaded = Mage::getModel('catalog/product')->setStoreId(1)->load($productId);
            $specialPrice = $loaded->getSpecialPrice();
            expect([
                'special' => $specialPrice,
                'final' => $loaded->getFinalPrice(),
                'calculated' => Mage_Bundle_Model_Product_Price::calculateSpecialPrice(
                    50.0,
                    $specialPrice,
                    null,
                    null,
                    1,
                ),
                'index_final' => specialPriceIndexValue($productId, 'final_price'),
                'index_min' => specialPriceIndexValue($productId, 'min_price'),
            ])->toBe([
                'special' => $expectedSpecial,
                'final' => $expectedFinal,
                'calculated' => $expectedCalculated,
                'index_final' => $expectedFinal,
                'index_min' => $expectedMin,
            ], "special price of {$name}");
        }
    } finally {
        specialPriceDeleteProducts(...$products);
    }
});

it('keeps the regular price of an unsaved bundle with an empty string special price', function (): void {
    $bundle = Mage::getModel('catalog/product')
        ->setStoreId(1)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_BUNDLE)
        ->setData('special_price', '');

    expect($bundle->getSpecialPrice())->toBe(0.0)
        ->and(Mage_Bundle_Model_Product_Price::calculateSpecialPrice(
            50.0,
            $bundle->getSpecialPrice(),
            null,
            null,
            1,
        ))->toBe(50.0);
});
