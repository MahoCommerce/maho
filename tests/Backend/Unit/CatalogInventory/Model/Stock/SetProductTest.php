<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogInventory
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Stock Item setProduct()', function () {
    it('copies the name of the product', function () {
        $product = Mage::getModel('catalog/product')->setData(['entity_id' => 1, 'name' => 'Golf Ball', 'type_id' => 'simple']);

        $item = Mage::getModel('cataloginventory/stock_item')->setProduct($product);

        expect($item->getProductName())->toBe('Golf Ball');
    });

    it('accepts a product whose name uses the default value of a store view save', function () {
        // The admin product form sets each attribute with "Use Default Value" to false
        $product = Mage::getModel('catalog/product')->setData(['entity_id' => 1, 'name' => false, 'type_id' => 'simple', 'store_id' => 1]);

        $item = Mage::getModel('cataloginventory/stock_item')->setProduct($product);

        expect($item->getProductName())->toBeNull()
            ->and($item->getProductId())->toBe(1);
    });
});
