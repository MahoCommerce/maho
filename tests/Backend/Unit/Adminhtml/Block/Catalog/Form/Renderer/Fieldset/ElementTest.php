<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Mage_Catalog_Model_Resource_Eav_Attribute as CatalogAttribute;

uses(Tests\MahoBackendTestCase::class);

/**
 * Build the element graph the block reads through:
 * block->getElement()->getEntityAttribute() and ->getForm()->getDataObject().
 */
function makeFieldsetElementBlock(
    int $isGlobal,
    int $storeId,
    string $frontendInput = 'text',
): Mage_Adminhtml_Block_Catalog_Form_Renderer_Fieldset_Element {
    $attribute = Mage::getModel('catalog/resource_eav_attribute');
    $attribute->setData('is_global', $isGlobal);
    $attribute->setData('frontend_input', $frontendInput);

    $dataObject = Mage::getModel('catalog/product');
    $dataObject->setStoreId($storeId);

    $form = new Maho\Data\Form(['data_object' => $dataObject]);
    $element = new Maho\Data\Form\Element\Text(['entity_attribute' => $attribute]);
    $element->setForm($form);

    /** @var Mage_Adminhtml_Block_Catalog_Form_Renderer_Fieldset_Element $block */
    $block = Mage::app()->getLayout()->createBlock('adminhtml/catalog_form_renderer_fieldset_element');

    // _element is a protected property with no public setter (it is normally
    // assigned inside render()); inject the stub graph directly.
    $property = new ReflectionProperty(Mage_Adminhtml_Block_Widget_Form_Renderer_Fieldset_Element::class, '_element');
    $property->setValue($block, $element);

    return $block;
}

describe('Mage_Adminhtml_Block_Catalog_Form_Renderer_Fieldset_Element::isGlobalAttributeEditedInStoreScope', function () {
    it('is true for a global attribute edited on a store view scope', function () {
        $block = makeFieldsetElementBlock(CatalogAttribute::SCOPE_GLOBAL, 1);

        expect($block->isGlobalAttributeEditedInStoreScope())->toBeTrue();
    });

    it('is false for a global attribute edited on the default scope', function () {
        $block = makeFieldsetElementBlock(CatalogAttribute::SCOPE_GLOBAL, 0);

        expect($block->isGlobalAttributeEditedInStoreScope())->toBeFalse();
    });

    it('is false for a website scoped attribute on a store view scope', function () {
        $block = makeFieldsetElementBlock(CatalogAttribute::SCOPE_WEBSITE, 1);

        expect($block->isGlobalAttributeEditedInStoreScope())->toBeFalse();
    });

    it('is false for a store scoped attribute on a store view scope', function () {
        $block = makeFieldsetElementBlock(CatalogAttribute::SCOPE_STORE, 1);

        expect($block->isGlobalAttributeEditedInStoreScope())->toBeFalse();
    });
});

describe('Mage_Adminhtml_Block_Catalog_Form_Renderer_Fieldset_Element::getScopeLabel', function () {
    it('returns the plain translated label of each scope', function () {
        expect(makeFieldsetElementBlock(CatalogAttribute::SCOPE_GLOBAL, 1)->getScopeLabel())->toBe('Global')
            ->and(makeFieldsetElementBlock(CatalogAttribute::SCOPE_WEBSITE, 1)->getScopeLabel())->toBe('Website')
            ->and(makeFieldsetElementBlock(CatalogAttribute::SCOPE_STORE, 1)->getScopeLabel())->toBe('Store View');
    });

    it('returns no label in single store mode', function () {
        $property = new ReflectionProperty(Mage_Core_Model_App::class, '_isSingleStore');
        $original = $property->getValue(Mage::app());
        $property->setValue(Mage::app(), true);

        try {
            expect(makeFieldsetElementBlock(CatalogAttribute::SCOPE_STORE, 1)->getScopeLabel())->toBe('')
                ->and(makeFieldsetElementBlock(CatalogAttribute::SCOPE_GLOBAL, 1)->getScopeLabel())->toBe('');
        } finally {
            $property->setValue(Mage::app(), $original);
        }
    });

    it('returns no label for the gallery input', function () {
        expect(makeFieldsetElementBlock(CatalogAttribute::SCOPE_STORE, 1, 'gallery')->getScopeLabel())->toBe('')
            ->and(makeFieldsetElementBlock(CatalogAttribute::SCOPE_GLOBAL, 1, 'gallery')->getScopeLabel())->toBe('');
    });
});

describe('Mage_Adminhtml_Block_Catalog_Form_Renderer_Fieldset_Element::getScopeLabel of a price', function () {
    it('returns Global for a price attribute when the catalog price scope is Global', function () {
        Mage::app()->getStore()->setConfig('catalog/price/scope', '0');

        expect(makeFieldsetElementBlock(CatalogAttribute::SCOPE_WEBSITE, 1, 'price')->getScopeLabel())->toBe('Global');
    });

    it('returns the attribute scope for a price attribute when the catalog price scope is Website', function () {
        Mage::app()->getStore()->setConfig('catalog/price/scope', '1');

        expect(makeFieldsetElementBlock(CatalogAttribute::SCOPE_WEBSITE, 1, 'price')->getScopeLabel())->toBe('Website');
    });
});
