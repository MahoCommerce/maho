<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function scopePillRendererStoreId(): int
{
    return (int) array_key_first(Mage::app()->getStores());
}

function renderScopePillElement(
    Mage_Catalog_Model_Abstract $model,
    string $entityType,
    string $attributeCode,
): string {
    Mage::getDesign()->setArea('adminhtml')->setPackageName('default')->setTheme('default');

    $attribute = Mage::getSingleton('eav/config')->getAttribute($entityType, $attributeCode);
    $form = new Maho\Data\Form(['data_object' => $model]);
    $element = new Maho\Data\Form\Element\Text([
        'entity_attribute' => $attribute,
        'name' => $attributeCode,
        'html_id' => $attributeCode,
        'label' => $attribute->getFrontendLabel(),
        'value' => $model->getData($attributeCode),
    ]);
    $element->setForm($form);

    /** @var Mage_Adminhtml_Block_Catalog_Form_Renderer_Fieldset_Element $renderer */
    $renderer = Mage::app()->getLayout()->createBlock('adminhtml/catalog_form_renderer_fieldset_element');

    return $renderer->render($element);
}

describe('Mage_Adminhtml_Block_Catalog_Form_Renderer_Fieldset_Element template', function () {
    it('renders one scope cell with the use default checkbox and the scope label of a product', function () {
        $storeId = scopePillRendererStoreId();
        $productId = (int) Mage::getResourceModel('catalog/product_collection')->getFirstItem()->getId();
        $product = Mage::getModel('catalog/product')->setStoreId($storeId)->load($productId);

        $html = renderScopePillElement($product, Mage_Catalog_Model_Product::ENTITY, 'name');

        expect($html)
            ->toContain('<td class="scope-cell">')
            ->toContain('<span class="scope-pill">')
            ->toContain('name="use_default[]"')
            ->toContain('id="name_default"')
            ->toContain('value="name"')
            ->toContain('>Use Default</span>')
            ->toContain('<span class="scope-pill-divider"></span>')
            ->toContain('<span class="scope-pill-scope">Store View</span>')
            ->not->toContain('[STORE VIEW]')
            ->not->toContain('class="value use-default"');
    });

    it('renders only the global scope label for a global product attribute', function () {
        $storeId = scopePillRendererStoreId();
        $productId = (int) Mage::getResourceModel('catalog/product_collection')->getFirstItem()->getId();
        $product = Mage::getModel('catalog/product')->setStoreId($storeId)->load($productId);

        $html = renderScopePillElement($product, Mage_Catalog_Model_Product::ENTITY, 'sku');

        expect($html)
            ->toContain('<td class="scope-cell"><span class="scope-pill"><span class="scope-pill-scope">Global</span></span></td>')
            ->not->toContain('name="use_default[]"')
            ->not->toContain('scope-pill-divider')
            ->not->toContain('[GLOBAL]');
    });

    it('renders the scope pill on a category attribute in a store view', function () {
        $storeId = scopePillRendererStoreId();
        $categoryId = (int) Mage::getResourceModel('catalog/category_collection')
            ->addAttributeToFilter('level', ['gteq' => 2])
            ->setPageSize(1)
            ->getFirstItem()
            ->getId();
        $category = Mage::getModel('catalog/category')->setStoreId($storeId)->load($categoryId);

        $html = renderScopePillElement($category, Mage_Catalog_Model_Category::ENTITY, 'name');

        expect($html)
            ->toContain('<td class="scope-cell">')
            ->toContain('name="use_default[]"')
            ->toContain('id="name_default"')
            ->toContain('>Use Default</span>')
            ->toContain('<span class="scope-pill-scope">Store View</span>')
            ->not->toContain('[STORE VIEW]')
            ->not->toContain('class="value use-default"');
    });
});
