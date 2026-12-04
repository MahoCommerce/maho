<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The custom options of the product edit page go into a JavaScript template that puts each value into an HTML
 * attribute as it is, so the block escapes the type and the price type of an option.
 */
it('escapes the type and the price type of an option', function (): void {
    $value = '"><img src=x onerror=alert(1)>';
    $product = Mage::getModel('catalog/product')->setStoreId(0);
    $product->addOption(Mage::getModel('catalog/product_option')->setData([
        'option_id' => 4, 'type' => $value, 'price_type' => $value, 'title' => 'Engraving',
    ]));
    Mage::register('product', $product);

    $row = Mage::app()->getLayout()->createBlock('adminhtml/catalog_product_edit_tab_options_option')->getOptionValues()[0];

    expect($row->getType())->toBe('&quot;&gt;&lt;img src=x onerror=alert(1)&gt;')
        ->and($row->getPriceType())->toBe('&quot;&gt;&lt;img src=x onerror=alert(1)&gt;');
});
