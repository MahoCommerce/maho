<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A customer who changes the own email keeps the old email until the link that the store sends to the new email
 * confirms it.
 */

const EMAIL_CHANGE_PASSWORD = 'Password123!';

function emailChangeAddress(): string
{
    return 'email-change-' . bin2hex(random_bytes(4)) . '@example.com';
}

function emailChangeCustomer(?string $email = null): Mage_Customer_Model_Customer
{
    $customer = Mage::getModel('customer/customer')
        ->setForceConfirmed()
        ->setWebsiteId(Mage::app()->getStore()->getWebsiteId())
        ->setStoreId((int) Mage::app()->getStore()->getId())
        ->setGroupId(1)
        ->setEmail($email ?? emailChangeAddress())
        ->setFirstname('Email')
        ->setLastname('Change')
        ->setPassword(EMAIL_CHANGE_PASSWORD);
    $customer->save();

    return Mage::getModel('customer/customer')->load($customer->getId());
}

function emailChangeReload(Mage_Customer_Model_Customer $customer): Mage_Customer_Model_Customer
{
    return Mage::getModel('customer/customer')->load($customer->getId());
}

beforeEach(function (): void {
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
    $store = Mage::app()->getStore();
    $store->setConfig('system/smtp/enabled', '');
    $store->setConfig('system/rate_limit/change_password', '0');
    Mage::app()->cleanCache([\Maho\Security\RateLimiter::CACHE_TAG]);

    $this->service = new class extends Mage_Customer_Service_Customer {
        /** @var list<array{string, string}> */
        public array $links = [];

        #[\Override]
        protected function sendEmailChangeLink(Mage_Customer_Model_Customer $customer, string $newEmail, string $token): void
        {
            $this->links[] = [$newEmail, $token];
        }
    };
});

afterEach(function (): void {
    Mage::app()->getStore()->setConfig('customer/login/magic_link_enabled', '0');
    Mage::app()->getStore()->setConfig('customer/login/magic_link_registration_mode', Mage_Customer_Model_Config_Registrationmode::MODE_NO_PASSWORD);
    Mage::app()->cleanCache([\Maho\Security\RateLimiter::CACHE_TAG]);
    Mage::register('isSecureArea', true, true);
    $customers = Mage::getResourceModel('customer/customer_collection')->addAttributeToFilter('email', ['like' => 'email-change-%@example.com']);
    foreach ($customers as $customer) {
        $customer->delete();
    }
    Mage::unregister('isSecureArea');
});

it('keeps the old email until the link confirms the new one, and takes the link once', function (): void {
    $customer = emailChangeCustomer();
    $oldEmail = (string) $customer->getEmail();
    $newEmail = emailChangeAddress();

    $this->service->updateAccount($customer->setEmail($newEmail)->setFirstname('Renamed'), EMAIL_CHANGE_PASSWORD, requirePassword: true);

    $saved = emailChangeReload($customer);
    expect($saved->getEmail())->toBe($oldEmail)
        ->and($saved->getFirstname())->toBe('Renamed')
        ->and($this->service->getPendingEmail($saved))->toBe($newEmail)
        ->and($this->service->links)->toHaveCount(1)
        ->and($this->service->links[0][0])->toBe($newEmail);

    $token = $this->service->links[0][1];
    $confirmed = $this->service->confirmEmailChange($token);

    expect($confirmed->getEmail())->toBe($newEmail)
        ->and(emailChangeReload($customer)->getEmail())->toBe($newEmail)
        ->and($this->service->getPendingEmail($confirmed))->toBeNull()
        ->and(fn() => $this->service->confirmEmailChange($token))->toThrow(Mage_Core_Exception::class, 'This link is not valid or has expired.');
});

it('keeps the old email on a store that saved No for the removed setting', function (): void {
    // A store can keep the removed setting at No in the database, and the code must ignore it
    Mage::app()->getStore()->setConfig('customer/create_account/confirm', '0');
    $customer = emailChangeCustomer();
    $oldEmail = (string) $customer->getEmail();
    $newEmail = emailChangeAddress();

    $this->service->updateAccount($customer->setEmail($newEmail), EMAIL_CHANGE_PASSWORD, requirePassword: true);

    expect(emailChangeReload($customer)->getEmail())->toBe($oldEmail)
        ->and($this->service->links)->toHaveCount(1)
        ->and($this->service->links[0][0])->toBe($newEmail);
});

