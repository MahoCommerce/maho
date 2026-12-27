<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('rejects a type model that does not extend the product type abstract', function (): void {
    $types = new ReflectionProperty(Mage_Catalog_Model_Product_Type::class, '_types');
    $original = $types->getValue();
    $types->setValue(null, ['broken' => ['model' => 'catalog/product']]);

    try {
        expect(fn(): Mage_Catalog_Model_Product_Type_Abstract => Mage_Catalog_Model_Product_Type::factory(Mage::getModel('catalog/product')->setTypeId('broken')))
            ->toThrow(UnexpectedValueException::class);
    } finally {
        $types->setValue(null, $original);
    }
});
