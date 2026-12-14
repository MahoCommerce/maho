<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

function productMetaDescription(Mage_Catalog_Model_Product $product): string
{
    Mage::unregister('product');
    Mage::register('product', $product);
    $layout = Mage::app()->getLayout();
    $layout->createBlock('page/html_head', 'head');
    $layout->createBlock('catalog/product_view');
    return (string) $layout->getBlock('head')->getDescription();
}

beforeEach(function (): void {
    $this->canonicalTag = Mage::getStoreConfig(Mage_Catalog_Helper_Product::XML_PATH_USE_PRODUCT_CANONICAL_TAG);
    Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Product::XML_PATH_USE_PRODUCT_CANONICAL_TAG, '0');
});

afterEach(function (): void {
    Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Product::XML_PATH_USE_PRODUCT_CANONICAL_TAG, $this->canonicalTag);
    Mage::unregister('product');
});

describe('product page meta description', function () {
    test('keeps the Meta Description of the product', function () {
        $product = Mage::getModel('catalog/product')
            ->setMetaDescription('Written by the merchant.')
            ->setDescription('<p>Not used.</p>');

        expect(productMetaDescription($product))->toBe('Written by the merchant.');
    });

    test('uses the description as plain text when the Meta Description is empty', function () {
        $product = Mage::getModel('catalog/product')
            ->setDescription('<div style="width: 100%; margin: 0;"><style>.x { color: red; }</style><p><strong>Test product</strong> with a formatted description.</p><p>Second&nbsp;paragraph.</p></div>');

        expect(productMetaDescription($product))->toBe('Test product with a formatted description. Second paragraph.');
    });

    test('cuts a long description at a word to 255 characters', function () {
        $product = Mage::getModel('catalog/product')
            ->setDescription('<p>' . str_repeat('word ', 100) . '</p>');

        $description = productMetaDescription($product);

        expect(mb_strlen($description))->toBeLessThanOrEqual(255)
            ->and($description)->toEndWith('word…');
    });
});
