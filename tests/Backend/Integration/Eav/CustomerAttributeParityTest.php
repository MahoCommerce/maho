<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use Mage\Eav\Api\Attribute;
use Mage\Eav\Api\AttributeProcessor;
use Mage\Eav\Api\AttributeProvider;
use Tests\Helpers\AdminApiParity;

uses(Tests\MahoBackendTestCase::class);

/**
 * System > Attributes and the attribute API save the settings of a customer attribute through the same model and
 * service (#1773). Each test gives the same input to both.
 */

function customerParityAdmin(array $fields): array
{
    Mage::unregister('entity_attribute');
    return AdminApiParity::admin(Mage_Adminhtml_Eav_AttributeController::class, 'save', $fields + ['entity_type' => 'customer']);
}

function customerParityApi(array $body, ?int $id = null): array
{
    $request = AdminApiParity::jsonRequest($id ? 'PATCH' : 'POST', '/api/rest/v2/attributes' . ($id ? "/{$id}" : ''), $body);
    $security = AdminApiParity::adminSecurity();
    return AdminApiParity::api($request, fn(): ?Attribute => new AttributeProcessor($security, new AttributeProvider($security))
        ->process(null, $id ? new Patch() : new Post(), array_filter(['id' => $id]), ['request' => $request]));
}

/**
 * @return array<string, mixed> the stored settings of the customer attribute $code
 */
function customerParityStored(string $code): array
{
    /** @var Mage_Customer_Model_Attribute $attribute */
    $attribute = Mage::getService('eav/attribute')->getByCode($code, 'customer');
    return [
        'is_visible' => (int) $attribute->getData('is_visible'),
        'is_required' => (int) $attribute->getData('is_required'),
        'input_filter' => $attribute->getData('input_filter'),
        'rules' => $attribute->getValidateRules(),
        'forms' => $attribute->getUsedInForms(),
        'modes' => $attribute->getWebsiteModes(),
        'sort_order' => (int) $attribute->getData('sort_order'),
    ];
}

function customerParityCleanup(): void
{
    $type = Mage::getSingleton('eav/config')->getEntityType('customer');
    foreach (Mage::helper('eav')->getManagedAttributeCollection($type)->addFieldToFilter('main_table.attribute_code', ['like' => 'pest_cpar_%']) as $attribute) {
        Mage::getService('eav/attribute')->getById((int) $attribute->getId(), 'customer')->delete();
    }
    Mage::getSingleton('eav/config')->clear();
}

beforeEach(function (): void {
    customerParityCleanup();
    $this->suffix = substr(uniqid(), -5);
    $this->websiteId = Mage::app()->getDefaultStoreView()->getWebsiteId();
});

afterEach(function (): void {
    customerParityCleanup();
    Mage::unregister('entity_attribute');
});

it('saves the same settings from the admin page and from the API', function (): void {
    $admin = customerParityAdmin([
        'attribute_code' => "pest_cpar_a{$this->suffix}",
        'frontend_input' => 'text',
        'frontend_label' => ['Pest'],
        'used_in_forms' => ['customer_account_create', 'customer_account_edit'],
        'default_mode' => 'hidden',
        'website_values' => [$this->websiteId => 'required'],
        'input_filter' => 'striptags',
        'min_text_length' => '2',
        'max_text_length' => '9',
        'input_validation' => 'alpha',
        'sort_order' => '40',
    ]);
    $api = customerParityApi([
        'entityType' => 'customer',
        'attributeCode' => "pest_cpar_b{$this->suffix}",
        'frontendLabel' => 'Pest',
        'usedInForms' => ['customer_account_create', 'customer_account_edit'],
        'isVisible' => false,
        'websiteModes' => [$this->websiteId => 'required'],
        'inputFilter' => 'striptags',
        'validateRules' => ['min_text_length' => 2, 'max_text_length' => 9, 'input_validation' => 'alpha'],
        'sortOrder' => 40,
    ]);

    expect($admin['errors'])->toBe([])
        ->and($api['errors'])->toBe([])
        ->and(customerParityStored("pest_cpar_b{$this->suffix}"))->toBe(customerParityStored("pest_cpar_a{$this->suffix}"))
        ->and(customerParityStored("pest_cpar_b{$this->suffix}")['modes'])->toBe([$this->websiteId => 'required']);
});

it('gives a date attribute its filter and its rule from the admin page and from the API', function (): void {
    customerParityAdmin(['attribute_code' => "pest_cpar_a{$this->suffix}", 'frontend_input' => 'date', 'frontend_label' => ['Pest']]);
    customerParityApi(['entityType' => 'customer', 'attributeCode' => "pest_cpar_b{$this->suffix}", 'frontendInput' => 'date', 'frontendLabel' => 'Pest']);

    foreach (['a', 'b'] as $transport) {
        expect(customerParityStored("pest_cpar_{$transport}{$this->suffix}"))
            ->toMatchArray(['input_filter' => 'date', 'rules' => ['input_validation' => 'date']]);
    }
});

it('refuses the same text lengths with the same message', function (): void {
    $admin = customerParityAdmin([
        'attribute_code' => "pest_cpar_a{$this->suffix}",
        'frontend_input' => 'text',
        'frontend_label' => ['Pest'],
        'min_text_length' => '9',
        'max_text_length' => '2',
    ]);
    $api = customerParityApi([
        'entityType' => 'customer',
        'attributeCode' => "pest_cpar_b{$this->suffix}",
        'frontendLabel' => 'Pest',
        'validateRules' => ['min_text_length' => 9, 'max_text_length' => 2],
    ]);

    expect($admin['errors'])->toBe(['The minimum text length cannot be more than the maximum text length.'])
        ->and($api['status'])->toBe(422)
        ->and($api['fields'])->toBe(['validateRules'])
        ->and($api['errors'])->toBe($admin['errors']);
});

it('keeps a form and a rule of a module when the API changes another setting', function (): void {
    $code = "pest_cpar_m{$this->suffix}";
    $service = Mage::getService('eav/attribute');
    $attribute = $service->newAttribute('customer')->addData(['attribute_code' => $code, 'frontend_input' => 'text', 'frontend_label' => 'Pest']);
    $service->save($attribute);
    // A module saves through the model, so the rules of the admin form do not apply
    $attribute->setData('used_in_forms', ['adminhtml_customer', 'module_form'])->setValidateRules(['module_rule' => 'x'])->save();

    $api = customerParityApi(['note' => 'Pest'], (int) $attribute->getId());
    $forms = customerParityApi(['usedInForms' => ['adminhtml_customer', 'module_form', 'unknown_form']], (int) $attribute->getId());

    expect($api['status'])->toBe(200)
        ->and(customerParityStored($code)['rules'])->toBe(['module_rule' => 'x'])
        ->and(customerParityStored($code)['forms'])->toEqualCanonicalizing(['adminhtml_customer', 'module_form'])
        ->and($forms['fields'])->toBe(['usedInForms']);
});
