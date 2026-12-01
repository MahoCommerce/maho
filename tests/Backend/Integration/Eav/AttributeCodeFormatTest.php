<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoBackendTestCase::class);

/**
 * SQL uses the code of a static attribute as a column name, so every save of a new or changed code checks that the
 * code is an identifier. A code that is already stored is not checked again (GHSA-9qmw-3wvr-72c4).
 */

function attributeCodeFormatNew(mixed $code): Mage_Catalog_Model_Resource_Eav_Attribute
{
    /** @var Mage_Catalog_Model_Resource_Eav_Attribute $attribute */
    $attribute = Mage::getModel('catalog/resource_eav_attribute');
    return $attribute->setEntityTypeId(attributeCodeFormatProductTypeId())->addData([
        'attribute_code' => $code,
        'frontend_input' => 'text',
        'frontend_label' => 'Pest Code Format',
        'backend_type' => 'varchar',
        'is_user_defined' => 1,
    ]);
}

function attributeCodeFormatProductTypeId(): int
{
    return (int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Product::ENTITY)->getId();
}

/**
 * Post $post to the save action of the admin attribute form. Return the error messages of the session.
 *
 * @param array<string, mixed> $post
 * @return list<string>
 */
function attributeCodeFormatAdminSave(array $post, ?int $attributeId = null): array
{
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/index.php/admin/catalog_product_attribute/save', 'POST', $post));
    $request->setActionName('save')->setParams($attributeId === null ? [] : ['attribute_id' => $attributeId]);
    $controller = new Mage_Adminhtml_Catalog_Product_AttributeController($request, new Mage_Core_Controller_Response_Http());
    (fn() => $this->_entityTypeId = attributeCodeFormatProductTypeId())->call($controller);

    $session = Mage::getSingleton('adminhtml/session');
    $session->getMessages(true);
    $controller->saveAction();

    return array_values(array_map(
        static fn(Mage_Core_Model_Message_Abstract $message): string => (string) $message->getText(),
        $session->getMessages(true)->getErrors(),
    ));
}

/**
 * The fields that the admin form must not set, with values that the saved attribute must not get.
 */
const ATTRIBUTE_CODE_FORMAT_PROTECTED_POST = [
    'attribute_model' => 'core/session',
    'backend_model' => 'core/session',
    'backend_table' => 'admin_user',
    'backend_type' => 'static',
    'data_model' => 'core/session',
    'frontend_input_renderer' => 'core/text',
    'frontend_model' => 'core/session',
    'is_user_defined' => 0,
    'source_model' => 'core/session',
];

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

it('refuses a new code that is not an identifier in a direct save of the model', function (mixed $code): void {
    expect(fn() => attributeCodeFormatNew($code)->save())->toThrow(Mage_Eav_Exception::class);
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

it('ignores the storage and the model classes that the admin form posts for a new attribute', function (): void {
    $errors = attributeCodeFormatAdminSave([
        'attribute_code' => 'pest_fmt_renderer',
        'frontend_input' => 'text',
        'frontend_label' => ['Pest Renderer'],
    ] + ATTRIBUTE_CODE_FORMAT_PROTECTED_POST);

    $attribute = Mage::getModel('catalog/resource_eav_attribute')->loadByCode(Mage_Catalog_Model_Product::ENTITY, 'pest_fmt_renderer');
    expect($errors)->toBe([])
        ->and($attribute->getId())->not->toBeNull()
        ->and($attribute->getBackendType())->toBe('varchar')
        ->and($attribute->getIsUserDefined())->toBeTrue()
        ->and($attribute->getData('backend_table'))->toBeNull()
        ->and($attribute->getData('backend_model'))->toBeNull()
        ->and($attribute->getData('source_model'))->toBeNull()
        ->and($attribute->getData('frontend_model'))->toBeNull()
        ->and($attribute->getData('attribute_model'))->toBeNull()
        ->and($attribute->getData('data_model'))->toBeNull()
        ->and($attribute->getData('frontend_input_renderer'))->toBeNull();
});

it('ignores the storage and the model classes that the admin form posts for an existing attribute', function (): void {
    $attribute = attributeCodeFormatNew('pest_fmt_existing');
    $attribute->save();

    $errors = attributeCodeFormatAdminSave(['frontend_label' => ['Pest Existing']] + ATTRIBUTE_CODE_FORMAT_PROTECTED_POST, (int) $attribute->getId());

    $loaded = Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId());
    expect($errors)->toBe([])
        ->and($loaded->getFrontendLabel())->toBe('Pest Existing')
        ->and($loaded->getBackendType())->toBe('varchar')
        ->and($loaded->getIsUserDefined())->toBeTrue()
        ->and($loaded->getData('backend_table'))->toBeNull()
        ->and($loaded->getData('backend_model'))->toBeNull()
        ->and($loaded->getData('source_model'))->toBeNull()
        ->and($loaded->getData('frontend_model'))->toBeNull()
        ->and($loaded->getData('attribute_model'))->toBeNull()
        ->and($loaded->getData('data_model'))->toBeNull()
        ->and($loaded->getData('frontend_input_renderer'))->toBeNull();
});
