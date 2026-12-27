<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('puts a select in parentheses when it replaces a placeholder', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    $table = Mage::getSingleton('core/resource')->getTableName('core/store');
    $storeIds = $adapter->select()->from($table, ['store_id'])->where('code = ?', 'admin');

    $condition = $adapter->quoteInto('store_id IN ?', $storeIds);

    expect($condition)->toBe('store_id IN (' . $storeIds->assemble() . ')')
        ->and($adapter->fetchCol($adapter->select()->from($table, ['code'])->where($condition)))->toBe(['admin']);
});
