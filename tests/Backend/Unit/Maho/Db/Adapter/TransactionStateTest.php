<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\AbstractException;
use Doctrine\DBAL\Exception\ConnectionLost;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\DBAL\Exception\NoActiveTransaction;
use Doctrine\DBAL\Result;
use Maho\Db\Adapter\AdapterInterface;
use Maho\Db\Adapter\Pdo\Mysql;
use Maho\Db\Adapter\Pdo\Pgsql;
use Maho\Db\Adapter\Pdo\Sqlite;
use Maho\Db\Select;

class TransactionStateAdapter extends Mysql
{
    public function __construct(Connection $connection)
    {
        parent::__construct([]);
        $this->_connection = $connection;
    }

    #[\Override]
    protected function _connect(): void {}

    public function useConnection(Connection $connection): void
    {
        $this->_connection = $connection;
    }

    public function markRolledBack(): void
    {
        $this->_transactionRollbackCause = new RuntimeException('Transaction rolled back');
    }

    public function rollsBackOnTimeout(): bool
    {
        return $this->_rollsBackOnTimeout();
    }
}

it('preserves a query preparation error before SQL and binds are normalized', function (string $adapterClass): void {
    $adapter = new $adapterClass([]);
    $select = $this->createMock(Select::class);
    $select->expects($this->once())->method('__toString')->willThrowException(new RuntimeException('Query preparation failed'));

    expect(fn() => $adapter->query($select, 1))->toThrow(RuntimeException::class, 'Query preparation failed');
})->with([Mysql::class, Pgsql::class, Sqlite::class]);

it('reads whether the database rolls back a transaction on timeout', function (int|string $setting, bool $expected): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('fetchOne')->willReturn($setting);
    expect(new TransactionStateAdapter($connection)->rollsBackOnTimeout())->toBe($expected);
})->with([[0, false], ['OFF', false], [1, true], ['ON', true]]);

it('refuses to commit an invalidated transaction and leaves the adapter ready for the next transaction', function (bool $alreadyRolledBack): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $connection->expects($this->exactly(2))->method('beginTransaction');
    $rollback = $connection->expects($this->once())->method('rollBack');
    if ($alreadyRolledBack) {
        $rollback->willThrowException(NoActiveTransaction::new());
    }
    $connection->expects($this->once())->method('commit');
    $connection->expects($this->never())->method('executeQuery');
    $adapter = new TransactionStateAdapter($connection);

    $adapter->beginTransaction();
    $adapter->markRolledBack();

    expect(fn(): TransactionStateAdapter => $adapter->beginTransaction())->toThrow(RuntimeException::class)
        ->and(fn(): \Maho\Db\Statement\Pdo\Mysql => $adapter->query('SELECT 1'))->toThrow(RuntimeException::class)
        ->and(fn(): Connection => $adapter->getConnection())->toThrow(RuntimeException::class)
        ->and(fn(): TransactionStateAdapter => $adapter->commit())->toThrow(RuntimeException::class, 'The database rolled back the transaction before commit')
        ->and($adapter->getTransactionLevel())->toBe(0);

    $adapter->beginTransaction()->commit();
})->with([false, true]);

it('retains the caller transaction levels after a PostgreSQL driver error', function (): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $error = new DriverException(new class ('Driver failure') extends AbstractException {}, null);
    $connection->expects($this->once())->method('executeQuery')->willThrowException($error);
    $connection->expects($this->exactly(2))->method('rollBack')->willReturnCallback(static function (): void {});
    $connection->expects($this->never())->method('transactional');
    $adapter = new class ($connection) extends Pgsql {
        public function __construct(Connection $connection)
        {
            parent::__construct([]);
            $this->_connection = $connection;
        }

        #[\Override]
        protected function _connect(): void {}
    };

    $adapter->beginTransaction()->beginTransaction();
    expect(fn() => $adapter->query('SELECT 1'))->toThrow(DriverException::class)
        ->and($adapter->getTransactionLevel())->toBe(2)
        ->and(fn() => $adapter->getConnection())->toThrow(RuntimeException::class)
        ->and(fn() => $adapter->renameTablesBatch([['oldName' => 'a', 'newName' => 'b']]))->toThrow(RuntimeException::class);
    $adapter->rollBack()->rollBack();
    expect($adapter->getTransactionLevel())->toBe(0);
});

