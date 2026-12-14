<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * A website in the No Password mode of magic link login refuses a password in the API: the customer grant and
 * the password reset answer 403, also for an account that has a password from before.
 *
 * @group write
 */

use Tests\Helpers\ApiV2Helper;

const PASSWORDLESS_API_PASSWORD = 'Password123!';
const PASSWORDLESS_API_REFUSAL = 'This store does not use passwords. Log in with the link that we send to your email.';
const PASSWORDLESS_API_CONFIG = [
    'customer/login/magic_link_enabled' => '1',
    'customer/login/magic_link_registration_mode' => Mage_Customer_Model_Config_Registrationmode::MODE_NO_PASSWORD,
];

beforeAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();
    $config = Mage::getModel('core/config');
    $backup = [];
    foreach (PASSWORDLESS_API_CONFIG as $path => $value) {
        $read = Mage::getSingleton('core/resource')->getConnection('core_read');
        $row = $read->fetchOne(
            $read->select()->from(Mage::getSingleton('core/resource')->getTableName('core/config_data'), ['value'])
                ->where('scope = ?', 'default')->where('scope_id = ?', 0)->where('path = ?', $path),
        );
        $backup[$path] = $row === false || $row === null ? null : (string) $row;
        $config->saveConfig($path, $value, 'default', 0);
    }
    Mage::register('passwordless_api_config_backup', $backup, true);
    Mage::app()->getCache()->cleanType('config');
});

afterAll(function (): void {
    try {
        $config = Mage::getModel('core/config');
        foreach (Mage::registry('passwordless_api_config_backup') ?? [] as $path => $value) {
            $value === null
                ? $config->deleteConfig($path, 'default', 0)
                : $config->saveConfig($path, (string) $value, 'default', 0);
        }
        Mage::app()->getCache()->cleanType('config');
        Mage::register('isSecureArea', true, true);
        foreach (Mage::registry('passwordless_api_customers') ?? [] as $customerId) {
            Mage::getModel('customer/customer')->load($customerId)->delete();
        }
        Mage::unregister('isSecureArea');
    } catch (\Throwable) {
        // DB not available; nothing to restore.
    }
});

function passwordlessApiCustomer(): Mage_Customer_Model_Customer
{
    $customer = Mage::getModel('customer/customer')
        ->setForceConfirmed()
        ->setWebsiteId((int) Mage::app()->getWebsite(true)->getId())
        ->setEmail('passwordless-api-' . bin2hex(random_bytes(4)) . '@example.com')
        ->setFirstname('Passwordless')
        ->setLastname('Api')
        ->setPassword(PASSWORDLESS_API_PASSWORD)
        ->save();
    $ids = Mage::registry('passwordless_api_customers') ?? [];
    $ids[] = (int) $customer->getId();
    Mage::register('passwordless_api_customers', $ids, true);
    return $customer;
}

it('refuses the customer grant with the right password and with a wrong one', function (): void {
    $email = (string) passwordlessApiCustomer()->getEmail();

    $right = apiPost('/api/rest/v2/auth/token', ['grant_type' => 'customer', 'email' => $email, 'password' => PASSWORDLESS_API_PASSWORD]);
    $wrong = apiPost('/api/rest/v2/auth/token', ['grant_type' => 'customer', 'email' => $email, 'password' => 'WrongPassword1!']);

    expect($right['status'])->toBe(403)
        ->and($right['json']['message'] ?? '')->toBe(PASSWORDLESS_API_REFUSAL)
        ->and($right['json']['token'] ?? null)->toBeNull()
        ->and($wrong['status'])->toBe(403)
        ->and($wrong['json']['message'] ?? '')->toBe($right['json']['message'] ?? null);
});

it('refuses the password reset request and the reset', function (): void {
    $customer = passwordlessApiCustomer();
    $token = Mage::helper('customer')->generateResetPasswordLinkToken();
    $customer->changeResetPasswordLinkToken($token);

    $request = apiPost('/api/rest/v2/customers/forgot-password', ['email' => (string) $customer->getEmail()]);
    $reset = apiPost('/api/rest/v2/customers/reset-password', [
        'email' => (string) $customer->getEmail(),
        'resetToken' => $token,
        'newPassword' => 'NewPassword456!',
    ]);

    expect($request['status'])->toBe(403)
        ->and($request['json']['message'] ?? '')->toBe(PASSWORDLESS_API_REFUSAL)
        ->and($reset['status'])->toBe(403)
        ->and(Mage::getModel('customer/customer')->load($customer->getId())->validatePassword('NewPassword456!'))->toBeFalse();
});
