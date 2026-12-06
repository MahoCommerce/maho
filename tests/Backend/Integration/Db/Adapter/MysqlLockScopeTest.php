<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Maho\Db\Adapter\Pdo\Mysql;

uses(Tests\MahoBackendTestCase::class);

/**
 * GET_LOCK() names are global to the MySQL server. Two stores on one server must not share a lock,
 * so the adapter puts the name of the database in each lock name.
 */
beforeEach(function (): void {
    $this->adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    if (!$this->adapter instanceof Mysql) {
        $this->markTestSkipped('GET_LOCK() is MySQL only.');
    }
    $this->dbname = (string) $this->adapter->getConfig()['dbname'];
});

it('holds a lock in the name of the database, so a store on another database can take the same name', function (): void {
    $name = 'maho_lock_scope_test';
    expect($this->adapter->getLock($name))->toBeTrue();

    try {
        expect($this->adapter->fetchOne('SELECT IS_USED_LOCK(?)', [$this->dbname . '.' . $name]))->not->toBeNull()
            ->and($this->adapter->fetchOne('SELECT IS_USED_LOCK(?)', [$name]))->toBeNull()
            ->and($this->adapter->isLocked($name))->toBeTrue();
    } finally {
        $this->adapter->releaseLock($name);
    }

    expect($this->adapter->isLocked($name))->toBeFalse();
});

it('keeps a long lock name under the limit of 64 characters of MySQL', function (): void {
    $name = 'maho_lock_scope_test_' . str_repeat('x', 80);
    expect($this->adapter->getLock($name))->toBeTrue()
        ->and($this->adapter->isLocked($name))->toBeTrue()
        ->and($this->adapter->releaseLock($name))->toBeTrue()
        ->and($this->adapter->isLocked($name))->toBeFalse();
});
