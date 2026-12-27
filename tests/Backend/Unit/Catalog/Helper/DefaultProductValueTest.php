<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Catalog Product Helper getDefaultProductValue()', function (): void {
    beforeEach(function (): void {
        $this->helper = Mage::helper('catalog/product');
    });

    it('returns the inventory value of the fieldset as an int', function (): void {
        expect($this->helper->getDefaultProductValue('min_sale_qty', 'simple'))->toBe(1);
    });

    it('returns the default qty for a product type that the fieldset does not list', function (): void {
        expect($this->helper->getDefaultProductValue('min_sale_qty', 'configurable'))
            ->toBe(Mage_Catalog_Helper_Product::DEFAULT_QTY);
    });

    it('returns the default qty for a new product with no type', function (): void {
        expect($this->helper->getDefaultProductValue('min_sale_qty', null))
            ->toBe(Mage_Catalog_Helper_Product::DEFAULT_QTY);
    });
});
