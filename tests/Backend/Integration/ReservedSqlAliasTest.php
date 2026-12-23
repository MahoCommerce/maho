<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

// Each query used a reserved SQL word as a table alias, so the database refused it

it('adds the attribute set data to an attribute collection', function (): void {
    $attributes = Mage::getResourceModel('eav/entity_attribute_collection')->addSetInfo(true)->setPageSize(1);

    expect($attributes->getItems())->toHaveCount(1);
});

it('sorts linked products by the attribute set name', function (): void {
    $products = Mage::getResourceModel('catalog/product_link_product_collection')->setPageSize(1);
    $products->setOrder('attribute_set_id');

    expect(fn() => $products->load())->not->toThrow(Exception::class);
});

it('counts the products of each value of an attribute index', function (): void {
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'color');
    $resource = Mage::getResourceModel('catalogindex/attribute');
    $select = Mage::getSingleton('core/resource')->getConnection('core_read')->select()
        ->from(['e' => Mage::getSingleton('core/resource')->getTableName('catalog/product')]);

    expect(fn() => $resource->getCount($attribute, $select))->not->toThrow(Exception::class);
});
