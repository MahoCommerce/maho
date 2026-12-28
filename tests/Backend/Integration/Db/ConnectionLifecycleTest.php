<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * SQLite deliberately keeps its connection open (see Maho\Db\Adapter\Pdo\Sqlite),
 * so the tests that assert a connection actually went away don't apply to it.
 */
function skipOnSqlite(Maho\Db\Adapter\AdapterInterface $adapter): void
{
    if ($adapter instanceof Maho\Db\Adapter\Pdo\Sqlite) {
        test()->markTestSkipped('SQLite connections are never closed');
    }
}

it('closes every open connection', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    skipOnSqlite($adapter);
    $adapter->fetchOne('SELECT 1');

    // Captured up front: asking the adapter for it again would reconnect.
    $dbal = $adapter->getConnection();
    expect($dbal->isConnected())->toBeTrue();

    $resource->closeConnections();

    expect($dbal->isConnected())->toBeFalse();
});

it('reconnects on demand after a close', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $adapter->fetchOne('SELECT 1');
    $adapter->closeConnection();

    expect((int) $adapter->fetchOne('SELECT 1'))->toBe(1);
});

it('abandons open setup state when the connection is closed', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    if (!$adapter instanceof Maho\Db\Adapter\Pdo\Mysql) {
        $this->markTestSkipped('Setup session state is MySQL-specific');
    }

    $adapter->startSetup();
    $adapter->closeConnection();

    expect((new ReflectionProperty($adapter, '_setupNesting'))->getValue($adapter))->toBe(0);

    // The relaxed SQL_MODE died with the connection, so this has to count as a
    // fresh setup and relax it again rather than nest inside the closed one.
    $adapter->startSetup();
    expect((string) $adapter->fetchOne('SELECT @@SESSION.sql_mode'))->not->toContain('NO_ZERO_DATE');
    $adapter->endSetup();
});

it('discards an open transaction when the connection is closed', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    skipOnSqlite($adapter);
    $adapter->beginTransaction();
    $adapter->closeConnection();

    expect($adapter->getTransactionLevel())->toBe(0);
    expect($adapter->isTransaction())->toBeFalse();

    $adapter->beginTransaction();
    expect($adapter->getTransactionLevel())->toBe(1);
    $adapter->rollBack();

    expect((int) $adapter->fetchOne('SELECT 1'))->toBe(1);
});

it('leaves no connection open behind Mage::reset()', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    skipOnSqlite($adapter);
    $adapter->fetchOne('SELECT 1');
    $dbal = $adapter->getConnection();

    Mage::reset();

    expect($dbal->isConnected())->toBeFalse();
});

it('applies the session settings again when DBAL reopens a lost connection', function (): void {
    $core = Mage::getSingleton('core/resource')->getConnection('core_write');
    [$session, $pid, $kill] = match (true) {
        $core instanceof Maho\Db\Adapter\Pdo\Mysql => [
            'SELECT @@SESSION.sql_mode AS sql_mode, @@SESSION.time_zone AS time_zone, @@SESSION.collation_connection AS collation',
            'SELECT CONNECTION_ID()',
            'KILL %d',
        ],
        $core instanceof Maho\Db\Adapter\Pdo\Pgsql => [
            "SELECT current_setting('TimeZone') AS time_zone, current_setting('client_encoding') AS encoding,"
                . " current_setting('standard_conforming_strings') AS strings",
            'SELECT pg_backend_pid()',
            'SELECT pg_terminate_backend(%d, 5000)',
        ],
        default => $this->markTestSkipped('SQLite connections are never lost'),
    };

    $class = $core::class;
    $adapter = new $class($core->getConfig());
    $killer = new $class($core->getConfig());

    try {
        $before = $adapter->fetchRow($session);
        expect($before['time_zone'])->toBeIn(['+00:00', 'UTC']);

        $killer->raw_query(sprintf($kill, (int) $adapter->fetchOne($pid)));

        // The first query on the dead connection fails and DBAL drops it.
        expect(fn() => $adapter->fetchOne('SELECT 1'))->toThrow(Doctrine\DBAL\Exception\ConnectionLost::class);

        expect($adapter->fetchRow($session))->toBe($before);
    } finally {
        $adapter->closeConnection();
        $killer->closeConnection();
    }
});
