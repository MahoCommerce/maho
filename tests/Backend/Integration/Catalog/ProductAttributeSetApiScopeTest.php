<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The legacy SOAP API of product attribute sets changes only product sets, their groups and product attributes.
 */

function attributeSetApiScopeApi(): Mage_Catalog_Model_Product_Attribute_Set_Api
{
    return Mage::getModel('catalog/product_attribute_set_api');
}

function attributeSetApiScopeDefaultSetId(string $entityTypeCode): int
{
    return (int) Mage::getSingleton('eav/config')->getEntityType($entityTypeCode)->getDefaultAttributeSetId();
}

function attributeSetApiScopeFirstGroupId(int $setId): int
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_read');
    return (int) $adapter->fetchOne(
        $adapter->select()
            ->from($resource->getTableName('eav/attribute_group'), ['attribute_group_id'])
            ->where('attribute_set_id = ?', $setId)
            ->order('attribute_group_id ASC')
            ->limit(1),
    );
}

function attributeSetApiScopeGroupName(int $groupId): string
{
    return (string) Mage::getModel('eav/entity_attribute_group')->load($groupId)->getAttributeGroupName();
}

it('refuses the sets, the groups and the attributes of another entity type', function (string $call, string $fault): void {
    $api = attributeSetApiScopeApi();
    $customerSetId = attributeSetApiScopeDefaultSetId('customer');
    $productSetId = attributeSetApiScopeDefaultSetId('catalog_product');
    $customerGroupId = attributeSetApiScopeFirstGroupId($customerSetId);
    $customerAttributeId = (int) Mage::getSingleton('eav/config')->getAttribute('customer', 'firstname')->getId();
    $productAttributeId = (int) Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'name')->getId();

    $run = match ($call) {
        'create' => fn(): int => $api->create('Scope test ' . uniqid(), $customerSetId),
        'remove' => fn(): bool => $api->remove($customerSetId, true),
        'attributeAdd customer attribute' => fn(): bool => $api->attributeAdd($customerAttributeId, $productSetId),
        'attributeAdd customer set' => fn(): bool => $api->attributeAdd($productAttributeId, $customerSetId),
        'attributeRemove' => fn(): bool => $api->attributeRemove($customerAttributeId, $customerSetId),
        'groupAdd' => fn(): int => $api->groupAdd($customerSetId, 'Scope test'),
        'groupRename' => fn(): bool => $api->groupRename($customerGroupId, 'Scope test'),
        'groupRemove' => fn(): bool => $api->groupRemove($customerGroupId),
    };

    expect($run)->toThrow(Mage_Api_Exception::class, $fault);
})->with([
    'create from a customer skeleton' => ['create', 'invalid_skeleton_set_id'],
    'remove a customer set' => ['remove', 'invalid_attribute_set_id'],
    'add a customer attribute to a product set' => ['attributeAdd customer attribute', 'invalid_attribute_id'],
    'add a product attribute to a customer set' => ['attributeAdd customer set', 'invalid_attribute_set_id'],
    'remove a customer attribute from a customer set' => ['attributeRemove', 'invalid_attribute_id'],
    'add a group to a customer set' => ['groupAdd', 'invalid_attribute_set_id'],
    'rename a group of a customer set' => ['groupRename', 'invalid_attribute_group_id'],
    'remove a group of a customer set' => ['groupRemove', 'invalid_attribute_group_id'],
]);

it('keeps the name of a customer group that a rename refuses', function (): void {
    $groupId = attributeSetApiScopeFirstGroupId(attributeSetApiScopeDefaultSetId('customer'));
    $name = attributeSetApiScopeGroupName($groupId);

    try {
        attributeSetApiScopeApi()->groupRename($groupId, 'Scope test');
    } catch (Mage_Api_Exception) {
    }

    try {
        expect(attributeSetApiScopeGroupName($groupId))->toBe($name);
    } finally {
        Mage::getModel('eav/entity_attribute_group')->load($groupId)->setAttributeGroupName($name)->save();
    }
});

it('adds an attribute only to a group of the set that the request names', function (): void {
    $api = attributeSetApiScopeApi();
    $productSetId = attributeSetApiScopeDefaultSetId('catalog_product');
    $otherSetId = $api->create('Scope test ' . uniqid(), $productSetId);
    $attributeId = (int) Mage::getSingleton('eav/config')->getAttribute('catalog_product', 'name')->getId();

    try {
        expect(fn() => $api->attributeAdd($attributeId, $productSetId, attributeSetApiScopeFirstGroupId($otherSetId)))
            ->toThrow(Mage_Api_Exception::class, 'invalid_attribute_group_id');
    } finally {
        $api->remove($otherSetId, true);
    }
});

it('stores a group name without tags and quotes, and refuses a name that is then empty', function (): void {
    $api = attributeSetApiScopeApi();
    $setId = $api->create('Scope test ' . uniqid(), attributeSetApiScopeDefaultSetId('catalog_product'));

    try {
        $groupId = $api->groupAdd($setId, 'Name "with" \'quotes\' `and` <b>tags</b>');
        expect(attributeSetApiScopeGroupName($groupId))->toBe('Name with quotes and tags');

        $api->groupRename($groupId, 'Other "name"');
        expect(attributeSetApiScopeGroupName($groupId))->toBe('Other name')
            ->and(fn() => $api->groupRename($groupId, '""'))->toThrow(Mage_Api_Exception::class, 'invalid_data')
            ->and(fn() => $api->groupAdd($setId, ['array']))->toThrow(Mage_Api_Exception::class, 'invalid_data');
    } finally {
        $api->remove($setId, true);
    }
});
