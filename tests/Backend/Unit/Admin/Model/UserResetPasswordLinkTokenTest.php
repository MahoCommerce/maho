<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The store keeps the hash of an admin password reset token. A token that somebody reads from the database does
 * not reset a password, and the email still carries the token that the user gets.
 */
const ADMIN_RESET_TOKEN = '0123456789abcdef0123456789abcdef';

function adminResetTokenCreatedAt(?int $ageHours): ?string
{
    return $ageHours === null ? null : gmdate('Y-m-d H:i:s', time() - $ageHours * 3600);
}

function adminResetTokenEmailUser(Mage_Admin_Model_User $user): Mage_Admin_Model_User
{
    return new ReflectionMethod($user, '_getResetPasswordLinkEmailUser')->invoke($user);
}

it('hashes a reset token with SHA-256', function () {
    $hash = Mage::helper('admin')->hashResetPasswordLinkToken(ADMIN_RESET_TOKEN);

    expect($hash)->toBe(hash('sha256', ADMIN_RESET_TOKEN))
        ->and(Mage::helper('admin')->isResetPasswordLinkTokenHash($hash))->toBeTrue();
});

it('tells a reset token hash from other values', function (mixed $value, bool $expected) {
    expect(Mage::helper('admin')->isResetPasswordLinkTokenHash($value))->toBe($expected);
})->with([
    'SHA-256 hash' => [str_repeat('a1', 32), true],
    'token kept before the hash' => [ADMIN_RESET_TOKEN, false],
    'empty' => ['', false],
    'null' => [null, false],
    'not hexadecimal' => [str_repeat('g', 64), false],
    'too long' => [str_repeat('a', 65), false],
]);

it('keeps the hash of a new reset token and accepts only the token', function () {
    $user = Mage::getModel('admin/user');
    $user->changeResetPasswordLinkToken(ADMIN_RESET_TOKEN);

    expect($user->getRpToken())->toBe(hash('sha256', ADMIN_RESET_TOKEN))
        ->and($user->getRpTokenCreatedAt())->toBeString()
        ->and($user->validateResetPasswordLinkToken(ADMIN_RESET_TOKEN))->toBeTrue()
        ->and($user->validateResetPasswordLinkToken($user->getRpToken()))->toBeFalse();
});

it('validates a reset token', function (?string $stored, ?int $ageHours, mixed $presented, bool $expected) {
    $user = Mage::getModel('admin/user');
    $user->setRpToken($stored);
    $user->setRpTokenCreatedAt(adminResetTokenCreatedAt($ageHours));

    expect($user->validateResetPasswordLinkToken($presented))->toBe($expected);
})->with([
    'issued token' => [hash('sha256', ADMIN_RESET_TOKEN), 0, ADMIN_RESET_TOKEN, true],
    'other token' => [hash('sha256', ADMIN_RESET_TOKEN), 0, 'fedcba9876543210fedcba9876543210', false],
    'stored hash given as the token' => [hash('sha256', ADMIN_RESET_TOKEN), 0, hash('sha256', ADMIN_RESET_TOKEN), false],
    'token kept before the hash' => [ADMIN_RESET_TOKEN, 0, ADMIN_RESET_TOKEN, false],
    'expired' => [hash('sha256', ADMIN_RESET_TOKEN), 30, ADMIN_RESET_TOKEN, false],
    'created in the future' => [hash('sha256', ADMIN_RESET_TOKEN), -3, ADMIN_RESET_TOKEN, false],
    'no stored token' => [null, 0, ADMIN_RESET_TOKEN, false],
    'no creation time' => [hash('sha256', ADMIN_RESET_TOKEN), null, ADMIN_RESET_TOKEN, false],
    'empty token' => [hash('sha256', ''), 0, '', false],
    'array' => [hash('sha256', ADMIN_RESET_TOKEN), 0, [ADMIN_RESET_TOKEN], false],
]);

it('counts a token kept before the hash as expired', function () {
    $user = Mage::getModel('admin/user');
    $user->setRpToken(ADMIN_RESET_TOKEN);
    $user->setRpTokenCreatedAt(Mage_Core_Model_Locale::nowUtc());

    expect($user->isResetPasswordLinkTokenExpired())->toBeTrue();
});

it('gives the email a copy of the user with the issued token', function () {
    $user = Mage::getModel('admin/user');
    $user->setData(['user_id' => 3, 'email' => 'admin@example.com']);
    $user->changeResetPasswordLinkToken(ADMIN_RESET_TOKEN);

    $emailUser = adminResetTokenEmailUser($user);
    $html = Mage::getModel('core/email_template')
        ->loadDefault('admin_emails_forgot_email_template')
        ->getProcessedTemplate(['user' => $emailUser]);

    expect($emailUser)->not->toBe($user)
        ->and($emailUser->getRpToken())->toBe(ADMIN_RESET_TOKEN)
        ->and($emailUser->getData('user_id'))->toBe(3)
        ->and($user->getRpToken())->toBe(hash('sha256', ADMIN_RESET_TOKEN))
        ->and($html)->toContain('token=' . ADMIN_RESET_TOKEN)
        ->and($html)->not->toContain(hash('sha256', ADMIN_RESET_TOKEN));
});

it('never gives the stored hash to the email', function () {
    $user = Mage::getModel('admin/user');
    $user->setRpToken(hash('sha256', ADMIN_RESET_TOKEN));

    expect(adminResetTokenEmailUser($user)->getRpToken())->toBeNull();
});
