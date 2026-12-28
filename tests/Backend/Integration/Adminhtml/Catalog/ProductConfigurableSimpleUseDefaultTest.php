<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The quick simple product form of the configurable product tab makes a new simple product. In a store view, it must
 * not show "Use Default Value" boxes: they post synthetic simple_product_* codes in use_default[], and the save of the
 * configurable product rejects them. It must not disable its fields either.
 */

beforeEach(function (): void {
    $this->configurable = Mage::getModel('catalog/product');
    $this->configurable->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE)
        ->setAttributeSetId(4)
        ->setSku('quick-create-store-view-' . uniqid())
        ->setName('Pest Configurable')
        ->setPrice(10.0)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setWebsiteIds([1])
        ->save();
});

afterEach(function (): void {
    Mage::register('isSecureArea', true, true);
    Mage::getModel('catalog/product')->load($this->configurable->getId())->delete();
    Mage::unregister('isSecureArea');
});

it('shows no use default box and no disabled field in the quick simple product form of a store view', function (): void {
    $storeId = (int) Mage::app()->getDefaultStoreView()->getId();
    $product = Mage::getModel('catalog/product')->setStoreId($storeId)->load($this->configurable->getId());
    expect((int) $product->getId())->toBeGreaterThan(0);

    $design = Mage::getDesign();
    [$area, $package, $theme] = [$design->getArea(), $design->getPackageName(), $design->getTheme('template')];
    $design->setArea('adminhtml')->setPackageName('default')->setTheme('default');
    $layout = Mage::app()->getLayout()->setArea('adminhtml');
    Mage::register('current_product', $product, true);

    try {
        // The parent block, Tab_Attributes, sets the WYSIWYG flag on the head block in _prepareLayout().
        $layout->createBlock('page/html_head', 'head');
        $html = $layout->createBlock('adminhtml/catalog_product_edit_tab_super_config_simple')->toHtml();
    } finally {
        Mage::unregister('current_product');
        $design->setArea($area)->setPackageName($package)->setTheme($theme);
    }

    expect($html)->toContain('name="simple_product[status]"')
        ->and($html)->toContain('name="simple_product[visibility]"')
        ->and($html)->not->toContain('name="use_default[]"');

    // Name and SKU start disabled on purpose, for their "Autogenerate" box.
    preg_match_all('/<(?:input|select|textarea)\b[^>]*\bname="simple_product\[(\w+)\]"[^>]*>/', $html, $fields, PREG_SET_ORDER);
    $disabled = [];
    foreach ($fields as [$tag, $code]) {
        if (!in_array($code, ['name', 'sku'], true) && preg_match('/\bdisabled\b/', $tag)) {
            $disabled[] = $code;
        }
    }
    expect($disabled)->toBe([]);
});
