<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Return the result of _isSelected() for a selection, for an option of a bundle product whose preconfigured
 * bundle_option value is $configValue. Pass false as $configValue for a product with no preconfigured values.
 */
function bundleOptionIsSelected(mixed $configValue, bool $required, int $selectionId, bool $isDefault): bool
{
    $product = Mage::getModel('catalog/product');
    if ($configValue !== false) {
        $product->setPreconfiguredValues(new \Maho\DataObject(['bundle_option' => [7 => $configValue]]));
    }
    $option = Mage::getModel('bundle/option')->setId(7)->setRequired($required);
    $selection = new class extends Mage_Catalog_Model_Product {
        #[\Override]
        public function isSaleable(): bool
        {
            return true;
        }
    };
    $selection->setSelectionId($selectionId)->setIsDefault($isDefault);

    $block = new Mage_Bundle_Block_Catalog_Product_View_Type_Bundle_Option();
    $block->setProduct($product)->setOption($option);

    return (new ReflectionMethod($block, '_isSelected'))->invoke($block, $selection);
}

it('selects the default selection when the product has no preconfigured values', function (): void {
    expect(bundleOptionIsSelected(false, true, 3, true))->toBeTrue()
        ->and(bundleOptionIsSelected(false, true, 3, false))->toBeFalse();
});

it('selects the preconfigured selection ID', function (): void {
    expect(bundleOptionIsSelected('3', true, 3, false))->toBeTrue()
        ->and(bundleOptionIsSelected('3', true, 4, true))->toBeFalse();
});

it('selects each preconfigured selection ID of a list', function (): void {
    expect(bundleOptionIsSelected(['3', '5'], true, 5, false))->toBeTrue()
        ->and(bundleOptionIsSelected(['3', '5'], true, 4, true))->toBeFalse();
});

it('selects nothing in an optional option that the buy request leaves empty', function (): void {
    expect(bundleOptionIsSelected('', false, 3, true))->toBeFalse();
});

it('selects the default selection in a required option that the buy request leaves empty', function (): void {
    expect(bundleOptionIsSelected('', true, 3, true))->toBeTrue()
        ->and(bundleOptionIsSelected([], true, 3, true))->toBeTrue();
});