it('keeps the PostgreSQL transaction after a bind error that PDO raises itself', function (): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $error = new DriverException(new class ('Invalid parameter number', 'HY093') extends AbstractException {}, null);
    $connection->expects($this->once())->method('executeQuery')->willThrowException($error);
    $connection->expects($this->never())->method('rollBack');
    $connection->expects($this->once())->method('commit');
    $adapter = new class ($connection) extends Pgsql {
        public function __construct(Connection $connection)
        {
            parent::__construct([]);
            $this->_connection = $connection;
        }

        #[\Override]
        protected function _connect(): void {}
    };

    $adapter->beginTransaction();
    expect(fn() => $adapter->query('SELECT CAST(? AS INTEGER)', [1, 2]))->toThrow(DriverException::class);
    $adapter->commit();
    expect($adapter->getTransactionLevel())->toBe(0);
});

function transactionStateResource(AdapterInterface $adapter): Mage_Core_Model_Resource_Abstract
{
    return new class ($adapter) extends Mage_Core_Model_Resource_Abstract {
        public function __construct(private readonly AdapterInterface $adapter) {}

        #[\Override]
        protected function _construct(): void {}

        #[\Override]
        protected function _getReadAdapter(): AdapterInterface
        {
            return $this->adapter;
        }

        #[\Override]
        protected function _getWriteAdapter(): AdapterInterface
        {
            return $this->adapter;
        }
    };
}

it('clears only the callbacks of an outer transaction that rolls back', function (): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $adapter = new TransactionStateAdapter($connection);
    $resource = transactionStateResource($adapter);
    $callbacks = [];
    $adapter->beginTransaction();
    $resource->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'first';
    });
    $adapter->commit();

    $adapter->beginTransaction();
    $resource->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'second';
    });
    $adapter->rollBack();

    $resource->beginTransaction()->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'third';
    })->commit();

    expect($callbacks)->toBe(['first', 'third']);
});

it('keeps resource callbacks compatible with adapters implementing only AdapterInterface', function (): void {
    $adapter = $this->createMock(AdapterInterface::class);
    $adapter->method('getTransactionLevel')->willReturn(0);
    $resource = transactionStateResource($adapter);
    $callbacks = [];
    $resource->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'committed';
    })->commit();
    $resource->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'discarded';
    })->rollBack();
    $resource->commit();
    expect($callbacks)->toBe(['committed']);
});

it('marks the transaction as rolled back after a lock wait timeout only when the server rolls back on timeout', function (string $setting, bool $rolledBack): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $connection->method('executeQuery')->willThrowException(
        new LockWaitTimeoutException(new class ('Lock wait timeout') extends AbstractException {}, null),
    );
    $connection->method('fetchOne')->willReturn($setting);
    $connection->expects($rolledBack ? $this->never() : $this->once())->method('commit');
    $adapter = new TransactionStateAdapter($connection);

    $adapter->beginTransaction();
    expect(fn(): \Maho\Db\Statement\Pdo\Mysql => $adapter->query('UPDATE t SET a = 1'))->toThrow(LockWaitTimeoutException::class);
    if ($rolledBack) {
        expect(fn(): TransactionStateAdapter => $adapter->commit())->toThrow(RuntimeException::class, 'The database rolled back the transaction before commit');
    } else {
        $adapter->commit();
    }
    expect($adapter->getTransactionLevel())->toBe(0);
})->with([['1', true], ['0', false]]);

it('never runs the commit callbacks of a transaction that a deadlock rolled back', function (): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $connection->method('executeQuery')->willThrowException(
        new DeadlockException(new class ('Deadlock') extends AbstractException {}, null),
    );
    $connection->expects($this->once())->method('commit');
    $adapter = new TransactionStateAdapter($connection);
    $resource = transactionStateResource($adapter);
    $callbacks = [];

    $resource->beginTransaction();
    $resource->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'lost';
    });
    expect(fn(): \Maho\Db\Statement\Pdo\Mysql => $adapter->query('UPDATE t SET a = 1'))->toThrow(DeadlockException::class)
        ->and(fn(): Mage_Core_Model_Resource_Abstract => $resource->commit())->toThrow(RuntimeException::class);

    $resource->beginTransaction()->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'next';
    })->commit();

    expect($callbacks)->toBe(['next']);
});

