<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('resolves an alias of a group without a config node as core does', function (string $type, string $alias, string $class): void {
    expect(Mage::getConfig()->getNode("global/{$type}s/" . explode('/', $alias)[0]))->toBeFalse();

    $resolved = new Maho_Intelligence_Model_Provider_ClassAlias()->resolveAlias($type, $alias);

    expect($resolved['class'])->toBe($class)
        ->and($resolved['file'])->toBe(Maho::findClassFile($class))
        ->and($resolved['file'])->not->toBeNull()
        ->and($resolved)->not->toHaveKey('error');

    $coreClass = match ($type) {
        'helper' => Mage::getConfig()->getHelperClassName($alias),
        'block' => Mage::getConfig()->getBlockClassName($alias),
        default => Mage::getConfig()->getModelClassName($alias),
    };
    expect($coreClass)->toBe($class);
})->with([
    'helper with a class' => ['helper', 'cms/page', 'Mage_Cms_Helper_Page'],
    'helper without a class' => ['helper', 'catalog', 'Mage_Catalog_Helper_Data'],
    'block' => ['block', 'tax/checkout_tax', 'Mage_Tax_Block_Checkout_Tax'],
]);

it('still resolves an alias of a declared group', function (): void {
    $resolved = new Maho_Intelligence_Model_Provider_ClassAlias()->resolveAlias('model', 'catalog/product');

    expect($resolved['class'])->toBe('Mage_Catalog_Model_Product')
        ->and($resolved['file'])->not->toBeNull()
        ->and($resolved)->not->toHaveKey('error');
});

it('still resolves a rewritten alias', function (): void {
    $resolved = new Maho_Intelligence_Model_Provider_ClassAlias()->resolveAlias('block', 'adminhtml/sales_order_totals');

    expect($resolved['class'])->toBe('Maho_Giftcard_Block_Adminhtml_Sales_Order_Totals')
        ->and($resolved['rewritten_by'])->toBe('Maho_Giftcard_Block_Adminhtml_Sales_Order_Totals')
        ->and($resolved['file'])->not->toBeNull();
});

it('reports an alias as unresolved when the class file does not exist', function (string $alias, string $class): void {
    $resolved = new Maho_Intelligence_Model_Provider_ClassAlias()->resolveAlias('helper', $alias);

    expect($resolved['class'])->toBe($class)
        ->and($resolved['file'])->toBeNull()
        ->and($resolved['error'])->toBe("Class not found: {$class}");
})->with([
    'group without a config node' => ['nosuchgroup/thing', 'Mage_Nosuchgroup_Helper_Thing'],
    'declared group' => ['cms/nosuchhelper', 'Mage_Cms_Helper_Nosuchhelper'],
]);

it('finds no file for a class that the autoloader does not know', function (): void {
    expect(Maho::findClassFile('Mage_Nosuchgroup_Helper_Thing'))->toBeFalse();
});

it('lists the aliases of a group without a config node for completion', function (string $type, string $alias, string $class): void {
    $aliases = new Maho_Intelligence_Model_Provider_ClassAlias()->getAllAliases($type);

    expect($aliases)->toHaveKey($alias)
        ->and($aliases[$alias]['class'])->toBe($class)
        ->and($aliases[$alias]['group'])->toBe(explode('/', $alias)[0]);
})->with([
    'helper' => ['helper', 'cms/page', 'Mage_Cms_Helper_Page'],
    'data helper' => ['helper', 'catalog/data', 'Mage_Catalog_Helper_Data'],
    'block' => ['block', 'tax/checkout_tax', 'Mage_Tax_Block_Checkout_Tax'],
    'model' => ['model', 'contacts/system_config_backend_links', 'Mage_Contacts_Model_System_Config_Backend_Links'],
]);

it('keeps the declared class prefix of a group in the completion list', function (): void {
    $aliases = new Maho_Intelligence_Model_Provider_ClassAlias()->getAllAliases('helper');

    expect($aliases['cataloginventory/data']['class'])->toBe('Mage_CatalogInventory_Helper_Data');
});

it('lists no alias whose class file does not exist', function (string $type): void {
    $aliases = new Maho_Intelligence_Model_Provider_ClassAlias()->getAllAliases($type);

    $missing = array_keys(array_filter($aliases, fn(array $info): bool => Maho::findClassFile($info['class']) === false));
    expect($missing)->toBe([]);
})->with(['helper', 'block', 'model']);
