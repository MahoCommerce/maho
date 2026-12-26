<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function setDeleteService(): Mage_Eav_Service_Attribute_Set
{
    return Mage::getService('eav/attribute_set');
}

it('moves the categories of a deleted set to the default set', function (): void {
    $service = setDeleteService();
    $set = $service->save($service->newSet('catalog_category')->setAttributeSetName('Pest delete ' . uniqid()));
    $category = Mage::getModel('catalog/category')->setStoreId(0)->setData([
        'name' => 'Pest set delete',
        'is_active' => 0,
        'path' => '1',
        'attribute_set_id' => (int) $set->getId(),
    ]);
    $category->save();
    try {
        $service->delete($set);
        expect((int) Mage::getModel('catalog/category')->load($category->getId())->getAttributeSetId())
            ->toBe((int) Mage::getSingleton('eav/config')->getEntityType('catalog_category')->getDefaultAttributeSetId());
    } finally {
        $category->delete();
    }
});

it('gives the customer groups of a deleted set the default set', function (): void {
    $service = setDeleteService();
    $set = $service->save($service->newSet('customer')->setAttributeSetName('Pest delete ' . uniqid()));
    $group = Mage::getModel('customer/group')->load(1);
    $before = $group->getCustomerAttributeSetId();
    $group->setCustomerAttributeSetId((int) $set->getId())->save();
    try {
        $service->delete($set);
        expect(Mage::getModel('customer/group')->load(1)->getCustomerAttributeSetId())->toBeNull();
    } finally {
        Mage::getModel('customer/group')->load(1)->setCustomerAttributeSetId($before)->save();
    }
});