it('refuses an expired link', function (): void {
    $customer = emailChangeCustomer();
    $oldEmail = (string) $customer->getEmail();
    $this->service->updateAccount($customer->setEmail(emailChangeAddress()), EMAIL_CHANGE_PASSWORD, requirePassword: true);

    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->update(
        $resource->getTableName('customer/email_change'),
        ['expires_at' => Mage::app()->getLocale()->formatDateForDb(time() - 60)],
        ['customer_id = ?' => (int) $customer->getId()],
    );

    expect(fn() => $this->service->confirmEmailChange($this->service->links[0][1]))->toThrow(Mage_Core_Exception::class, 'This link is not valid or has expired.')
        ->and($this->service->getPendingEmail($customer))->toBeNull()
        ->and(emailChangeReload($customer)->getEmail())->toBe($oldEmail);
});

it('refuses the link when another customer of the website took the email before the confirmation', function (): void {
    $customer = emailChangeCustomer();
    $oldEmail = (string) $customer->getEmail();
    $newEmail = emailChangeAddress();
    $this->service->updateAccount($customer->setEmail($newEmail), EMAIL_CHANGE_PASSWORD, requirePassword: true);

    emailChangeCustomer($newEmail);

    expect(fn() => $this->service->confirmEmailChange($this->service->links[0][1]))->toThrow(Mage_Core_Exception_Conflict::class)
        ->and(emailChangeReload($customer)->getEmail())->toBe($oldEmail);
});

describe('a store without passwords', function (): void {
    beforeEach(function (): void {
        $store = Mage::app()->getStore();
        $store->setConfig('customer/login/magic_link_enabled', '1');
        $store->setConfig('customer/login/magic_link_registration_mode', Mage_Customer_Model_Config_Registrationmode::MODE_NO_PASSWORD);
    });

    it('refuses a new password, which the customer could use in place of the link', function (): void {
        $customer = emailChangeCustomer();
        $customer->setPassword('NewPassword123!')->setPasswordConfirmation('NewPassword123!');

        expect(fn() => $this->service->updateAccount($customer, '', requirePassword: true))
            ->toThrow(Mage_Core_Exception_Input::class, 'This store does not use passwords.')
            ->and(emailChangeReload($customer)->validatePassword('NewPassword123!'))->toBeFalse();
    });
});

it('ends the link when the email of the account changes in another way, as in the admin', function (): void {
    $customer = emailChangeCustomer();
    $this->service->updateAccount($customer->setEmail(emailChangeAddress()), EMAIL_CHANGE_PASSWORD, requirePassword: true);
    $staffEmail = emailChangeAddress();

    emailChangeReload($customer)->setEmail($staffEmail)->save();

    expect(fn() => $this->service->confirmEmailChange($this->service->links[0][1]))->toThrow(Mage_Core_Exception::class, 'This link is not valid or has expired.')
        ->and(emailChangeReload($customer)->getEmail())->toBe($staffEmail);
});

it('ends the link when the customer changes the password', function (): void {
    $customer = emailChangeCustomer();
    $oldEmail = (string) $customer->getEmail();
    $this->service->updateAccount($customer->setEmail(emailChangeAddress()), EMAIL_CHANGE_PASSWORD, requirePassword: true);

    $this->service->changePassword(emailChangeReload($customer), EMAIL_CHANGE_PASSWORD, 'NewPassword123!');

    expect(fn() => $this->service->confirmEmailChange($this->service->links[0][1]))->toThrow(Mage_Core_Exception::class, 'This link is not valid or has expired.')
        ->and(emailChangeReload($customer)->getEmail())->toBe($oldEmail);
});

it('replaces the first link when the customer asks for a second change', function (): void {
    $customer = emailChangeCustomer();
    $first = emailChangeAddress();
    $second = emailChangeAddress();

    $this->service->updateAccount($customer->setEmail($first), EMAIL_CHANGE_PASSWORD, requirePassword: true);
    $this->service->updateAccount(emailChangeReload($customer)->setEmail($second), EMAIL_CHANGE_PASSWORD, requirePassword: true);
    [, $firstToken] = $this->service->links[0];
    [$secondEmail, $secondToken] = $this->service->links[1];

    expect($secondEmail)->toBe($second)
        ->and($this->service->getPendingEmail(emailChangeReload($customer)))->toBe($second)
        ->and(fn() => $this->service->confirmEmailChange($firstToken))->toThrow(Mage_Core_Exception::class, 'This link is not valid or has expired.')
        ->and($this->service->confirmEmailChange($secondToken)->getEmail())->toBe($second);
});

it('ends the password reset link when the link confirms the new email', function (): void {
    $customer = emailChangeCustomer();
    $customer->setRpToken('email-change-reset')->setRpTokenCreatedAt(Mage_Core_Model_Locale::nowUtc())->save();
    $this->service->updateAccount(emailChangeReload($customer)->setEmail(emailChangeAddress()), EMAIL_CHANGE_PASSWORD, requirePassword: true);

    $this->service->confirmEmailChange($this->service->links[0][1]);

    expect(emailChangeReload($customer)->getRpToken())->toBeNull();
});
