<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('returns the same ACL resource list on each call', function (): void {
    $first = Mage::getModel('admin/roles')->getResourcesList2D();
    Mage::getModel('admin/roles')->getResourcesList();
    $second = Mage::getModel('admin/roles')->getResourcesList2D();

    expect($first)->not->toBeEmpty()
        ->and($second)->toBe($first)
        ->and(array_unique($first))->toBe($first);
});
