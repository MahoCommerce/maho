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

it('reports an alias as unresolved when the class file does not exist', function (string $alias, string $class, bool $declared): void {
    expect((bool) Mage::getConfig()->getNode('global/helpers/' . explode('/', $alias)[0]))->toBe($declared);

    $resolved = new Maho_Intelligence_Model_Provider_ClassAlias()->resolveAlias('helper', $alias);

    expect($resolved['file'])->toBeNull()
        ->and($resolved['error'])->toBe("Class not found: {$class}");
})->with([
    'group without a config node' => ['nosuchgroup/thing', 'Mage_Nosuchgroup_Helper_Thing', false],
    'declared group' => ['giftcard/nosuchhelper', 'Maho_Giftcard_Helper_Nosuchhelper', true],
]);

it('reports a resource model alias as unresolved when the class file does not exist', function (): void {
    $resolved = new Maho_Intelligence_Model_Provider_ClassAlias()->resolveAlias('resource_model', 'catalog/nosuchthing');

    expect($resolved['file'])->toBeNull()
        ->and($resolved['error'] ?? null)->toBe('Class not found: Mage_Catalog_Model_Resource_Nosuchthing');
});

it('keeps the rewrites of the group in the context of an alias whose class file does not exist', function (): void {
    $context = Mage::getModel('intelligence/provider_classContext')->getContext('block', 'adminhtml/nosuchblock');

    expect($context['error'])->toBe('Class not found: Mage_Adminhtml_Block_Nosuchblock')
        ->and($context['all_rewrites_for_group'] ?? [])
        ->toHaveKey('adminhtml/sales_order_totals', 'Maho_Giftcard_Block_Adminhtml_Sales_Order_Totals');
});

it('lists no alias for a type that is not model, block or helper', function (): void {
    expect(new Maho_Intelligence_Model_Provider_ClassAlias()->getAllAliases('helper/../../..'))->toBe([]);
});

it('lists the aliases of a group without a class prefix in the config for completion', function (string $alias, string $class): void {
    $groupNode = Mage::getConfig()->getNode('global/helpers/' . explode('/', $alias)[0]);
    expect($groupNode ? $groupNode->getClassName() : false)->toBeEmpty();

    $aliases = new Maho_Intelligence_Model_Provider_ClassAlias()->getAllAliases('helper');

    expect($aliases[$alias]['class'] ?? null)->toBe($class);
})->with([
    'group without a config node' => ['cms/page', 'Mage_Cms_Helper_Page'],
    'config node without a class' => ['core/data', 'Mage_Core_Helper_Data'],
]);
