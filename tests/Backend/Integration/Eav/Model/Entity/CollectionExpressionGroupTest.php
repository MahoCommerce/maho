<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * groupByAttribute() on the alias of addExpressionAttributeToSelect() groups by the SQL expression. The select
 * quoted the expression as a column name before.
 */
it('groups by the SQL expression of an expression attribute', function () {
    $collection = Mage::getResourceModel('customer/customer_collection')->addNameToSelect();
    $collection->groupByAttribute('name');

    $select = $collection->getSelect();
    $group = $select->getPart(Maho\Db\Select::GROUP);
    $name = null;
    foreach ($select->getPart(Maho\Db\Select::COLUMNS) as $column) {
        if ($column[2] === 'name') {
            $name = $column[1];
        }
    }

    expect($name)->toBeInstanceOf(Maho\Db\Expr::class)
        ->and($group)->toBe([$name]);

    $select->reset(Maho\Db\Select::COLUMNS)->columns(['name' => $name])->limit(3);
    expect(fn() => $collection->getConnection()->fetchAll($select))->not->toThrow(Throwable::class);
});

it('filters on the name expression of a grouped customer collection', function () {
    $collection = Mage::getResourceModel('customer/customer_collection')->addNameToSelect();
    $collection->addAttributeToFilter('name', ['like' => '%a%'])->groupByAttribute('name');

    $select = $collection->getSelect()->reset(Maho\Db\Select::COLUMNS)->columns(['name' => $collection->getSelect()->getPart(Maho\Db\Select::GROUP)[0]])->limit(3);

    expect(fn() => $collection->getConnection()->fetchAll($select))->not->toThrow(Throwable::class);
});

it('still quotes a column of an expression attribute when it groups and sorts', function () {
    $collection = Mage::getResourceModel('customer/customer_collection');
    $collection->addExpressionAttributeToSelect('customer_email', '{{email}}', 'email')
        ->groupByAttribute('customer_email')
        ->addAttributeToSort('customer_email', 'DESC');

    $adapter = $collection->getConnection();

    expect($collection->getSelect()->getPart(Maho\Db\Select::GROUP))->toBe(['e.email'])
        ->and((string) $collection->getSelect())->toContain('GROUP BY ' . $adapter->quoteIdentifier('e.email'));
});
