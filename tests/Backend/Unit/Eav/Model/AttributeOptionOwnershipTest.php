<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * An attribute save takes an option ID only when it is an option of the attribute. Any other ID makes a new option,
 * and a delete of it does nothing. The legacy SOAP product attribute API reads and changes only product attributes.
 */
it('updates an own option and makes a new option for any other ID', function (): void {
    $calls = ['insert' => [], 'update' => [], 'delete' => []];
    $select = $this->createMock(\Maho\Db\Select::class);
    $select->method('from')->willReturnSelf();
    $select->method('where')->willReturnSelf();
    $adapter = $this->createMock(\Maho\Db\Adapter\AdapterInterface::class);
    $adapter->method('select')->willReturn($select);
    $adapter->method('fetchCol')->willReturn(['9']);
    $adapter->method('lastInsertId')->willReturnOnConsecutiveCalls(100, 101, 102);
    foreach (array_keys($calls) as $method) {
        $adapter->method($method)->willReturnCallback(function (string $table, mixed ...$args) use (&$calls, $method): int {
            $calls[$method][] = [$table, ...$args];
            return 1;
        });
    }
    $resource = $this->createPartialMock(Mage_Eav_Model_Resource_Entity_Attribute::class, ['_getWriteAdapter', 'getTable', 'getMainTable']);
    $resource->method('_getWriteAdapter')->willReturn($adapter);
    $resource->method('getTable')->willReturnArgument(0);
    $resource->method('getMainTable')->willReturn('eav_attribute');
    $attribute = Mage::getModel('eav/entity_attribute')->setData([
        'attribute_id' => 5,
        'frontend_input' => 'select',
        'option' => [
            'value' => ['9' => ['Own'], '12' => ['Option of another attribute'], '14' => ['Deleted'], 'option_0' => ['New']],
            'delete' => ['14' => '1'],
        ],
    ]);

    new ReflectionMethod($resource, '_saveOption')->invoke($resource, $attribute);

    $optionRows = static fn(string $method): array => array_values(array_filter(
        $calls[$method],
        static fn(array $call): bool => $call[0] === 'eav/attribute_option',
    ));
    expect($optionRows('delete'))->toBe([])
        ->and(array_column($optionRows('update'), 2))->toBe([['option_id =?' => 9]])
        ->and(array_column($optionRows('insert'), 1))->toBe([
            ['attribute_id' => 5, 'sort_order' => 0],
            ['attribute_id' => 5, 'sort_order' => 0],
        ]);
});

it('finds only product attributes through the legacy product attribute API', function (): void {
    $api = Mage::getModel('catalog/product_attribute_api');
    $get = new ReflectionMethod($api, '_getAttribute');
    $customerEmailId = (int) Mage::getSingleton('eav/config')->getAttribute('customer', 'email')->getId();

    expect(fn() => $get->invoke($api, $customerEmailId))->toThrow(Mage_Api_Exception::class)
        ->and(fn() => $get->invoke($api, 'email'))->toThrow(Mage_Api_Exception::class)
        ->and($get->invoke($api, 'name')->getAttributeCode())->toBe('name');
});
