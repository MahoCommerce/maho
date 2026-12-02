<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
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

it('puts the token, not the stored hash, in each email link', function (string $send, string $templateId) {
    $spy = customerResetTokenSpy((int) $this->customer->getId());
    $spy->{$send}();

    [, $params] = $spy->sent[0];
    $token = $params['customer']->getRpToken();
    $stored = Mage::getModel('customer/customer')->load($this->customer->getId())->getRpToken();
    $html = Mage::getModel('core/email_template')->loadDefault($templateId)->getProcessedTemplate($params);

    expect($spy->sent)->toHaveCount(1)
        ->and($params['customer'])->not->toBe($spy)
        ->and((int) $params['customer']->getId())->toBe((int) $this->customer->getId())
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

it('resets the password over the API with the token and refuses the stored hash', function () {
    $this->customer->changeResetPasswordLinkToken(CUSTOMER_RESET_TOKEN);
    $service = Mage::getService('customer/customer');
    $email = (string) $this->customer->getEmail();

    // The service finds the customer in the website of the current store
    $previousStore = Mage::app()->getStore()->getId();
    Mage::app()->setCurrentStore(1);

    try {
        expect(fn() => $service->resetPassword($email, hash('sha256', CUSTOMER_RESET_TOKEN), 'NewPassword1'))
            ->toThrow(Mage_Core_Exception::class, 'Invalid or expired reset token.')
            ->and($service->resetPassword($email, CUSTOMER_RESET_TOKEN, 'NewPassword1'))->toBeTrue()
            ->and(Mage::getModel('customer/customer')->load($this->customer->getId())->validatePassword('NewPassword1'))->toBeTrue();
    } finally {
        Mage::app()->setCurrentStore($previousStore);
    }
});
