<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Catalog_Model_Product_Type_Abstract::checkProductConfiguration()', function (): void {
    it('returns the message of an exception that the add to cart throws', function (): void {
        $subject = $this->getMockBuilder(Mage_Catalog_Model_Product_Type_Simple::class)
            ->onlyMethods(['prepareForCart'])
            ->getMock();
        $subject->method('prepareForCart')->willThrowException(new Mage_Core_Exception('The requested quantity is not available.'));

        $errors = $subject->checkProductConfiguration(Mage::getModel('catalog/product'), new \Maho\DataObject(['qty' => 1]));

        expect($errors)->toBe(['The requested quantity is not available.']);
    });
});
