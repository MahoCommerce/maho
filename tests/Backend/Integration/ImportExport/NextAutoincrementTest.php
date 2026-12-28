<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

afterEach(function (): void {
    Mage::getSingleton('core/resource')->getConnection('core_write')->dropTable('test_next_autoincrement');
});

it('reads the current next ID after the database connection is opened again', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $adapter->dropTable('test_next_autoincrement');
    $adapter->createTable(
        $adapter->newTable('test_next_autoincrement')
            ->addColumn('entity_id', Maho\Db\Ddl\Table::TYPE_INTEGER, null, ['identity' => true, 'unsigned' => true, 'nullable' => false, 'primary' => true])
            ->addColumn('value', Maho\Db\Ddl\Table::TYPE_TEXT, 20),
    );
    $helper = Mage::getResourceHelper('importexport');
    $adapter->insert('test_next_autoincrement', ['value' => 'first']);
    expect($helper->getNextAutoincrement('test_next_autoincrement'))->toBe(2);

    $adapter->closeConnection();
    // On a new connection, MySQL keeps the result of this read for one day unless the helper turns the cache off
    $helper->getNextAutoincrement('test_next_autoincrement');
    $adapter->insert('test_next_autoincrement', ['value' => 'second']);

    expect($helper->getNextAutoincrement('test_next_autoincrement'))->toBe(3);
});
