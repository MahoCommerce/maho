<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

beforeEach(function (): void {
    Mage::app()->getStore()->setConfig(Mage_Catalog_Helper_Product::XML_PATH_USE_PRODUCT_CANONICAL_TAG, '0');
});

test('the product page uses the description as plain text when the Meta Description is empty', function (): void {
    Mage::register('product', Mage::getModel('catalog/product')->setDescription(
        '<div style="width: 100%; margin: 0;"><style>.x { color: red; }</style><p><strong>Test product</strong> with a formatted description.</p><p>Second&nbsp;paragraph.</p></div>',
    ));
    $layout = Mage::app()->getLayout();
    $layout->createBlock('page/html_head', 'head');
    $layout->createBlock('catalog/product_view');

    expect($layout->getBlock('head')->getDescription())->toBe('Test product with a formatted description. Second paragraph.');
});

test('the product page cuts a long description at a word and adds an ellipsis', function (): void {
    Mage::register('product', Mage::getModel('catalog/product')->setDescription('<p>' . str_repeat('abcdefgh ', 40) . '</p>'));
    $layout = Mage::app()->getLayout();
    $layout->createBlock('page/html_head', 'head');
    $layout->createBlock('catalog/product_view');

    expect($layout->getBlock('head')->getDescription())->toBe(trim(str_repeat('abcdefgh ', 28)) . '…');
});
