<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The storefront posts the quantity of each associated product in super_group, so each quantity is a string.
 */
beforeEach(function (): void {
    $this->grouped = function (): array {
        $child = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
            ->setId(21)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)->setStoreId(1);

        $subject = $this->getMockBuilder(Mage_Catalog_Model_Product_Type_Grouped::class)
            ->onlyMethods(['getAssociatedProducts'])
            ->getMock();
        $subject->method('getAssociatedProducts')->willReturn([$child]);

        $product = Mage::getModel('catalog/product')->setIdFieldName('entity_id')
            ->setId(20)->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_GROUPED)->setStoreId(1);
        $product->setTypeInstance($subject, true);

        return [$subject, $product];
    };
});

describe('Mage_Catalog_Model_Product_Type_Grouped::prepareForCartAdvanced()', function () {
    it('adds the associated product with the posted quantity', function (string $qty, float $expected): void {
        [$subject, $product] = ($this->grouped)();
        $result = $subject->prepareForCartAdvanced(
            new \Maho\DataObject(['super_group' => ['21' => $qty]]),
            $product,
            Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL,
        );

        expect($result)->toBeArray()->toHaveCount(1)
            ->and($result[0]->getId())->toBe(21)
            ->and($result[0]->getCartQty())->toBe($expected);
    })->with([
        'whole number' => ['2', 2.0],
        'decimal' => ['1.5', 1.5],
    ]);

    it('keeps the posted quantity in the option of the grouped product in lite mode', function (): void {
        [$subject, $product] = ($this->grouped)();
        $result = $subject->prepareForCartAdvanced(
            new \Maho\DataObject(['super_group' => ['21' => '2']]),
            $product,
            Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_LITE,
        );

        expect($result)->toBeArray()->toHaveCount(1)
            ->and($product->getCustomOption('associated_product_21')?->getValue())->toBe('2');
    });
});
