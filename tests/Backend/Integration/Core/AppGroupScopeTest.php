<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function storeOfGroupScope(string $scopeCode): ?string
{
    // A new app loads the stores through its cache, so it gets the configuration and the cache of the running app
    $app = new Mage_Core_Model_App();
    (new ReflectionProperty($app, '_config'))->setValue($app, Mage::getConfig());
    (new ReflectionProperty($app, '_cache'))->setValue($app, Mage::app()->getCache());
    (new ReflectionMethod($app, '_initCurrentStore'))->invoke($app, $scopeCode, 'group');

    return (new ReflectionProperty($app, '_currentStore'))->getValue($app);
}

it('runs the default store of the store group that the group scope code names', function (): void {
    $group = Mage::app()->getGroup(1);

    expect(storeOfGroupScope('1'))->toBe(Mage::app()->getStore($group->getDefaultStoreId())->getCode());
});

it('runs no store for a group scope code that is not a group ID', function (string $scopeCode): void {
    expect(storeOfGroupScope($scopeCode))->toBeNull();
})->with(['1-us', '01']);
