<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

uses(Tests\MahoFrontendTestCase::class);

/**
 * The account edit form keeps the old email until the customer opens the link that the store sends to the new
 * email, and a store without passwords refuses a new password.
 */

function accountEmailChangePost(array $post): void
{
    $request = new Mage_Core_Controller_Request_Http(
        SymfonyRequest::create('/customer/account/editPost', 'POST', $post),
    );
    $request->setRouteName('customer')
        ->setControllerName('account')
        ->setActionName('editPost')
        ->setDispatched(true);
    Mage::app()->setRequest($request);
    (new Mage_Customer_AccountController($request, new Mage_Core_Controller_Response_Http()))->editPostAction();
}

beforeEach(function () {
    Mage::unregister(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    Mage::register(Mage_Core_Model_Session_Abstract::REGISTRY_KEY, $session);

    $store = Mage::app()->getStore();
    $this->previous = [];
    foreach (['customer/login/magic_link_enabled', 'customer/login/magic_link_registration_mode', Mage_Customer_Model_Customer::XML_PATH_IS_CONFIRM] as $path) {
        $this->previous[$path] = (string) $store->getConfig($path);
    }
    $store->setConfig('system/smtp/enabled', '');
    $store->setConfig('system/rate_limit/confirmation_link', '0');
    Mage::app()->cleanCache([\Maho\Security\RateLimiter::CACHE_TAG]);

    $this->customer = Mage::getModel('customer/customer')
        ->setForceConfirmed()
        ->setWebsiteId((int) $store->getWebsiteId())
        ->setStoreId((int) $store->getId())
        ->setEmail('account-email-change-' . bin2hex(random_bytes(4)) . '@example.com')
        ->setFirstname('Email')
        ->setLastname('Change')
        ->setPassword('Password123!');
    $this->customer->save();
    // A request loads the customer of the session: the password check reads the hash from the loaded data
    Mage::getSingleton('customer/session')->setCustomerAsLoggedIn(Mage::getModel('customer/customer')->load($this->customer->getId()));
});

afterEach(function () {
    foreach ($this->previous as $path => $value) {
        Mage::app()->getStore()->setConfig($path, $value);
    }
    Mage::getSingleton('customer/session')->logout();
    Mage::register('isSecureArea', true, true);
    Mage::getModel('customer/customer')->load($this->customer->getId())->delete();
    Mage::unregister('isSecureArea');
});

it('keeps the old email until the customer opens the link that the store sends to the new email', function () {
    // The store no longer reads the setting: No must not change the email at once
    Mage::app()->getStore()->setConfig(Mage_Customer_Model_Customer::XML_PATH_IS_CONFIRM, '0');
    $oldEmail = (string) $this->customer->getEmail();
    $newEmail = 'account-email-change-' . bin2hex(random_bytes(4)) . '@example.com';

    accountEmailChangePost([
        'firstname' => 'Renamed',
        'lastname' => 'Change',
        'email' => $newEmail,
        'current_password' => 'Password123!',
    ]);

    $saved = Mage::getModel('customer/customer')->load($this->customer->getId());
    expect($saved->getEmail())->toBe($oldEmail)
        ->and($saved->getFirstname())->toBe('Renamed')
        ->and(Mage::getService('customer/customer')->getPendingEmail($saved))->toBe($newEmail);
});

it('refuses a new password on a store without passwords', function () {
    $store = Mage::app()->getStore();
    $store->setConfig('customer/login/magic_link_enabled', '1');
    $store->setConfig('customer/login/magic_link_registration_mode', Mage_Customer_Model_Config_Registrationmode::MODE_NO_PASSWORD);

    accountEmailChangePost([
        'firstname' => 'Email',
        'lastname' => 'Change',
        'email' => (string) $this->customer->getEmail(),
        'change_password' => '1',
        'password' => 'NewPassword123!',
        'confirmation' => 'NewPassword123!',
    ]);

    expect(Mage::getModel('customer/customer')->load($this->customer->getId())->validatePassword('NewPassword123!'))->toBeFalse();
});
