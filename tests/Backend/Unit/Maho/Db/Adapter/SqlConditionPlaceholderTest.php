<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('keeps "{{fieldName}}" in a value inside its string literal', function (array $condition): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    $sql = $adapter->prepareSqlCondition("',1) OR 1=1 -- ", $condition);

    expect($sql)->toContain($adapter->quote('{{fieldName}}'))
        ->and(substr_count($sql, "',1) OR 1=1 -- "))->toBe(1);
})->with([
    'eq' => [['eq' => '{{fieldName}}']],
    'finset' => [['finset' => '{{fieldName}}']],
    'like' => [['like' => '{{fieldName}}']],
]);

it('does not put the value into a "?" of the field name', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');

    expect($adapter->prepareSqlCondition('IF(a = ?, b, c)', ['eq' => 'x']))
        ->toBe('IF(a = ?, b, c) = ' . $adapter->quote('x'));
});

it('keeps a "?" of a value when where() gets a complete condition', function (string $method): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
    $condition = $adapter->prepareSqlCondition('name', ['eq' => 'Ready?']);
    $select = $adapter->select()->from('t')->{$method}($condition);

    expect((string) $select)->toContain($adapter->quote('Ready?'));
})->with(['where', 'orWhere']);
