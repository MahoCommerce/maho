<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Db\Adapter\Pdo\Mysql;
use Maho\Db\Adapter\Pdo\Sqlite;

uses(Tests\MahoBackendTestCase::class);

beforeEach(function () {
    $this->observer = Mage::getSingleton('core/resource')->getConnection('core_write');
    if ($this->observer instanceof Sqlite) {
        $this->markTestSkipped('SQLite has no server connection to lose.');
    }
    $this->observer->query('DROP TABLE IF EXISTS test_lost_connection');
    $this->observer->query('CREATE TABLE test_lost_connection (value VARCHAR(20) NOT NULL)');

    // The test closes the connection of its own adapter, never the shared one.
    $this->adapter = new ($this->observer::class)($this->observer->getConfig());

    $this->loseConnection = function (): void {
        [$idSql, $killSql, $countSql] = $this->observer instanceof Mysql
            ? ['SELECT CONNECTION_ID()', 'KILL %d', 'SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE ID = %d']
            : ['SELECT pg_backend_pid()', 'SELECT pg_terminate_backend(%d)', 'SELECT COUNT(*) FROM pg_stat_activity WHERE pid = %d'];
        $id = (int) $this->adapter->fetchOne($idSql);
        $this->observer->query(sprintf($killSql, $id));
        for ($i = 0; $i < 100 && (int) $this->observer->fetchOne(sprintf($countSql, $id)) > 0; $i++) {
            usleep(50000);
        }
    };
    $this->savedValues = fn(): array => $this->observer->fetchCol('SELECT value FROM test_lost_connection');
});

afterEach(function () {
    if (isset($this->adapter)) {
        $this->adapter->closeConnection();
        $this->observer->query('DROP TABLE IF EXISTS test_lost_connection');
    }
});

it('refuses the later writes of a transaction whose connection is lost', function () {
    $this->adapter->beginTransaction();
    $this->adapter->beginTransaction();
    $this->adapter->insert('test_lost_connection', ['value' => 'first']);
    ($this->loseConnection)();

    expect(fn() => $this->adapter->query('SELECT 1'))->toThrow(Exception::class);
    expect(fn() => $this->adapter->insert('test_lost_connection', ['value' => 'second']))->toThrow(Exception::class);
    expect($this->adapter->getTransactionLevel())->toBe(2);

    $this->adapter->rollBack()->rollBack();
    expect($this->adapter->getTransactionLevel())->toBe(0);
    expect(($this->savedValues)())->toBe([]);
});

it('refuses the later writes when releaseLock() finds the lost connection', function () {
    $this->adapter->beginTransaction();
    ($this->loseConnection)();

    expect(fn() => $this->adapter->releaseLock('test_lost_connection'))->toThrow(Exception::class);
    expect(fn() => $this->adapter->insert('test_lost_connection', ['value' => 'second']))->toThrow(Exception::class);

    $this->adapter->rollBack();
    expect(($this->savedValues)())->toBe([]);
});

it('starts a real transaction after a rollback on a lost connection', function () {
    $this->adapter->beginTransaction();
    $this->adapter->insert('test_lost_connection', ['value' => 'first']);
    ($this->loseConnection)();

    $this->adapter->rollBack();
    expect($this->adapter->getTransactionLevel())->toBe(0);

    $this->adapter->beginTransaction();
    $this->adapter->insert('test_lost_connection', ['value' => 'second']);
    $this->adapter->rollBack();
    expect(($this->savedValues)())->toBe([]);

    $this->adapter->beginTransaction();
    $this->adapter->insert('test_lost_connection', ['value' => 'third']);
    $this->adapter->commit();
    expect(($this->savedValues)())->toBe(['third']);
});

it('refuses to commit a transaction whose connection is lost', function () {
    $this->adapter->beginTransaction();
    $this->adapter->insert('test_lost_connection', ['value' => 'first']);
    ($this->loseConnection)();

    expect(fn() => $this->adapter->commit())->toThrow(Exception::class);
    expect($this->adapter->getTransactionLevel())->toBe(0);
    expect(($this->savedValues)())->toBe([]);
});
