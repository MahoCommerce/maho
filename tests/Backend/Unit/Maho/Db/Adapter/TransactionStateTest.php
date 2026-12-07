<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\NoActiveTransaction;
use Maho\Db\Adapter\Pdo\Mysql;

class TransactionStateAdapter extends Mysql
{
    public function __construct(Connection $connection)
    {
        parent::__construct([]);
        $this->_connection = $connection;
    }

    #[\Override]
    protected function _connect(): void {}

    public function markRolledBack(): void
    {
        $this->_transactionRollbackCause = new RuntimeException('Transaction rolled back');
    }
}

it('refuses to commit an invalidated transaction and leaves the adapter ready for the next transaction', function (bool $alreadyRolledBack): void {
    $connection = $this->createMock(Connection::class);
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

    expect(fn() => $adapter->beginTransaction())->toThrow(RuntimeException::class)
        ->and(fn() => $adapter->query('SELECT 1'))->toThrow(RuntimeException::class)
        ->and(fn() => $adapter->commit())->toThrow(RuntimeException::class, 'The database rolled back the transaction before commit')
        ->and($adapter->getTransactionLevel())->toBe(0);

    $adapter->beginTransaction()->commit();
})->with([false, true]);

it('clears only the callbacks of an outer transaction that rolls back', function (): void {
    $connection = $this->createMock(Connection::class);
    $adapter = new TransactionStateAdapter($connection);
    $resource = new class ($adapter) extends Mage_Core_Model_Resource_Abstract {
        public function __construct(private readonly TransactionStateAdapter $adapter) {}

        #[\Override]
        protected function _construct(): void {}

        #[\Override]
        protected function _getReadAdapter(): TransactionStateAdapter
        {
            return $this->adapter;
        }

        #[\Override]
        protected function _getWriteAdapter(): TransactionStateAdapter
        {
            return $this->adapter;
        }
    };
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
