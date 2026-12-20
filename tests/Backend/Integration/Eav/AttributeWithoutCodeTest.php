<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use MahoCLI\Commands\HealthCheck;

uses(Tests\MahoBackendTestCase::class);

/**
 * eav_attribute.attribute_code accepts NULL, so a script can store an attribute without a code. The store ignores
 * such an attribute, the health check names it, and the admin form lets the admin enter a code for it.
 */

function attributeWithoutCodeCreate(): int
{
    $setup = new Mage_Catalog_Model_Resource_Setup('catalog_setup');
    $setup->addAttribute(Mage_Catalog_Model_Product::ENTITY, 'pest_without_code', [
        'type' => 'varchar',
        'input' => 'text',
        'label' => 'Pest Without Code',
        'group' => 'General',
        'user_defined' => true,
    ]);
    $id = (int) $setup->getAttributeId(Mage_Catalog_Model_Product::ENTITY, 'pest_without_code');

    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->update(
        $resource->getTableName('eav/attribute'),
        ['attribute_code' => null],
        ['attribute_id = ?' => $id],
    );
    Mage::getSingleton('eav/config')->clear();

    return $id;
}

function attributeWithoutCodeCleanup(): void
{
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->delete(
        $resource->getTableName('eav/attribute'),
        ['frontend_label = ?' => 'Pest Without Code'],
    );
    Mage::getSingleton('eav/config')->clear();
}

beforeEach(function (): void {
    $this->wasDeveloperMode = Mage::getIsDeveloperMode();
    attributeWithoutCodeCleanup();
});

afterEach(function (): void {
    Mage::setIsDeveloperMode($this->wasDeveloperMode);
    foreach (['entity_attribute', 'attribute_type_hidden_fields', 'attribute_type_disabled_types'] as $key) {
        Mage::unregister($key);
    }
    attributeWithoutCodeCleanup();
});

it('ignores an attribute without a code when it loads the attributes', function (): void {
    $id = attributeWithoutCodeCreate();
    // In developer mode, the error handler throws on the deprecation of a null array key
    Mage::setIsDeveloperMode(true);

    $config = Mage::getSingleton('eav/config');
    $product = new Maho\DataObject([
        'attribute_set_id' => Mage::getModel('catalog/product')->getDefaultAttributeSetId(),
    ]);
    $setCodes = $config->getEntityAttributeCodes(Mage_Catalog_Model_Product::ENTITY, $product);
    $attributeIds = array_map(
        fn(Mage_Eav_Model_Entity_Attribute_Abstract $attribute): int => (int) $attribute->getId(),
        $config->getAttributes(Mage_Catalog_Model_Product::ENTITY),
    );

    expect($config->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'name')->getId())->not->toBeNull()
        ->and(array_filter($setCodes, fn(mixed $code): bool => !is_string($code) || $code === ''))->toBe([])
        ->and($attributeIds)->not->toContain($id);
});

it('names an attribute without a code in the health check until the admin enters a code', function (): void {
    $id = attributeWithoutCodeCreate();
    $finding = ['id' => $id, 'entity_type' => 'catalog_product', 'label' => 'Pest Without Code'];
    expect(HealthCheck::findAttributesWithoutCode())->toContain($finding);

    $attribute = Mage::getModel('catalog/resource_eav_attribute')->load($id);
    Mage::register('entity_attribute', $attribute);
    $form = Mage::app()->getLayout()->createBlock('adminhtml/catalog_product_attribute_edit_tab_main');
    Mage::setIsDeveloperMode(true);
    $form->toHtml();
    expect($form->getForm()->getElement('attribute_code')->getDisabled())->toBeFalsy();

    $attribute->setAttributeCode('pest_repaired');
    Mage::getService('eav/attribute')->save($attribute);

    expect(HealthCheck::findAttributesWithoutCode())->not->toContain($finding)
        ->and(Mage::getModel('catalog/resource_eav_attribute')->load($id)->getAttributeCode())->toBe('pest_repaired');
});

it('keeps the code field open when a failed save put a code into the form data', function (): void {
    $id = attributeWithoutCodeCreate();
    $attribute = Mage::getModel('catalog/resource_eav_attribute')->load($id);
    $attribute->addData(['attribute_code' => 'color']);
    Mage::register('entity_attribute', $attribute);
    $form = Mage::app()->getLayout()->createBlock('adminhtml/catalog_product_attribute_edit_tab_main');
    $form->toHtml();

    expect($form->getForm()->getElement('attribute_code')->getDisabled())->toBeFalsy();
});

it('refuses a code of another attribute or a reserved code for an attribute without a code', function (string $code): void {
    $id = attributeWithoutCodeCreate();
    $attribute = Mage::getModel('catalog/resource_eav_attribute')->load($id);
    $attribute->setAttributeCode($code);

    expect(fn() => Mage::getService('eav/attribute')->validate($attribute))->toThrow(Mage_Core_Exception::class);
})->with([
    'code of another attribute' => ['color'],
    'reserved code' => ['event'],
]);

it('refuses an array as the code of a saved attribute with a Mage_Eav_Exception', function (): void {
    $attribute = Mage::getModel('catalog/resource_eav_attribute')->load(Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'name')->getId());
    $attribute->setData('attribute_code', ['x']);
    Mage::setIsDeveloperMode(true);

    expect(fn() => $attribute->save())->toThrow(Mage_Eav_Exception::class);
});

it('skips a cached attribute without a code', function (): void {
    $config = Mage::getSingleton('eav/config');
    $productType = $config->getEntityType(Mage_Catalog_Model_Product::ENTITY);
    $storeId = (int) Mage::app()->getStore()->getId();
    $cacheId = Mage_Eav_Model_Config::ENTITIES_CACHE_ID . '_' . $storeId;
    $row = ['attribute_id' => 999999, 'attribute_code' => null, 'entity_type_id' => $productType->getId()];
    Mage::app()->saveCache(serialize([
        '_entityTypes' => [$productType->getData()],
        '_entityTypeAttributes' => [$productType->getId() => [$row]],
        '_attributeSetInfo' => [],
    ]), $cacheId);
    Mage::setIsDeveloperMode(true);

    $load = new ReflectionMethod(new Mage_Eav_Model_Config(), '_loadFromCache');
    $fresh = new Mage_Eav_Model_Config();
    try {
        expect($load->invoke($fresh, $storeId))->toBeTrue();
    } finally {
        Mage::app()->removeCache($cacheId);
    }
});

it('saves an attribute without a code while the code does not change', function (): void {
    $id = attributeWithoutCodeCreate();
    $attribute = Mage::getModel('catalog/resource_eav_attribute')->load($id);
    $attribute->setData('is_required', 1);
    $attribute->save();

    expect((int) Mage::getModel('catalog/resource_eav_attribute')->load($id)->getIsRequired())->toBe(1);
});
