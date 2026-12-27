<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Doctrine\DBAL\Exception\DriverException;
use Maho\Db\Adapter\Pdo\Pgsql;

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $this->adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    if (!($this->adapter instanceof Pgsql)) {
        $this->markTestSkipped('PostgreSQL-only test: PostgreSQL ends the whole transaction after an error.');
    }
    $this->adapter->query('DROP TABLE IF EXISTS test_failed_transaction');
    $this->adapter->query('CREATE TABLE test_failed_transaction (id INTEGER NOT NULL PRIMARY KEY)');
});

afterEach(function (): void {
    if ($this->adapter instanceof Pgsql) {
        while ($this->adapter->getTransactionLevel() > 0) {
            $this->adapter->rollBack();
        }
        $this->adapter->releaseLock('test_failed_transaction');
        $this->adapter->query('DROP TABLE IF EXISTS test_failed_transaction');
    }
});

it('refuses to commit after an error ends the transaction', function (): void {
    $this->adapter->beginTransaction();
    $this->adapter->query('INSERT INTO test_failed_transaction (id) VALUES (1)');

    expect(fn() => $this->adapter->query('SELECT 1 FROM test_table_that_does_not_exist'))
        ->toThrow(DriverException::class);
    expect(fn() => $this->adapter->commit())
        ->toThrow(RuntimeException::class, 'The database rolled back the transaction before commit');

    expect($this->adapter->getTransactionLevel())->toBe(0);
    expect((int) $this->adapter->fetchOne('SELECT COUNT(*) FROM test_failed_transaction'))->toBe(0);
});

it('keeps the caller levels and works again after the caller rolls back', function (): void {
    $this->adapter->beginTransaction();
    $this->adapter->beginTransaction();
    $this->adapter->query('INSERT INTO test_failed_transaction (id) VALUES (1)');

    expect(fn() => $this->adapter->query('SELECT 1 FROM test_table_that_does_not_exist'))
        ->toThrow(DriverException::class);
    expect($this->adapter->getTransactionLevel())->toBe(2);

    $this->adapter->rollBack();
    expect($this->adapter->getTransactionLevel())->toBe(1);
    $this->adapter->rollBack();
    expect($this->adapter->getTransactionLevel())->toBe(0);

    $this->adapter->query('INSERT INTO test_failed_transaction (id) VALUES (2)');
    expect((int) $this->adapter->fetchOne('SELECT COUNT(*) FROM test_failed_transaction'))->toBe(1);
});

it('releases a named lock after an error ends the transaction', function (): void {
    expect($this->adapter->getLock('test_failed_transaction'))->toBeTrue();
    $this->adapter->beginTransaction();

    expect(fn() => $this->adapter->query('SELECT 1 FROM test_table_that_does_not_exist'))
        ->toThrow(DriverException::class);
    expect($this->adapter->releaseLock('test_failed_transaction'))->toBeTrue();

    $this->adapter->rollBack();
    expect($this->adapter->isLocked('test_failed_transaction'))->toBeFalse();
});
