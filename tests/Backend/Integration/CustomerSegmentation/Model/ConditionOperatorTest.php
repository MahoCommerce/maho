<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Return one condition for each entry of the "add condition" menu, so that a new condition is tested too.
 *
 * @return array<string, Maho_CustomerSegmentation_Model_Segment_Condition_Abstract>
 */
function segmentMenuConditions(): array
{
    $conditions = [];
    $options = Mage::getModel('customersegmentation/segment_condition_combine')->getNewChildSelectOptions();
    array_walk_recursive($options, function (mixed $value, int|string $key) use (&$conditions): void {
        if ($key !== 'value' || !str_contains((string) $value, '|')) {
            return;
        }
        [$type, $attribute] = explode('|', (string) $value);
        $condition = Mage::getModel($type);
        $condition->setAttribute($attribute);
        $condition->setValue(match ($condition->getInputType()) {
            'date' => '2025-01-01',
            'string' => 'a',
            default => '1',
        });
        $conditions[$value] = $condition;
    });
    return $conditions;
}

function segmentConditionAdapter(): Maho\Db\Adapter\AdapterInterface
{
    return Mage::getSingleton('core/resource')->getConnection('core_read');
}

it('refuses an operator that is not in the list, in every condition', function (string $operator): void {
    $conditions = segmentMenuConditions();
    expect(count($conditions))->toBeGreaterThan(50);

    $accepted = [];
    foreach ($conditions as $name => $condition) {
        try {
            $condition->setOperator($operator)->getConditionsSql(segmentConditionAdapter(), 1);
            $accepted[] = $name;
        } catch (UnexpectedValueException) {
        }
    }
    expect($accepted)->toBe([]);
})->with(["= 'a' OR 1 = 1 OR 'a' =", 'IS', 'LIKE', '=']);

it('runs every operator that the form offers, in every condition', function (): void {
    $adapter = segmentConditionAdapter();
    $customers = Mage::getSingleton('core/resource')->getTableName('customer/entity');

    $failed = [];
    foreach (segmentMenuConditions() as $name => $condition) {
        foreach (array_column($condition->getOperatorSelectOptions(), 'value') as $operator) {
            try {
                $sql = $condition->setOperator($operator)->getConditionsSql($adapter, 1);
                if ($sql !== false) {
                    $adapter->fetchCol($adapter->select()->from(['e' => $customers], ['entity_id'])->where($sql)->limit(1));
                }
            } catch (Throwable $e) {
                $failed[] = "{$name} {$operator}: {$e->getMessage()}";
            }
        }
    }
    expect($failed)->toBe([]);
});

it('uses every item of a list, in every condition', function (string $operator): void {
    $adapter = segmentConditionAdapter();
    $checked = 0;
    $cut = [];
    foreach (segmentMenuConditions() as $name => $condition) {
        if (!in_array($operator, array_column($condition->getOperatorSelectOptions(), 'value'), true)) {
            continue;
        }
        // The SQL can contain the current time, which can change between the two calls
        $sql = fn(string $value): string => (string) preg_replace(
            '/\d\d:\d\d:\d\d/',
            '',
            (string) $condition->setOperator($operator)->setValue($value)->getConditionsSql($adapter, 1),
        );
        $checked++;
        if ($sql('1') === $sql('1,2')) {
            $cut[] = $name;
        }
    }
    expect($checked)->toBeGreaterThan(20)
        ->and($cut)->toBe([]);
})->with(['()', '!()']);

it('keeps a semicolon in an item of a text list', function (): void {
    $condition = Mage::getModel('customersegmentation/segment_condition_customer_attributes')->setAttribute('email');

    expect($condition->prepareValueForSql('a;b, c', 'IN'))->toBe(['a;b', 'c']);
});

it('keeps the fraction of a number that has an exponent', function (): void {
    $condition = Mage::getModel('customersegmentation/segment_condition_order_attributes')->setAttribute('grand_total');

    expect($condition->prepareValueForSql('7,15e-1', 'IN'))->toBe([7, 1.5]);
});

it('refuses a list without a number', function (string $value): void {
    $condition = Mage::getModel('customersegmentation/segment_condition_order_attributes')->setAttribute('grand_total');

    expect(fn() => $condition->prepareValueForSql($value, 'NOT IN'))->toThrow(Mage_Core_Exception::class);
})->with(['', '50 days']);

it('refuses an SQL operator that is not in the list', function (string $operator): void {
    $condition = Mage::getModel('customersegmentation/segment_condition_order_items');
    $build = new ReflectionMethod($condition, 'buildSqlCondition');

    expect(fn() => $build->invoke($condition, segmentConditionAdapter(), 'oi.name', $operator, 'NULL OR 1 = 1'))
        ->toThrow(UnexpectedValueException::class);
})->with(['IS', 'IS NOT', "= 'a' OR 1 = 1 OR 'a' ="]);

it('gives the adapter a key for each operator of the form, and no SQL', function (string $operator, string $key): void {
    $adapter = $this->createMock(Maho\Db\Adapter\AdapterInterface::class);
    $adapter->expects($this->never())->method('quoteInto');
    $adapter->expects($this->once())
        ->method('prepareSqlCondition')
        ->with('e.email', $this->callback(fn(array $condition): bool => array_keys($condition) === [$key]))
        ->willReturn('sql');

    $sql = Mage::getModel('customersegmentation/segment_condition_customer_attributes')
        ->setAttribute('email')
        ->setOperator($operator)
        ->setValue('a')
        ->getConditionsSql($adapter);
    expect($sql)->toBe('sql');
})->with([
    ['==', 'eq'], ['!=', 'neq'], ['>=', 'gteq'], ['<=', 'lteq'], ['>', 'gt'],
    ['<', 'lt'], ['{}', 'like'], ['!{}', 'nlike'], ['()', 'in'], ['!()', 'nin'],
]);
