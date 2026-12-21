<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The quick simple product form of the configurable product tab uses synthetic attributes
 * (simple_product_*). They are not product attributes, so the form of a store view must not
 * post them in use_default[]: saving the configurable product would reject them.
 */

it('posts no synthetic simple product attribute in use_default from the configurable tab of a store view', function () {
    $design = Mage::getDesign();
    [$area, $package, $theme] = [$design->getArea(), $design->getPackageName(), $design->getTheme('template')];
    $design->setArea('adminhtml')->setPackageName('default')->setTheme('default');
    $layout = Mage::app()->getLayout()->setArea('adminhtml');

    $storeId = (int) Mage::app()->getDefaultStoreView()->getId();
    $productId = (int) Mage::getResourceModel('catalog/product_collection')
        ->addAttributeToFilter('type_id', Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE)
        ->getFirstItem()->getId();
    $product = Mage::getModel('catalog/product')->setStoreId($storeId)->load($productId);
    Mage::register('current_product', $product, true);

    try {
        $layout->createBlock('page/html_head', 'head');
        $html = $layout->createBlock('adminhtml/catalog_product_edit_tab_super_config_simple')->toHtml();
    } finally {
        Mage::unregister('current_product');
        $design->setArea($area)->setPackageName($package)->setTheme($theme);
    }

    preg_match_all('/<input\b[^>]*\bname="use_default\[\]"[^>]*>/', $html, $inputs);
    $codes = array_map(
        fn(string $input): string => preg_match('/\bvalue="([^"]*)"/', $input, $value) ? $value[1] : '',
        $inputs[0],
    );

    expect($html)->toContain('name="simple_product[name]"')
        ->and($codes)->toBe([])
        ->and(Mage::helper('catalog')->getStoreScopeAttributes(Mage_Catalog_Model_Product::ENTITY, $codes, $storeId))
        ->toBe([]);
});
