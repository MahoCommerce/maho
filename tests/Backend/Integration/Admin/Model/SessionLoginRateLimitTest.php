<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The admin login page and the login page of /api/oauth/authorize call Mage_Admin_Model_Session::login()
 * and prelogin(), so the limit system/rate_limit/admin_login applies to both.
 * The admin forgot password page counts its requests in the limits of admin/security/forgot_password_*.
 */

const SESSION_LIMIT_USER = 'session_limit_test';
const SESSION_LIMIT_PASSWORD = 'SessionLimit-test-12345';
const SESSION_LIMIT_EMAIL = 'admin-forgot-limit@example.com';

beforeEach(function (): void {
    createBrowserAdmin(SESSION_LIMIT_USER, SESSION_LIMIT_PASSWORD);
    Mage::app()->getStore()->setConfig(Mage_Admin_Model_Session::XML_PATH_LOGIN_RATE_LIMIT, '2');
    Mage::app()->cleanCache([\Maho\Security\RateLimiter::CACHE_TAG]);
});

afterEach(function (): void {
    deleteBrowserAdmin(SESSION_LIMIT_USER);
    Mage::app()->cleanCache([\Maho\Security\RateLimiter::CACHE_TAG]);
});

it('refuses the right password after too many rejected admin logins', function (): void {
    /** @var Mage_Admin_Model_Session $session */
    $session = Mage::getSingleton('admin/session');

    $session->login(SESSION_LIMIT_USER, 'not-the-password-1');
    $session->login(SESSION_LIMIT_USER, 'not-the-password-2');

    expect($session->getLoginRateLimiter()->tooManyAttempts())->toBeTrue()
        ->and(Mage::getModel('admin/user')->authenticate(SESSION_LIMIT_USER, SESSION_LIMIT_PASSWORD))->toBeTrue();

    $session->login(SESSION_LIMIT_USER, SESSION_LIMIT_PASSWORD);

    expect($session->isLoggedIn())->toBeFalse();
});

it('counts a rejected password of the check for a 2FA code', function (): void {
    /** @var Mage_Admin_Model_Session $session */
    $session = Mage::getSingleton('admin/session');

    $session->prelogin(SESSION_LIMIT_USER, 'not-the-password-1');
    expect($session->getLoginRateLimiter()->tooManyAttempts())->toBeFalse();

    $session->prelogin(SESSION_LIMIT_USER, 'not-the-password-2');
    expect($session->getLoginRateLimiter()->tooManyAttempts())->toBeTrue();
});

it('does not count the right password of the check for a 2FA code', function (): void {
    /** @var Mage_Admin_Model_Session $session */
    $session = Mage::getSingleton('admin/session');

    $session->prelogin(SESSION_LIMIT_USER, SESSION_LIMIT_PASSWORD);
    $session->prelogin(SESSION_LIMIT_USER, SESSION_LIMIT_PASSWORD);

    expect($session->getLoginRateLimiter()->tooManyAttempts())->toBeFalse();
});

it('limits the admin password reset requests of one email', function (): void {
    $store = Mage::app()->getStore();
    $store->setConfig(Mage_Customer_Helper_Data::XML_PATH_CUSTOMER_FORGOT_PASSWORD_FLOW_SECURE, (string) Mage_Customer_Model_Config_Forgotpassword::FLOW_EMAIL);
    $store->setConfig(Mage_Customer_Helper_Data::XML_PATH_CUSTOMER_FORGOT_PASSWORD_EMAIL_TIMES, '1');
    $resource = Mage::getSingleton('core/resource');
    $table = $resource->getTableName('customer/flowpassword');
    $resource->getConnection('core_write')->delete($table, ['email = ?' => SESSION_LIMIT_EMAIL]);

    /** @var Mage_Admin_Service_User $service */
    $service = Mage::getService('admin/user');
    try {
        // No admin user has this email, and the request still counts, so a client cannot learn which emails exist
        $service->requestPasswordReset(SESSION_LIMIT_EMAIL);
        expect(fn() => $service->requestPasswordReset(SESSION_LIMIT_EMAIL))->toThrow(Mage_Core_Exception_TooManyRequests::class);
    } finally {
        $resource->getConnection('core_write')->delete($table, ['email = ?' => SESSION_LIMIT_EMAIL]);
    }
});
