<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('gives a role that could change product attributes and product sets the permissions of products only', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    $adapter->insert($resource->getTableName('apiplatform/role'), ['parent_id' => 0, 'tree_level' => 1, 'sort_order' => 0, 'role_type' => 'G', 'user_id' => 0, 'role_name' => 'pest-upgrade']);
    $roleId = (int) $adapter->lastInsertId();
    $rules = $resource->getTableName('apiplatform/rule');
    try {
        foreach (['product-attributes/read', 'product-attributes/delete', 'attribute-sets/write', 'products/write'] as $permission) {
            $adapter->insert($rules, ['role_id' => $roleId, 'resource_id' => $permission, 'assert_id' => 0, 'role_type' => 'G', 'api_permission' => 'allow']);
        }

        $setup = new Mage_Core_Model_Resource_Setup('apiplatform_setup');
        (function (): void {
            require Mage::getModuleDir('data', 'Maho_ApiPlatform') . '/apiplatform_setup/data-upgrade-1.0.1-1.0.2.php';
        })->call($setup);

        $permissions = $adapter->fetchCol($adapter->select()->from($rules, ['resource_id'])->where('role_id = ?', $roleId));
        expect($permissions)->toEqualCanonicalizing([
            'attributes/catalog_product.read', 'attributes/catalog_product.delete', 'attribute-sets/catalog_product.write', 'products/write',
        ]);
        expect(array_diff($permissions, new Maho\ApiPlatform\Security\ApiPermissionRegistry()->getPermissionIds()))->toBe([]);
    } finally {
        $adapter->delete($rules, ['role_id = ?' => $roleId]);
        $adapter->delete($resource->getTableName('apiplatform/role'), ['role_id = ?' => $roleId]);
    }
});
