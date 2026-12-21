<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Mage_Catalog_Model_Resource_Eav_Attribute as CatalogAttribute;

uses(Tests\MahoBackendTestCase::class);

function galleryScopeLabel(int $scope, bool $singleStore): string
{
    $property = new ReflectionProperty(Mage_Core_Model_App::class, '_isSingleStore');
    $original = $property->getValue(Mage::app());
    $property->setValue(Mage::app(), $singleStore);

    try {
        $attribute = Mage::getModel('catalog/resource_eav_attribute');
        $attribute->setData('is_global', $scope);

        return new Mage_Adminhtml_Block_Catalog_Product_Helper_Form_Gallery()->getScopeLabel($attribute);
    } finally {
        $property->setValue(Mage::app(), $original);
    }
}

describe('Mage_Adminhtml_Block_Catalog_Product_Helper_Form_Gallery::getScopeLabel', function () {
    it('returns the plain label of each scope, with no markup and no brackets', function () {
        expect(galleryScopeLabel(CatalogAttribute::SCOPE_GLOBAL, false))->toBe('Global')
            ->and(galleryScopeLabel(CatalogAttribute::SCOPE_WEBSITE, false))->toBe('Website')
            ->and(galleryScopeLabel(CatalogAttribute::SCOPE_STORE, false))->toBe('Store View');
    });

    it('returns no label in single store mode', function () {
        expect(galleryScopeLabel(CatalogAttribute::SCOPE_STORE, true))->toBe('');
    });
});
