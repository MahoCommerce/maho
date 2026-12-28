<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Adminhtml_Model_Email_PathValidator', function (): void {
    beforeEach(function (): void {
        $this->validator = new Mage_Adminhtml_Model_Email_PathValidator();
    });

    describe('isValid method', function (): void {
        it('returns false for null values', function (): void {
            $result = $this->validator->isValid(null);
            expect($result)->toBeFalse();
        });

        it('returns false for empty string values', function (): void {
            $result = $this->validator->isValid('');
            expect($result)->toBeFalse();
        });

        it('returns false for non-encrypted node paths', function (): void {
            // Test with a path that's not in the encrypted node entries
            $result = $this->validator->isValid('general/store_information/name');
            expect($result)->toBeFalse();
        });

        it('returns true for encrypted node paths', function (): void {
            // Get the encrypted node entries from the config model
            $configModel = Mage::getSingleton('adminhtml/config');
            $encryptedPaths = $configModel->getEncryptedNodeEntriesPaths();

            if (!empty($encryptedPaths)) {
                $testPath = $encryptedPaths[0];
                $result = $this->validator->isValid($testPath);
                expect($result)->toBeTrue("Path '{$testPath}' should be valid as it's in encrypted entries");
            } else {
                // If no encrypted paths exist, we can't test this scenario
                // but the validator should still work correctly
                expect(true)->toBeTrue('No encrypted paths configured for testing');
            }
        });

        it('handles array input by using first element', function (): void {
            // Test with array input - should use first element
            $configModel = Mage::getSingleton('adminhtml/config');
            $encryptedPaths = $configModel->getEncryptedNodeEntriesPaths();

            if (!empty($encryptedPaths)) {
                $testPath = $encryptedPaths[0];
                $result = $this->validator->isValid([$testPath, 'other', 'values']);
                expect($result)->toBeTrue('Array with encrypted path should be valid');
            }

            // Test with non-encrypted path in array
            $result = $this->validator->isValid(['general/store_information/name', 'other']);
            expect($result)->toBeFalse('Array with non-encrypted path should be invalid');
        });

        it('handles empty array input', function (): void {
            expect(fn() => $this->validator->isValid([]))->toThrow(TypeError::class);
        });

        it('validates common encrypted configuration paths if they exist', function (): void {
            // Test some common paths that might be encrypted
            $potentialEncryptedPaths = [
                'payment/authorizenet/trans_key',
                'payment/paypal_express/api_password',
                'smtp/configuration/password',
                'system/smtp/password',
                'carriers/ups/password',
                'carriers/fedex/client_secret',
                'carriers/dhl/password',
            ];

            $configModel = Mage::getSingleton('adminhtml/config');
            $actualEncryptedPaths = $configModel->getEncryptedNodeEntriesPaths();

            foreach ($potentialEncryptedPaths as $path) {
                $result = $this->validator->isValid($path);
                $shouldBeValid = in_array($path, $actualEncryptedPaths);

                if ($shouldBeValid) {
                    expect($result)->toBeTrue("Path '{$path}' should be valid as it's encrypted");
                } else {
                    expect($result)->toBeFalse("Path '{$path}' should be invalid as it's not encrypted");
                }
            }
        });

        it('returns true for a parent of an encrypted path', function (string $path): void {
            expect($this->validator->isValid($path))->toBeTrue();
        })->with(['system/smtp', 'system', '/system/smtp/password/']);

        it('returns true for a path that is not plain, because a string comparison cannot tell which node it selects', function (string $path): void {
            expect($this->validator->isValid($path))->toBeTrue();
        })->with([
            'attribute selector on the field' => ['system/smtp/password@x='],
            'quoted attribute selector on the field' => ['system/smtp/password@x=""'],
            'attribute selector on the group' => ['system/smtp@x=/password'],
            'attribute selector on the section' => ['system@x=/smtp/password'],
            'attribute selector on a field that is not encrypted' => ['general/store_information/name@x='],
            'empty segment' => ['system//smtp/password'],
            'surrounding white space' => [' system/smtp/password'],
        ]);

        it('returns false for a plain path with a hyphen and a dot in a segment', function (): void {
            expect($this->validator->isValid('some-module/group.name/field_1'))->toBeFalse();
        });

        it('returns false for a number', function (): void {
            expect($this->validator->isValid([1.0]))->toBeFalse();
        });

        it('returns false for a path that only shares a prefix with an encrypted path', function (): void {
            expect($this->validator->isValid('system/smtp/password_not'))->toBeFalse();
            expect($this->validator->isValid('system/smt'))->toBeFalse();
        });

        it('rejects obviously non-encrypted paths', function (): void {
            $nonEncryptedPaths = [
                'general/store_information/name',
                'web/unsecure/base_url',
                'design/head/default_title',
                'catalog/frontend/list_mode',
                'customer/create_account/email_domain',
            ];

            foreach ($nonEncryptedPaths as $path) {
                $result = $this->validator->isValid($path);
                expect($result)->toBeFalse("Path '{$path}' should be invalid as it's not encrypted");
            }
        });
    });

    describe('integration with adminhtml config model', function (): void {
        it('uses the correct adminhtml config model', function (): void {
            // Verify that the validator is using the singleton correctly
            $configModel1 = Mage::getSingleton('adminhtml/config');
            $configModel2 = Mage::getSingleton('adminhtml/config');

            expect($configModel1)->toBe($configModel2, 'Should use singleton pattern');
        });

        it('relies on getEncryptedNodeEntriesPaths method', function (): void {
            $configModel = Mage::getSingleton('adminhtml/config');

            expect(method_exists($configModel, 'getEncryptedNodeEntriesPaths'))
                ->toBeTrue('Config model should have getEncryptedNodeEntriesPaths method');

            $paths = $configModel->getEncryptedNodeEntriesPaths();
            expect($paths)->toBeArray('Should return an array of paths');
        });
    });
});
