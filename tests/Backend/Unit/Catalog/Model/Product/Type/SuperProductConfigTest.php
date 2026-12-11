<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A request names the grouped product that adds an associated product. The cart item stores the type of the grouped
 * product, never the type that the request posts, and drops a reference to a product that is not its grouped product.
 */
afterEach(function (): void {
    Mage::unregister('used_super_product_90');
});

function superProductConfigAdd(Mage_Catalog_Model_Product_Type_Abstract $superType, array $config): Mage_Catalog_Model_Product
{
    $superProduct = Mage::getModel('catalog/product')->setIdFieldName('entity_id')->setId(90)->setStoreId(1);
    $superProduct->setTypeInstance($superType, true);
    Mage::unregister('used_super_product_90');
    Mage::register('used_super_product_90', $superProduct);

    $child = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
        ->setId(91)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)->setStoreId(1);
    $result = $child->getTypeInstance(true)->prepareForCartAdvanced(
        new \Maho\DataObject(['qty' => 1, 'super_product_config' => $config]),
        $child,
        Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
    );
    expect($result)->toBeArray()->toHaveCount(1);

    return $result[0];
}

it('stores the grouped type code, not the posted product type', function (): void {
    $grouped = test()->createPartialMock(Mage_Catalog_Model_Product_Type_Grouped::class, ['getAssociatedProductIds']);
    $grouped->method('getAssociatedProductIds')->willReturn([91]);

    $item = superProductConfigAdd($grouped, ['product_type' => 'grouped"><img src=x onerror=alert(1)>', 'product_id' => '90']);

    $buyRequest = Mage::helper('core')->jsonDecode($item->getCustomOption('info_buyRequest')->getValue());
    expect($item->getCustomOption('product_type')->getValue())->toBe('grouped')
        ->and($buyRequest['super_product_config'])->toBe(['product_type' => 'grouped', 'product_id' => 90]);
});

it('ignores a super product that does not contain the product', function (): void {
    $grouped = test()->createPartialMock(Mage_Catalog_Model_Product_Type_Grouped::class, ['getAssociatedProductIds']);
    $grouped->method('getAssociatedProductIds')->willReturn([92]);

    $item = superProductConfigAdd($grouped, ['product_type' => 'grouped', 'product_id' => '90']);

    $buyRequest = Mage::helper('core')->jsonDecode($item->getCustomOption('info_buyRequest')->getValue());
    expect($item->getCustomOption('product_type'))->toBeNull()
        ->and($buyRequest)->not->toHaveKey('super_product_config');
});

it('ignores a super product that is not a grouped product', function (): void {
    $item = superProductConfigAdd(Mage::getSingleton('catalog/product_type_simple'), ['product_type' => 'evil', 'product_id' => '90']);

    $buyRequest = Mage::helper('core')->jsonDecode($item->getCustomOption('info_buyRequest')->getValue());
    expect($item->getCustomOption('product_type'))->toBeNull()
        ->and($buyRequest)->not->toHaveKey('super_product_config');
});
