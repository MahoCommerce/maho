<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('adds the associated product with the quantity that the storefront posts as a string', function (): void {
    $child = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
        ->setId(21)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)->setStoreId(1);

    $subject = $this->getMockBuilder(Mage_Catalog_Model_Product_Type_Grouped::class)
        ->onlyMethods(['getAssociatedProducts'])
        ->getMock();
    $subject->method('getAssociatedProducts')->willReturn([$child]);

    $product = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
        ->setId(20)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_GROUPED)->setStoreId(1);
    $product->setTypeInstance($subject, true);

    $result = $subject->prepareForCartAdvanced(
        new \Maho\DataObject(['super_group' => ['21' => '1.5']]),
        $product,
        Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
    );

    expect($result)->toBeArray()->toHaveCount(1)
        ->and($result[0]->getCartQty())->toBe(1.5);
});