it('ends the transaction when the COMMIT fails', function (): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $connection->expects($this->exactly(2))->method('beginTransaction');
    $connection->method('commit')->willThrowException(
        new DeadlockException(new class ('Deadlock at commit') extends AbstractException {}, null),
    );
    $pdo = $this->createMock(PDO::class);
    $pdo->method('inTransaction')->willReturn(true);
    $pdo->expects($this->once())->method('rollBack');
    $connection->method('getNativeConnection')->willReturn($pdo);
    $adapter = new TransactionStateAdapter($connection);
    $resource = transactionStateResource($adapter);
    $callbacks = [];

    $resource->beginTransaction()->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'lost';
    });
    expect(fn(): Mage_Core_Model_Resource_Abstract => $resource->commit())->toThrow(DeadlockException::class)
        ->and($adapter->getTransactionLevel())->toBe(0);

    $adapter->beginTransaction();
    expect($adapter->getTransactionLevel())->toBe(1)
        ->and($callbacks)->toBe([]);
    $adapter->rollBack();
});

it('runs the commit callbacks when the outer transaction commits through the adapter', function (): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $adapter = new TransactionStateAdapter($connection);
    $resource = transactionStateResource($adapter);
    $callbacks = [];

    $adapter->beginTransaction();
    $resource->beginTransaction()->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'saved';
    })->commit();
    expect($callbacks)->toBe([]);

    $adapter->commit();
    expect($callbacks)->toBe(['saved']);
});

it('runs a commit callback at once when no transaction is open', function (): void {
    $adapter = new TransactionStateAdapter($this->createMock(Connection::class));
    $callbacks = [];

    transactionStateResource($adapter)->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'now';
    });

    expect($callbacks)->toBe(['now']);
});

it('ends the transaction when the ROLLBACK fails', function (): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $connection->expects($this->once())->method('rollBack')->willThrowException(
        new DriverException(new class ('Server failure') extends AbstractException {}, null),
    );
    $connection->expects($this->once())->method('close');
    $adapter = new TransactionStateAdapter($connection);
    $callbacks = [];

    $adapter->beginTransaction();
    $adapter->addCommitCallback(function () use (&$callbacks): void {
        $callbacks[] = 'lost';
    });
    $adapter->rollBack();
    expect($adapter->getTransactionLevel())->toBe(0);

    $newConnection = $this->createMock(Connection::class);
    $newConnection->method('isTransactionActive')->willReturn(true);
    $newConnection->expects($this->once())->method('commit');
    $adapter->useConnection($newConnection);
    $adapter->beginTransaction()->commit();
    expect($callbacks)->toBe([]);
});

it('starts the setup again on the connection that replaces a lost one', function (string $lostAt): void {
    $active = true;
    $lose = function () use (&$active): never {
        $active = false;
        throw new ConnectionLost(new class ('MySQL server has gone away') extends AbstractException {}, null);
    };
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturnCallback(function () use (&$active): bool {
        return $active;
    });
    $connection->method('executeQuery')->willReturnCallback(
        fn(string $sql): Result => $sql === 'SELECT 1' ? $lose() : $this->createStub(Result::class),
    );
    if ($lostAt === 'rollback') {
        $connection->method('rollBack')->willReturnCallback($lose);
    }
    if ($lostAt === 'commit') {
        $connection->method('commit')->willReturnCallback($lose);
    }
    $adapter = new TransactionStateAdapter($connection);

    $adapter->startSetup();
    $adapter->beginTransaction();
    if ($lostAt === 'query') {
        expect(fn(): \Maho\Db\Statement\Pdo\Mysql => $adapter->query('SELECT 1'))->toThrow(ConnectionLost::class);
    }
    if ($lostAt === 'commit') {
        expect(fn(): TransactionStateAdapter => $adapter->commit())->toThrow(ConnectionLost::class);
    } else {
        $adapter->rollBack();
    }

    $queries = [];
    $newConnection = $this->createMock(Connection::class);
    $newConnection->method('executeQuery')->willReturnCallback(function (string $sql) use (&$queries): Result {
        $queries[] = $sql;
        return $this->createStub(Result::class);
    });
    $adapter->useConnection($newConnection);
    $adapter->startSetup();

    expect($queries)->toContain('SELECT @@SESSION.sql_mode');
})->with(['query', 'rollback', 'commit']);

it('reports a rollback that finds no transaction and leaves the adapter ready for the next one', function (): void {
    $connection = $this->createMock(Connection::class);
    $connection->method('isTransactionActive')->willReturn(true);
    $connection->method('rollBack')->willThrowException(new PDOException('There is no active transaction'));
    $connection->expects($this->never())->method('close');
    $adapter = new TransactionStateAdapter($connection);

    $adapter->beginTransaction();
    expect(fn(): TransactionStateAdapter => $adapter->rollBack())->toThrow(PDOException::class)
        ->and($adapter->getTransactionLevel())->toBe(0);
});
