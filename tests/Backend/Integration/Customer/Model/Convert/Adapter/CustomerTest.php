<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('saves a customer collection that has no store', function (): void {
    $collection = new Mage_Customer_Model_Entity_Customer_Collection();
    $collection->addAttributeToFilter('entity_id', 0);
    $adapter = Mage::getModel('customer/convert_adapter_customer');
    $adapter->setData($collection);

    expect($adapter->save())->toBe($adapter);
});

it('imports a new customer as confirmed, and keeps the key of a pending customer in a later row', function (): void {
    $pending = Mage::getModel('customer/customer')->setWebsiteId(1)
        ->addData(['email' => 'import-' . uniqid() . '@example.com', 'firstname' => 'Import', 'lastname' => 'Pending']);
    $pending->save();
    $newEmail = 'import-' . uniqid() . '@example.com';
    $website = Mage::app()->getWebsite(1)->getCode();
    $adapter = Mage::getModel('customer/convert_adapter_customer');

    try {
        $adapter->saveRow(['website' => $website, 'email' => $newEmail, 'group' => 'General', 'firstname' => 'Import', 'lastname' => 'New']);
        $adapter->saveRow(['website' => $website, 'email' => $pending->getEmail(), 'group' => 'General', 'firstname' => 'Import', 'lastname' => 'Pending']);
        $new = Mage::getModel('customer/customer')->setWebsiteId(1)->loadByEmail($newEmail);

        expect($new->getId())->not->toBeNull()
            ->and($new->getConfirmation())->toBeNull()
            ->and(Mage::getModel('customer/customer')->load($pending->getId())->getConfirmation())->toBe($pending->getConfirmation());
    } finally {
        foreach (Mage::getResourceModel('customer/customer_collection')->addAttributeToFilter('email', ['like' => 'import-%@example.com']) as $customer) {
            $customer->delete();
        }
    }
});
