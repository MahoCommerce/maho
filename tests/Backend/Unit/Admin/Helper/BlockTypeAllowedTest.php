<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The {{block}} allowlist compared the type as written, so another spelling of a disallowed block passed.
 */
describe('the block allowlist', function (): void {
    $otherSpellings = [
        'other case' => 'Install/Complete',
        'extra segment' => 'install/complete/x',
        'admin block' => 'adminhtml/template',
        'admin block in other case' => 'Adminhtml/Template',
    ];

    it('refuses a block that the layout validator disallows, in any spelling', function (string $type): void {
        $helper = new Mage_Admin_Helper_Block();
        new ReflectionProperty($helper, '_allowedTypes')->setValue($helper, [$type => 0, 'cms/block' => 1]);

        expect($helper->isTypeAllowed($type))->toBeFalse()
            ->and($helper->isTypeAllowed('cms/block'))->toBeTrue();
    })->with($otherSpellings);

    it('does not save a block that the layout validator disallows', function (string $type): void {
        $block = Mage::getModel('admin/block')->setBlockName($type)->setIsAllowed('1');

        expect($block->validate())->toContain('Block Name is disallowed.');
    })->with($otherSpellings);
});
