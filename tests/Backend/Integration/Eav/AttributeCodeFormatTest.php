<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Helpers\AdminApiParity;

uses(Tests\MahoBackendTestCase::class);

/**
 * SQL uses the code of a static attribute as a column name, so every save of a new or changed code checks that the
 * code is an identifier. A code that is already stored is not checked again (GHSA-9qmw-3wvr-72c4).
 */

function attributeCodeFormatNew(mixed $code): Mage_Catalog_Model_Resource_Eav_Attribute
{
    /** @var Mage_Catalog_Model_Resource_Eav_Attribute $attribute */
    $attribute = Mage::getService('eav/attribute')->newAttribute(Mage_Catalog_Model_Product::ENTITY);
    return $attribute->addData([
        'attribute_code' => $code,
        'frontend_input' => 'text',
        'frontend_label' => 'Pest Code Format',
        'backend_type' => 'varchar',
        'is_user_defined' => 1,
    ]);
}

function attributeCodeFormatCleanup(): void
{
    $collection = Mage::getResourceModel('catalog/product_attribute_collection')
        ->addFieldToFilter('main_table.attribute_code', ['like' => '%pest_fmt%']);
    foreach ($collection as $attribute) {
        Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId())->delete();
    }
    Mage::getSingleton('eav/config')->clear();
}

beforeEach(function (): void {
    attributeCodeFormatCleanup();
});

afterEach(function (): void {
    attributeCodeFormatCleanup();
    Mage::unregister('entity_attribute');
});

it('refuses a code with a line break at the end in the attribute service', function (): void {
    expect(fn() => Mage::getService('eav/attribute')->save(attributeCodeFormatNew("pest_fmt_service\n")))
        ->toThrow(Mage_Core_Exception_Input::class);
});

it('refuses a new code that is not an identifier in a direct save of the model', function (mixed $code): void {
    expect(fn(): Mage_Catalog_Model_Resource_Eav_Attribute => attributeCodeFormatNew($code)->save())->toThrow(Mage_Eav_Exception::class);
})->with([
    'backtick' => ['pest_fmt` = 1 OR 1=1 OR `sku'],
    'comment' => ['pest_fmt/**/OR/**/1'],
    'parenthesis' => ['pest_fmt)'],
    'space' => ['pest_fmt code'],
    'hyphen' => ['pest_fmt-code'],
    'dot' => ['e.pest_fmt'],
    'leading digit' => ['1pest_fmt'],
    'leading underscore' => ['_pest_fmt'],
    'trailing newline' => ["pest_fmt\n"],
    'not a text' => [['pest_fmt']],
    'missing' => [null],
]);

it('saves a new code that is an identifier in a direct save of the model', function (string $code): void {
    $attribute = attributeCodeFormatNew($code);
    $attribute->save();

    expect($attribute->getId())->not->toBeNull();
})->with([
    'lowercase' => ['pest_fmt_lower'],
    'uppercase' => ['pest_fmt_UPPER'],
    'digits' => ['pest_fmt_2'],
]);

it('refuses a change of a stored code to a code that is not an identifier', function (): void {
    $attribute = attributeCodeFormatNew('pest_fmt_stored');
    $attribute->save();

    $loaded = Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId());
    $loaded->setAttributeCode('pest_fmt` = 1');

    expect(fn() => $loaded->save())->toThrow(Mage_Eav_Exception::class);
});

it('refuses a change of a stored code to no code', function (): void {
    $attribute = attributeCodeFormatNew('pest_fmt_removed');
    $attribute->save();

    $loaded = Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId());
    $loaded->setData('attribute_code', null);

    expect(fn() => $loaded->save())->toThrow(Mage_Eav_Exception::class);
});

it('refuses a change of the code of a model that has no original data', function (): void {
    $attribute = attributeCodeFormatNew('pest_fmt_hydrated');
    $attribute->save();
    $resource = Mage::getSingleton('core/resource');
    $row = $resource->getConnection('core_read')->fetchRow(
        $resource->getConnection('core_read')->select()
            ->from($resource->getTableName('eav/attribute'))
            ->where('attribute_id = ?', (int) $attribute->getId()),
    );

    // Mage_Eav_Model_Config builds its models with setData(), so they have no original data
    $hydrated = Mage::getModel('catalog/resource_eav_attribute')->setData($row);
    $hydrated->setAttributeCode('pest_fmt-hydrated');

    expect($hydrated->getOrigData('attribute_code'))->toBeNull()
        ->and(fn() => $hydrated->save())->toThrow(Mage_Eav_Exception::class);
});

it('saves an attribute whose stored code is not an identifier while the code does not change', function (): void {
    $attribute = attributeCodeFormatNew('pest_fmt_legacy');
    $attribute->save();
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->update(
        $resource->getTableName('eav/attribute'),
        ['attribute_code' => 'pest_fmt-legacy'],
        ['attribute_id = ?' => (int) $attribute->getId()],
    );

    $loaded = Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId());
    $loaded->setData('frontend_label', 'Pest Code Format changed');
    $loaded->save();

    expect(Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId())->getFrontendLabel())
        ->toBe('Pest Code Format changed');
});

it('ignores an input renderer class that the admin form posts', function (): void {
    $result = AdminApiParity::admin(Mage_Adminhtml_Catalog_Product_AttributeController::class, 'save', [
        'attribute_code' => 'pest_fmt_renderer',
        'frontend_input' => 'text',
        'frontend_label' => ['Pest Renderer'],
        'frontend_input_renderer' => 'core/text',
    ]);

    $attribute = Mage::getModel('catalog/resource_eav_attribute')->loadByCode(Mage_Catalog_Model_Product::ENTITY, 'pest_fmt_renderer');
    expect($result['errors'])->toBe([])
        ->and($attribute->getId())->not->toBeNull()
        ->and($attribute->getData('frontend_input_renderer'))->toBeNull();
});
