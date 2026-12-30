<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Mage\Customer\Api\CustomerProvider;
use Mage\Customer\Api\GraphQL\CustomerQueryHandler;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Tests\Helpers\AdminApiParity;

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
    Mage::getSingleton('core/resource')->getConnection('core_write')->beginTransaction();
    $this->handler = new CustomerQueryHandler(new CustomerProvider(AdminApiParity::adminSecurity()));
    $this->customerId = $this->handler->handleCreateCustomer([
        'email' => 'admin-address-' . bin2hex(random_bytes(4)) . '@example.com',
        'firstName' => 'Admin',
        'lastName' => 'Address',
        'street' => ['1 Main St'],
        'city' => 'Los Angeles',
        'region' => 'California',
        'regionId' => 12,
        'postcode' => '90001',
        'countryId' => 'US',
        'telephone' => '555',
    ], ['store_id' => 1])['createCustomer']['customer']['id'];
});

afterEach(function (): void {
    Mage::getSingleton('core/resource')->getConnection('core_write')->rollBack();
});

it('changes the region of an address when the client sends only the name of the region', function (): void {
    $result = $this->handler->handleUpdateCustomerAddress([
        'customerId' => $this->customerId,
        'input' => ['region' => 'Texas', 'regionId' => null, 'city' => null],
    ]);

    expect($result['updateCustomerAddress']['customer']['defaultBillingAddress'])
        ->toMatchArray(['region' => 'Texas', 'regionId' => 57, 'city' => 'Los Angeles', 'street' => ['1 Main St']]);
});

it('keeps the email of the customer when the store refuses the address', function (): void {
    $email = Mage::getModel('customer/customer')->load($this->customerId)->getEmail();

    expect(fn(): array => $this->handler->handleUpdateCustomerAddress([
        'customerId' => $this->customerId,
        'input' => ['email' => 'changed-' . $email, 'telephone' => ''],
    ]))->toThrow(Mage_Core_Exception_Input::class);

    expect(Mage::getModel('customer/customer')->load($this->customerId)->getEmail())->toBe($email);
});

it('refuses an address field of the wrong type', function (): void {
    expect(fn(): array => $this->handler->handleUpdateCustomerAddress([
        'customerId' => $this->customerId,
        'input' => ['regionId' => 'abc'],
    ]))->toThrow(NotNormalizableValueException::class, '"regionId"');
});
