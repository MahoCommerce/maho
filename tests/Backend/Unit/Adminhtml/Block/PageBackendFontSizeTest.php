<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Tests\Helpers\AdminRoleFixture;

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $this->user = AdminRoleFixture::login(['admin']);
});

afterEach(function (): void {
    AdminRoleFixture::delete($this->user);
});

it('gives the data-font-size value of the signed-in admin', function (?int $size, ?string $expected): void {
    $this->user->setBackendFontSize($size);
    $block = Mage::app()->getLayout()->createBlock('adminhtml/page');

    expect($block->getBackendFontSize())->toBe($expected);
})->with([
    [90, '90'],
    [110, '110'],
    [120, '120'],
    [100, null],
    [null, null],
    [95, null],
]);

it('gives no data-font-size value when no admin is signed in', function (): void {
    Mage::getSingleton('admin/session')->setUser(null);
    $block = Mage::app()->getLayout()->createBlock('adminhtml/page');

    expect($block->getBackendFontSize())->toBeNull();
});

it('writes data-font-size on the html tag of the admin page templates', function (string $template, ?int $size, bool $written): void {
    Mage::getDesign()->setArea('adminhtml')->setPackageName('default')->setTheme('default');
    $this->user->setBackendFontSize($size);
    $block = Mage::app()->getLayout()->createBlock('adminhtml/page');
    $block->setTemplate($template);

    $html = $block->toHtml();
    if ($written) {
        expect($html)->toContain(' data-font-size="' . $size . '">');
    } else {
        expect($html)->not->toContain('data-font-size');
    }
})->with([
    ['page.phtml', 110, true],
    ['popup.phtml', 110, true],
    ['page.phtml', 100, false],
    ['popup.phtml', null, false],
]);
