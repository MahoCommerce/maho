<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\DriverException;
use Maho\Db\Adapter\Pdo\Mysql;

uses(Tests\MahoBackendTestCase::class);

beforeEach(function () {
    $this->adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    if (!($this->adapter instanceof Mysql)) {
        $this->markTestSkipped('MySQL-only test: the server error codes are MySQL and MariaDB codes.');
    }
});

afterEach(function () {
    if ($this->adapter instanceof Mysql) {
        while ($this->adapter->getTransactionLevel() > 0) {
            $this->adapter->rollBack();
        }
        $this->adapter->query('DROP PROCEDURE IF EXISTS test_raise_error');
        $this->adapter->releaseLock('test_implicit_rollback');
    }
});

it('keeps transaction levels until the caller rolls back', function (int $errorCode, string $sqlState, string $exception) {
    // SIGNAL gives the same server error on each run, with no second connection that races.
    $this->adapter->query('DROP PROCEDURE IF EXISTS test_raise_error');
    $this->adapter->query(
        "CREATE PROCEDURE test_raise_error() SIGNAL SQLSTATE '{$sqlState}' SET MYSQL_ERRNO = {$errorCode}",
    );

    $this->adapter->beginTransaction();
    $this->adapter->beginTransaction();

    expect(fn() => $this->adapter->query('CALL test_raise_error()'))->toThrow($exception);
    expect($this->adapter->getTransactionLevel())->toBe(2);
    $this->adapter->rollBack();
    expect($this->adapter->getTransactionLevel())->toBe(1);
    $this->adapter->rollBack();
    expect($this->adapter->getTransactionLevel())->toBe(0);
    expect($this->adapter->getConnection()->isTransactionActive())->toBeFalse();
})->with([
    'deadlock' => [1213, '40001', DeadlockException::class],
    // DBAL 4.5 maps 1020 to no specific exception class.
    'MariaDB snapshot isolation conflict' => [1020, 'HY000', DriverException::class],
]);

it('keeps the transaction usable after a lock wait timeout', function () {
    // With innodb_rollback_on_timeout=OFF (the default), the server rolls back only the statement.
    if (!in_array($this->adapter->fetchOne('SELECT @@GLOBAL.innodb_rollback_on_timeout'), [0, '0', 'OFF'], true)) {
        $this->markTestSkipped('The server runs with innodb_rollback_on_timeout=ON.');
    }
    $this->adapter->query('DROP PROCEDURE IF EXISTS test_raise_error');
    $this->adapter->query("CREATE PROCEDURE test_raise_error() SIGNAL SQLSTATE 'HY000' SET MYSQL_ERRNO = 1205");

    $this->adapter->beginTransaction();
    $this->adapter->beginTransaction();

    expect(fn() => $this->adapter->query('CALL test_raise_error()'))->toThrow(Exception::class);
    expect($this->adapter->getTransactionLevel())->toBe(2);
    expect((int) $this->adapter->fetchOne('SELECT 1'))->toBe(1);
});

it('refuses the outer commit after a deadlock, then works again', function () {
    // SIGNAL does not roll back the server transaction. The adapter reacts to the error code only.
    $this->adapter->query('DROP PROCEDURE IF EXISTS test_raise_error');
    $this->adapter->query("CREATE PROCEDURE test_raise_error() SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213");

    $this->adapter->beginTransaction();
    $this->adapter->beginTransaction();

    expect(fn() => $this->adapter->query('CALL test_raise_error()'))->toThrow(DeadlockException::class);
    expect(fn() => $this->adapter->fetchOne('SELECT 1'))->toThrow(RuntimeException::class);

    $this->adapter->commit();
    expect($this->adapter->getTransactionLevel())->toBe(1);
    expect(fn() => $this->adapter->commit())
        ->toThrow(RuntimeException::class, 'The database rolled back the transaction before commit');

    expect($this->adapter->getTransactionLevel())->toBe(0);
    expect($this->adapter->getConnection()->isTransactionActive())->toBeFalse();
    expect((int) $this->adapter->fetchOne('SELECT 1'))->toBe(1);
});

it('releases a named lock after a deadlock', function () {
    $this->adapter->query('DROP PROCEDURE IF EXISTS test_raise_error');
    $this->adapter->query("CREATE PROCEDURE test_raise_error() SIGNAL SQLSTATE '40001' SET MYSQL_ERRNO = 1213");

    expect($this->adapter->getLock('test_implicit_rollback'))->toBeTrue();
    $this->adapter->beginTransaction();

    expect(fn() => $this->adapter->query('CALL test_raise_error()'))->toThrow(DeadlockException::class);
    expect($this->adapter->releaseLock('test_implicit_rollback'))->toBeTrue();

    $this->adapter->rollBack();
    expect($this->adapter->isLocked('test_implicit_rollback'))->toBeFalse();
});
