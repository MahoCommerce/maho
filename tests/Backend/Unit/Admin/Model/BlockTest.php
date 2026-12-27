<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

describe('Mage_Admin_Model_Block Validation', function (): void {
    beforeEach(function (): void {
        $this->block = Mage::getModel('admin/block');
    });

    it('validates successfully with valid block data', function (): void {
        $this->block->setBlockName('catalog/product_list');
        $this->block->setIsAllowed('1'); // Set required field
        $result = $this->block->validate();
        expect($result)->toBeTrue();
    });

    describe('block name validation', function (): void {
        it('fails validation when block name is empty', function (): void {
            $this->block->setBlockName('');
            $result = $this->block->validate();
            expect($result)->toBeArray();
            expect($result[0])->toContain('Block Name is required field.');
        });

        it('fails validation when block name is blank', function (): void {
            $this->block->setBlockName('   ');
            $result = $this->block->validate();
            expect($result)->toBeArray();
            expect($result[0])->toContain('Block Name is incorrect.');
        });

        it('fails validation for disallowed block names', function (): void {
            expect(Mage::helper('admin/block')->getDisallowedBlockNames())->toContain('install/complete');

            $this->block->setBlockName('install/complete');
            expect($this->block->validate())->toContain('Block Name is disallowed.');
        });

        it('fails validation for incorrect block name format', function (): void {
            $this->block->setBlockName('invalid-format!');
            $result = $this->block->validate();
            expect($result)->toBeArray();
            expect($result)->toContain('Block Name is incorrect.');
        });

        it('fails validation for block name without slash', function (): void {
            $this->block->setBlockName('invalidformat');
            $result = $this->block->validate();
            expect($result)->toBeArray();
            expect($result)->toContain('Block Name is incorrect.');
        });

        it('passes validation for valid block name formats', function (): void {
            $validNames = [
                'catalog/product_list',
                'customer/account_dashboard',
                'cms/block',
                'admin/user',
                'core/template',
                'sales/order/view',
            ];

            foreach ($validNames as $validName) {
                $this->block->setBlockName($validName);
                $this->block->setIsAllowed('1'); // Set required field
                $result = $this->block->validate();
                expect($result)->toBeTrue("Block name '{$validName}' should be valid");
            }
        });

        it('fails validation for invalid characters in block name', function (): void {
            $invalidNames = [
                'catalog/product@list',
                'customer/account#dashboard',
                'cms/block!',
                'admin/user*',
                'core/template%',
            ];

            foreach ($invalidNames as $invalidName) {
                $this->block->setBlockName($invalidName);
                $result = $this->block->validate();
                expect($result)->toBeArray("Block name '{$invalidName}' should be invalid");
                expect($result)->toContain('Block Name is incorrect.');
            }
        });
    });

    it('returns multiple errors when multiple validation rules fail', function (): void {
        $this->block->setBlockName('');
        $result = $this->block->validate();
        expect($result)->toBeArray();
        expect(count($result))->toBeGreaterThan(0);
    });
});
