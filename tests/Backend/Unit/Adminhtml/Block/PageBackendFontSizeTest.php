<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Tests\Helpers\AdminRoleFixture;

uses(Tests\MahoBackendTestCase::class);

beforeEach(function () {
    $this->user = AdminRoleFixture::login(['admin']);
});

afterEach(function () {
    AdminRoleFixture::delete($this->user);
});

it('gives the data-font-size value of the signed-in admin', function (?int $size, ?string $expected) {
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

it('gives no data-font-size value when no admin is signed in', function () {
    Mage::getSingleton('admin/session')->setUser(null);
    $block = Mage::app()->getLayout()->createBlock('adminhtml/page');

    expect($block->getBackendFontSize())->toBeNull();
});
