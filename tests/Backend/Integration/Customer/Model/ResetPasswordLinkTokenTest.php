<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The store keeps the hash of a customer password reset token and of a magic login link token. A token that
 * somebody reads from the database does not reset a password or log in, and each email still carries the token.
 */
const CUSTOMER_RESET_TOKEN = '0123456789abcdef0123456789abcdef';

/**
 * Return a customer model that keeps the template and the variables of each email instead of sending it.
 */
function customerResetTokenSpy(int $customerId): Mage_Customer_Model_Customer
{
    $spy = new class extends Mage_Customer_Model_Customer {
        /** @var list<array{string, array<string, mixed>}> */
        public array $sent = [];

        #[\Override]
        protected function _sendEmailTemplate($template, $sender, $templateParams = [], $storeId = null, $customerEmail = null)
        {
            $this->sent[] = [$template, $templateParams];
            return $this;
        }
    };
    return $spy->load($customerId);
}

function customerResetTokenCreatedAt(?int $ageHours): ?string
{
    return $ageHours === null ? null : gmdate('Y-m-d H:i:s', time() - $ageHours * 3600);
}

beforeEach(function () {
    $this->customer = Mage::getModel('customer/customer')
        ->setWebsiteId(1)
        ->setStoreId(1)
        ->setGroupId(1)
        ->setEmail('reset-token-' . bin2hex(random_bytes(4)) . '@example.com')
        ->setFirstname('Reset')
        ->setLastname('Token')
        ->setPassword('OldPassword1')
        ->save();
});

afterEach(function () {
    Mage::register('isSecureArea', true, true);
    $this->customer->delete();
    Mage::unregister('isSecureArea');
});

it('hashes a reset token with SHA-256', function () {
    $hash = Mage::helper('customer')->hashResetPasswordLinkToken(CUSTOMER_RESET_TOKEN);

    expect($hash)->toBe(hash('sha256', CUSTOMER_RESET_TOKEN))
        ->and(Mage::helper('customer')->isResetPasswordLinkTokenHash($hash))->toBeTrue();
});

it('tells a reset token hash from other values', function (mixed $value, bool $expected) {
    expect(Mage::helper('customer')->isResetPasswordLinkTokenHash($value))->toBe($expected);
})->with([
    'SHA-256 hash' => [str_repeat('a1', 32), true],
    'token kept before the hash' => [CUSTOMER_RESET_TOKEN, false],
    'empty' => ['', false],
    'null' => [null, false],
    'not hexadecimal' => [str_repeat('g', 64), false],
    'too long' => [str_repeat('a', 65), false],
]);

it('lists the tokens and secrets of the account', function () {
    expect(Mage::helper('customer')->getAccountTokenAttributeCodes())
        ->toBe(['rp_token', 'rp_token_created_at', 'rp_customer_id', 'confirmation', 'twofa_secret']);
});

it('stores the hash of a new reset token and accepts only the token', function () {
    $this->customer->changeResetPasswordLinkToken(CUSTOMER_RESET_TOKEN);
    $reloaded = Mage::getModel('customer/customer')->load($this->customer->getId());

    expect($reloaded->getRpToken())->toBe(hash('sha256', CUSTOMER_RESET_TOKEN))
        ->and($reloaded->validateResetPasswordLinkToken(CUSTOMER_RESET_TOKEN))->toBeTrue()
        ->and($reloaded->validateResetPasswordLinkToken($reloaded->getRpToken()))->toBeFalse();
});

