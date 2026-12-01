<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('resolves an alias of a group without a config node to the class that core uses', function (string $type, string $alias): void {
    expect(Mage::getConfig()->getNode("global/{$type}s/" . explode('/', $alias)[0]))->toBeFalse();

    $coreClass = $type === 'helper'
        ? Mage::getConfig()->getHelperClassName($alias)
        : Mage::getConfig()->getBlockClassName($alias);
    $resolved = new Maho_Intelligence_Model_Provider_ClassAlias()->resolveAlias($type, $alias);

    expect($resolved['class'])->toBe($coreClass)
        ->and($resolved['file'])->toBe(Maho::findClassFile($coreClass))
        ->and($resolved)->not->toHaveKey('error');
})->with([
    'helper' => ['helper', 'cms/page'],
    'block' => ['block', 'tax/checkout_tax'],
]);

it('reports an alias as unresolved when the class file does not exist', function (string $alias, string $class): void {
    $resolved = new Maho_Intelligence_Model_Provider_ClassAlias()->resolveAlias('helper', $alias);

    expect($resolved['file'])->toBeNull()
        ->and($resolved['error'])->toBe("Class not found: {$class}");
})->with([
    'group without a config node' => ['nosuchgroup/thing', 'Mage_Nosuchgroup_Helper_Thing'],
    'declared group' => ['cms/nosuchhelper', 'Mage_Cms_Helper_Nosuchhelper'],
]);

it('lists the aliases of a group without a config node for completion', function (): void {
    $aliases = new Maho_Intelligence_Model_Provider_ClassAlias()->getAllAliases('helper');

    expect($aliases['cms/page']['class'] ?? null)->toBe('Mage_Cms_Helper_Page');
});
