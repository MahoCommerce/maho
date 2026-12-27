<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Admin_Model_User Validation', function (): void {
    beforeEach(function (): void {
        $this->user = Mage::getModel('admin/user');
    });

    it('passes validation when a name field holds only spaces', function (string $field): void {
        $data = ['username' => 'testuser', 'firstname' => 'Test', 'lastname' => 'User', 'email' => 'test@example.com'];
        $data[$field] = '   ';
        $this->user->addData($data);

        expect($this->user->validate())->toBeTrue();
    })->with(['username', 'firstname', 'lastname']);

    describe('backend font size validation', function (): void {
        beforeEach(function (): void {
            $this->user->addData(['username' => 'testuser', 'firstname' => 'Test', 'lastname' => 'User', 'email' => 'test@example.com']);
        });

        it('passes validation with an allowed size or no size', function (?int $size): void {
            $this->user->setBackendFontSize($size);

            expect($this->user->validate())->toBeTrue();
        })->with([90, 100, 110, 120, null]);

        it('refuses a size that is not allowed', function (int $size): void {
            $this->user->setBackendFontSize($size);

            expect($this->user->validate())->toBe(['backend_font_size' => 'Choose a valid backend font size.']);
        })->with([0, 95, 130]);
    });

    describe('email validation', function (): void {
        it('passes validation with valid email formats', function (): void {
            $validEmails = [
                'test@example.com',
                'user.name@domain.org',
                'user+tag@example.co.uk',
            ];

            foreach ($validEmails as $email) {
                $this->user->setUsername('testuser');
                $this->user->setFirstname('Test');
                $this->user->setLastname('User');
                $this->user->setEmail($email);

                $result = $this->user->validate();
                expect($result)->toBeTrue("Email '{$email}' should be valid");
            }
        });
    });

    describe('validateCurrentPassword method', function (): void {
        beforeEach(function (): void {
            $this->user->setUsername('testuser');
            $this->user->setFirstname('Test');
            $this->user->setLastname('User');
            $this->user->setEmail('test@example.com');
            // Set a hashed password for comparison
            $this->user->setPassword(Mage::helper('core')->getHash('testpassword123', 2));
            $this->user->setId(1); // Set ID to simulate existing user
        });

        it('fails validation when current password is empty', function (): void {
            $result = $this->user->validateCurrentPassword('');
            expect($result)->toBeArray();
            expect($result)->toContain('Current password field cannot be empty.');
        });

        it('fails validation when current password is blank spaces', function (): void {
            $result = $this->user->validateCurrentPassword('   ');
            expect($result)->toBeArray();
            expect($result)->toContain('Invalid current password.');
        });

        it('fails validation when current password is incorrect', function (): void {
            $result = $this->user->validateCurrentPassword('wrongpassword');
            expect($result)->toBeArray();
            expect($result)->toContain('Invalid current password.');
        });

        it('passes validation when current password is correct', function (): void {
            $result = $this->user->validateCurrentPassword('testpassword123');
            expect($result)->toBeTrue();
        });

        it('fails validation for user without ID (new user)', function (): void {
            $this->user->setId(null);
            $result = $this->user->validateCurrentPassword('testpassword123');
            expect($result)->toBeArray();
            expect($result)->toContain('Invalid current password.');
        });
    });

    it('returns multiple errors when multiple validation rules fail', function (): void {
        $this->user->setUsername('');
        $this->user->setFirstname('');
        $this->user->setLastname('');
        $this->user->setEmail('invalid-email');

        $result = $this->user->validate();
        expect($result)->toBeArray();

        expect(count($result))->toBeGreaterThanOrEqual(4);
        expect($result)->toContain('User Name is required field.');
        expect($result)->toContain('First Name is required field.');
        expect($result)->toContain('Last Name is required field.');
        expect($result)->toContain('Please enter a valid email.');
    });
});
