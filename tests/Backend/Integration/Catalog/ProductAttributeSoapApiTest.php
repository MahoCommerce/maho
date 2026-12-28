<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The SOAP and XML-RPC product attribute API takes the attribute fields from the input and from additional_fields.
 * A caller must not set the code, the entity type, the storage or the models there, and the attribute service
 * checks the other fields as it does for the admin form and the REST API (GHSA-9qmw-3wvr-72c4).
 */

const SOAP_ATTRIBUTE_PREFIX = 'pest_soap_';

/**
 * The fields that a caller must not set, with values that the saved attribute must not get.
 */
const SOAP_ATTRIBUTE_PROTECTED_INPUT = [
    'attribute_code' => 'pest_soap_renamed',
    'attribute_id' => 65000,
    'attribute_model' => 'core/session',
    'backend_model' => 'core/session',
    'backend_table' => 'admin_user',
    'backend_type' => 'static',
    'entity_type_id' => 1,
    'frontend_input' => 'gallery',
    'frontend_input_renderer' => 'core/text',
    'frontend_model' => 'core/session',
    'is_user_defined' => 0,
    'source_model' => 'core/session',
];

function soapAttributeApi(): Mage_Catalog_Model_Product_Attribute_Api
{
    /** @var Mage_Catalog_Model_Product_Attribute_Api */
    return Mage::getModel('catalog/product_attribute_api');
}

/**
 * @return array<string, mixed>
 */
function soapAttributeInput(string $code): array
{
    return [
        'attribute_code' => $code,
        'frontend_input' => 'text',
        'scope' => 'global',
        'frontend_label' => [['store_id' => 0, 'label' => 'Pest SOAP']],
        'additional_fields' => ['is_visible_in_advanced_search' => 1],
    ];
}

function soapAttributeLoad(string $code): Mage_Catalog_Model_Resource_Eav_Attribute
{
    /** @var Mage_Catalog_Model_Resource_Eav_Attribute */
    return Mage::getModel('catalog/resource_eav_attribute')->loadByCode(Mage_Catalog_Model_Product::ENTITY, $code);
}

function soapAttributeCleanup(): void
{
    $collection = Mage::getResourceModel('catalog/product_attribute_collection')
        ->addFieldToFilter('main_table.attribute_code', ['like' => SOAP_ATTRIBUTE_PREFIX . '%']);
    foreach ($collection as $attribute) {
        Mage::getModel('catalog/resource_eav_attribute')->load($attribute->getId())->delete();
    }
    Mage::getSingleton('eav/config')->clear();
}

beforeEach(function (): void {
    soapAttributeCleanup();
});

afterEach(function (): void {
    soapAttributeCleanup();
});

it('ignores the protected fields when it creates an attribute', function (bool $inAdditionalFields): void {
    $input = soapAttributeInput('pest_soap_create');
    if ($inAdditionalFields) {
        $input['additional_fields'] += SOAP_ATTRIBUTE_PROTECTED_INPUT;
    } else {
        $input += SOAP_ATTRIBUTE_PROTECTED_INPUT;
    }

    $id = soapAttributeApi()->create($input);

    $attribute = Mage::getModel('catalog/resource_eav_attribute')->load($id);
    expect($attribute->getAttributeCode())->toBe('pest_soap_create')
        ->and((int) $attribute->getEntityTypeId())->toBe((int) Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Product::ENTITY)->getId())
        ->and($attribute->getFrontendInput())->toBe('text')
        ->and($attribute->getBackendType())->toBe('varchar')
        ->and($attribute->getData('backend_model'))->toBeNull()
        ->and($attribute->getData('backend_table'))->toBeNull()
        ->and($attribute->getData('source_model'))->toBeNull()
        ->and($attribute->getData('frontend_model'))->toBeNull()
        ->and($attribute->getData('attribute_model'))->toBeNull()
        ->and($attribute->getData('frontend_input_renderer'))->toBeNull()
        ->and($attribute->getIsUserDefined())->toBeTrue()
        ->and((int) $attribute->getData('is_visible_in_advanced_search'))->toBe(1);
})->with(['in additional_fields' => true, 'at the top level' => false]);

it('ignores the protected fields when it updates an attribute', function (bool $inAdditionalFields): void {
    $id = soapAttributeApi()->create(soapAttributeInput('pest_soap_update'));
    $input = ['scope' => 'global', 'frontend_label' => [['store_id' => 0, 'label' => 'Pest SOAP changed']]];
    if ($inAdditionalFields) {
        $input['additional_fields'] = SOAP_ATTRIBUTE_PROTECTED_INPUT;
    } else {
        $input += SOAP_ATTRIBUTE_PROTECTED_INPUT;
    }

    expect(soapAttributeApi()->update($id, $input))->toBeTrue();

    $attribute = Mage::getModel('catalog/resource_eav_attribute')->load($id);
    expect($attribute->getAttributeCode())->toBe('pest_soap_update')
        ->and($attribute->getFrontendInput())->toBe('text')
        ->and($attribute->getBackendType())->toBe('varchar')
        ->and($attribute->getData('backend_model'))->toBeNull()
        ->and($attribute->getData('source_model'))->toBeNull()
        ->and($attribute->getData('frontend_input_renderer'))->toBeNull()
        ->and($attribute->getIsUserDefined())->toBeTrue()
        ->and($attribute->getFrontendLabel())->toBe('Pest SOAP changed')
        ->and(soapAttributeLoad('pest_soap_renamed')->getId())->toBeNull();
})->with(['in additional_fields' => true, 'at the top level' => false]);

it('refuses an attribute code that is not valid', function (mixed $code): void {
    $input = soapAttributeInput('pest_soap_unused');
    $input['attribute_code'] = $code;

    expect(fn(): int => soapAttributeApi()->create($input))->toThrow(Mage_Api_Exception::class, 'invalid_code')
        ->and(soapAttributeLoad('pest_soap_code')->getId())->toBeNull();
})->with([
    'trailing newline' => ["pest_soap_code\n"],
    'uppercase' => ['Pest_soap_code'],
    'backtick' => ['pest_soap_code`'],
    'not a text' => [['pest_soap_code']],
]);

it('refuses an input validation class that the admin form does not offer', function (string $class): void {
    $input = soapAttributeInput('pest_soap_class');
    $input['additional_fields']['frontend_class'] = $class;

    expect(fn(): int => soapAttributeApi()->create($input))->toThrow(Mage_Api_Exception::class)
        ->and(soapAttributeLoad('pest_soap_class')->getId())->toBeNull();
})->with([
    'attribute break-out' => ['validate-number" onfocus="alert(1)" autofocus="'],
    'tag break-out' => ['"><script>alert(1)</script>'],
]);

it('keeps an input validation class that the admin form offers', function (): void {
    $input = soapAttributeInput('pest_soap_class');
    $input['additional_fields']['frontend_class'] = 'validate-number';

    soapAttributeApi()->create($input);

    expect(soapAttributeLoad('pest_soap_class')->getFrontendClass())->toBe('validate-number');
});

it('refuses a change of the input validation class to a class that the admin form does not offer', function (): void {
    $id = soapAttributeApi()->create(soapAttributeInput('pest_soap_class'));

    expect(fn(): bool => soapAttributeApi()->update($id, ['scope' => 'global', 'additional_fields' => ['frontend_class' => '"><script>alert(1)</script>']]))
        ->toThrow(Mage_Api_Exception::class)
        ->and(Mage::getModel('catalog/resource_eav_attribute')->load($id)->getFrontendClass())->toBeNull();
});
