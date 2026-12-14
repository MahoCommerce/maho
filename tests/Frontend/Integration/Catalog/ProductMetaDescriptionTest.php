<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

beforeEach(function (): void {
    $this->canonicalTag = Mage::getStoreConfig(Mage_Catalog_Helper_Product::XML_PATH_USE_PRODUCT_CANONICAL_TAG);
    Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Product::XML_PATH_USE_PRODUCT_CANONICAL_TAG, '0');
});

afterEach(function (): void {
    Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Product::XML_PATH_USE_PRODUCT_CANONICAL_TAG, $this->canonicalTag);
    Mage::unregister('product');
});

test('the product page uses the description as plain text when the Meta Description is empty', function () {
    Mage::register('product', Mage::getModel('catalog/product')->setDescription(
        '<div style="width: 100%; margin: 0;"><style>.x { color: red; }</style><p><strong>Test product</strong> with a formatted description.</p><p>Second&nbsp;paragraph.</p></div>',
    ));
    $layout = Mage::app()->getLayout();
    $layout->createBlock('page/html_head', 'head');
    $layout->createBlock('catalog/product_view');

    expect($layout->getBlock('head')->getDescription())->toBe('Test product with a formatted description. Second paragraph.');
});
