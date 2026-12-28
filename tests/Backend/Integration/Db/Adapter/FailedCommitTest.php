<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Doctrine\DBAL\Exception\DriverException;
use Maho\Db\Adapter\Pdo\Mysql;

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $this->adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    if ($this->adapter instanceof Mysql) {
        $this->markTestSkipped('MySQL checks a foreign key at once, so its COMMIT cannot fail on one.');
    }
    $this->adapter->query('DROP TABLE IF EXISTS test_commit_child');
    $this->adapter->query('DROP TABLE IF EXISTS test_commit_parent');
    $this->adapter->query('CREATE TABLE test_commit_parent (id INTEGER PRIMARY KEY)');
    $this->adapter->query(
        'CREATE TABLE test_commit_child (id INTEGER PRIMARY KEY, parent_id INTEGER '
        . 'REFERENCES test_commit_parent (id) DEFERRABLE INITIALLY DEFERRED)',
    );
});

afterEach(function (): void {
    if (!($this->adapter instanceof Mysql)) {
        while ($this->adapter->getTransactionLevel() > 0) {
            $this->adapter->rollBack();
        }
        $this->adapter->query('DROP TABLE IF EXISTS test_commit_child');
        $this->adapter->query('DROP TABLE IF EXISTS test_commit_parent');
    }
});

it('ends the transaction when the COMMIT fails', function (): void {
    $this->adapter->beginTransaction();
    $this->adapter->query('INSERT INTO test_commit_child (id, parent_id) VALUES (1, 999)');

    expect(fn() => $this->adapter->commit())->toThrow(DriverException::class);
    expect($this->adapter->getTransactionLevel())->toBe(0);
    expect($this->adapter->getConnection()->getNativeConnection()->inTransaction())->toBeFalse();
    expect((int) $this->adapter->fetchOne('SELECT COUNT(*) FROM test_commit_child'))->toBe(0);

    $this->adapter->beginTransaction();
    $this->adapter->query('INSERT INTO test_commit_parent (id) VALUES (1)');
    $this->adapter->query('INSERT INTO test_commit_child (id, parent_id) VALUES (1, 1)');
    $this->adapter->commit();
    expect((int) $this->adapter->fetchOne('SELECT COUNT(*) FROM test_commit_child'))->toBe(1);
});