it('validates a reset token', function (?string $stored, ?int $ageHours, mixed $presented, bool $expected) {
    $customer = Mage::getModel('customer/customer');
    $customer->setRpToken($stored);
    $customer->setRpTokenCreatedAt(customerResetTokenCreatedAt($ageHours));

    expect($customer->validateResetPasswordLinkToken($presented))->toBe($expected);
})->with([
    'issued token' => [hash('sha256', CUSTOMER_RESET_TOKEN), 0, CUSTOMER_RESET_TOKEN, true],
    'other token' => [hash('sha256', CUSTOMER_RESET_TOKEN), 0, 'fedcba9876543210fedcba9876543210', false],
    'stored hash given as the token' => [hash('sha256', CUSTOMER_RESET_TOKEN), 0, hash('sha256', CUSTOMER_RESET_TOKEN), false],
    'token kept before the hash' => [CUSTOMER_RESET_TOKEN, 0, CUSTOMER_RESET_TOKEN, false],
    'expired' => [hash('sha256', CUSTOMER_RESET_TOKEN), 3, CUSTOMER_RESET_TOKEN, false],
    'created in the future' => [hash('sha256', CUSTOMER_RESET_TOKEN), -3, CUSTOMER_RESET_TOKEN, false],
    'no stored token' => [null, 0, CUSTOMER_RESET_TOKEN, false],
    'no creation time' => [hash('sha256', CUSTOMER_RESET_TOKEN), null, CUSTOMER_RESET_TOKEN, false],
    'empty token' => [hash('sha256', ''), 0, '', false],
    'array' => [hash('sha256', CUSTOMER_RESET_TOKEN), 0, [CUSTOMER_RESET_TOKEN], false],
]);

it('counts a reset or magic link token kept before the hash as expired', function () {
    $customer = Mage::getModel('customer/customer');
    $customer->setRpToken(CUSTOMER_RESET_TOKEN);
    $customer->setRpTokenCreatedAt(Mage_Core_Model_Locale::nowUtc());

    expect($customer->isResetPasswordLinkTokenExpired())->toBeTrue()
        ->and($customer->isMagicLinkTokenExpired())->toBeTrue()
        ->and($customer->validateMagicLinkToken(CUSTOMER_RESET_TOKEN))->toBeFalse();
});

it('puts the token, not the stored hash, in each email link', function (string $send, string $templateId) {
    $spy = customerResetTokenSpy((int) $this->customer->getId());
    $spy->{$send}();

    [, $params] = $spy->sent[0];
    $token = $params['customer']->getRpToken();
    $stored = Mage::getModel('customer/customer')->load($this->customer->getId())->getRpToken();
    $html = Mage::getModel('core/email_template')->loadDefault($templateId)->getProcessedTemplate($params);

    expect($spy->sent)->toHaveCount(1)
        ->and($params['customer'])->not->toBe($spy)
        ->and($token)->toMatch('/^[0-9a-f]{32}$/')
        ->and($stored)->toBe(hash('sha256', $token))
        ->and($spy->getRpToken())->toBe($stored)
        ->and($html)->toContain('token=' . $token)
        ->and($html)->not->toContain($stored);
})->with([
    'forgot password' => ['sendPasswordResetLinkEmail', 'customer_password_forgot_email_template'],
    'set password' => ['sendPasswordLinkEmail', 'customer_password_link_email_template'],
    'magic link' => ['sendMagicLinkEmail', 'customer_login_magic_link_email_template'],
]);

it('never gives the stored hash to the email', function () {
    $customer = Mage::getModel('customer/customer');
    $customer->setRpToken(hash('sha256', CUSTOMER_RESET_TOKEN));

    $emailCustomer = new ReflectionMethod($customer, '_getResetPasswordLinkEmailCustomer')->invoke($customer);

    expect($emailCustomer->getRpToken())->toBeNull();
});

it('logs in with the token of a magic link email and refuses the stored hash', function () {
    Mage::app()->getStore()->setConfig('customer/login/magic_link_enabled', '1');
    $spy = customerResetTokenSpy((int) $this->customer->getId());
    $spy->sendMagicLinkEmail();
    $token = $spy->sent[0][1]['token'];
    $auth = Mage::getService('customer/authentication');

    expect(fn() => $auth->getByMagicLinkToken((string) $spy->getRpToken()))
        ->toThrow(Mage_Core_Exception::class, 'Invalid or expired login link.')
        ->and((int) $auth->getByMagicLinkToken($token)->getId())->toBe((int) $this->customer->getId());
});
