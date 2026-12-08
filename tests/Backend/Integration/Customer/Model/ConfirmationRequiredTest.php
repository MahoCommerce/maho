<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    // The store no longer reads the setting: No must not skip the confirmation link
    $this->store = Mage::app()->getStore(1);
    $this->previous = (string) $this->store->getConfig(Mage_Customer_Model_Customer::XML_PATH_IS_CONFIRM);
    $this->store->setConfig(Mage_Customer_Model_Customer::XML_PATH_IS_CONFIRM, '0');
    $this->customer = Mage::getModel('customer/customer')->setWebsiteId(1)->setStoreId(1)->addData([
        'email' => 'confirmation-required-' . uniqid() . '@example.com',
        'firstname' => 'Confirmation',
        'lastname' => 'Required',
    ]);
    $this->customer->setPassword('Secret-Pass-123');
});

afterEach(function (): void {
    $this->store->setConfig(Mage_Customer_Model_Customer::XML_PATH_IS_CONFIRM, $this->previous);
    if ($this->customer->getId()) {
        Mage::register('isSecureArea', true, true);
        $this->customer->delete();
        Mage::unregister('isSecureArea');
    }
});

it('gives each new customer a confirmation key, on a store that had the setting at No', function (): void {
    $this->customer->save();

    expect($this->customer->isConfirmationRequired())->toBeTrue()
        ->and(Mage::getModel('customer/customer')->load($this->customer->getId())->getConfirmation())->not->toBeNull();
});

it('gives no confirmation key to a customer that staff confirms at the save', function (): void {
    $this->customer->setForceConfirmed()->save();

    expect(Mage::getModel('customer/customer')->load($this->customer->getId())->getConfirmation())->toBeNull();
});

it('gives no guest order to a customer who has not confirmed the email, on a store that had the setting at No', function (): void {
    $this->customer->save();

    expect(Mage::helper('customer')->isCustomerEligibleForGuestOrderAssociation($this->customer, 1))->toBeFalse();

    $this->customer->setConfirmation(null)->save();
    expect(Mage::helper('customer')->isCustomerEligibleForGuestOrderAssociation($this->customer, 1))->toBeTrue();
});

it('confirms a pending account at a sign-in, and replaces the password that nobody proved the email for', function (): void {
    $this->customer->save();
    $this->customer->confirmBySignIn()->save();
    $saved = Mage::getModel('customer/customer')->load($this->customer->getId());

    expect($saved->getConfirmation())->toBeNull()
        ->and($saved->validatePassword('Secret-Pass-123'))->toBeFalse();
});

it('keeps the password of a confirmed account at a sign-in', function (): void {
    $this->customer->setForceConfirmed()->save();
    $this->customer->confirmBySignIn()->save();

    expect(Mage::getModel('customer/customer')->load($this->customer->getId())->validatePassword('Secret-Pass-123'))->toBeTrue();
});
