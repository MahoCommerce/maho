<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function soapFilterForParseFilters(string $type, string $key, mixed $value): stdClass
{
    $filters = new stdClass();
    $filters->{$type} = [(object) ['key' => $key, 'value' => $value]];
    return $filters;
}

it('keeps a filter on a column name', function (mixed $filters, ?array $fieldsMap, array $expected) {
    expect(Mage::helper('api')->parseFilters($filters, $fieldsMap))->toBe($expected);
})->with([
    'no filters' => [null, null, []],
    'column' => [['status' => 'pending'], null, ['status' => 'pending']],
    'mapped column' => [['order_id' => ['in' => [1, 2]]], ['order_id' => 'entity_id'], ['entity_id' => ['in' => [1, 2]]]],
    'table alias' => [['main_table.created_at' => ['from' => '2026-01-01']], null, ['main_table.created_at' => ['from' => '2026-01-01']]],
    'soap complex filter' => [
        soapFilterForParseFilters('complex_filter', 'created_at', (object) ['key' => 'from', 'value' => '2026-01-01']),
        null,
        ['created_at' => ['from' => '2026-01-01']],
    ],
    'soap filter' => [soapFilterForParseFilters('filter', 'status', 'pending'), null, ['status' => 'pending']],
]);

it('drops a filter whose key is not a column name', function (mixed $filters) {
    expect(Mage::helper('api')->parseFilters($filters, ['order_id' => 'entity_id']))->toBe(['status' => 'pending']);
})->with([
    'quote and comment' => [["',1) OR 1=1) -- " => ['finset' => '{{fieldName}}'], 'status' => 'pending']],
    'backtick' => [['a`b' => 'x', 'status' => 'pending']],
    'space' => [['status ' => 'x', 'status' => 'pending']],
    'trailing newline' => [["status\n" => 'x', 'status' => 'pending']],
    'two dots' => [['a.b.c' => 'x', 'status' => 'pending']],
    'empty key' => [['' => 'x', 'status' => 'pending']],
    'expression' => [['IF(1,1,1)' => 'x', 'status' => 'pending']],
    'soap complex filter' => [(function () {
        $filters = soapFilterForParseFilters('complex_filter', "',1) OR 1=1) -- ", (object) ['key' => 'finset', 'value' => 'x']);
        $filters->filter = [(object) ['key' => 'status', 'value' => 'pending']];
        return $filters;
    })()],
]);
