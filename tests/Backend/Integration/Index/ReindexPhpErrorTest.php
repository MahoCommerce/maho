<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

class ReindexPhpErrorIndexer extends Mage_Catalog_Model_Product_Indexer_Price
{
    public bool $opensTransaction = false;

    #[\Override]
    public function reindexAll(): void
    {
        if ($this->opensTransaction) {
            Mage::getSingleton('core/resource')->getConnection('core_write')->beginTransaction()->beginTransaction();
        }
        throw new TypeError('reindex failed');
    }

    #[\Override]
    public function reindexEntity(int|array $entityIds): self
    {
        throw new TypeError('reindex failed');
    }
}

class ReindexPhpErrorProcess extends Mage_Index_Model_Process
{
    public ?string $statusAtUnlock = null;

    #[\Override]
    public function unlock(): static
    {
        $this->statusAtUnlock = reindexPhpErrorProcess()->getStatus();
        return parent::unlock();
    }
}

class ReindexPhpErrorResource extends Mage_Index_Model_Resource_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product_index_price', 'entity_id');
    }

    #[\Override]
    public function insertFromTable(string $sourceTable, string $destTable, bool $readToIndex = true): Mage_Index_Model_Resource_Abstract
    {
        throw new TypeError('copy failed');
    }

    public function replaceData(): void
    {
        $this->_replaceData();
    }
}

function reindexPhpErrorProcess(): Mage_Index_Model_Process
{
    /** @var Mage_Index_Model_Process $process */
    $process = Mage::getModel('index/process')->load('catalog_product_price', 'indexer_code');
    return $process;
}

function reindexPhpErrorPriceRows(): int
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    return (int) $adapter->fetchOne(
        $adapter->select()->from($resource->getTableName('catalog/product_index_price'), [new Maho\Db\Expr('COUNT(*)')]),
    );
}

beforeEach(function (): void {
    $this->process = reindexPhpErrorProcess();
    $this->status = $this->process->getStatus();
    // With this status, reindexAll() calls the indexer even when the index has unprocessed events
    $this->process->setStatus(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX);
    $this->indexer = new ReindexPhpErrorIndexer();
    new ReflectionProperty($this->process, '_indexer')->setValue($this->process, $this->indexer);
});

afterEach(function (): void {
    $this->process->unlock();
    $this->process->getResource()->updateStatus($this->process, $this->status);
});

it('marks the index as "Reindex required" and releases its lock when the indexer throws a PHP error', function (): void {
    expect(fn() => $this->process->reindexAll())->toThrow(TypeError::class, 'reindex failed');

    expect(reindexPhpErrorProcess()->getStatus())->toBe(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX)
        ->and($this->process->isLocked())->toBeFalse();
});

it('closes the transaction that an indexer left open, so that the new status is stored', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $level = $adapter->getTransactionLevel();
    $this->indexer->opensTransaction = true;

    try {
        expect(fn() => $this->process->reindexAll())->toThrow(TypeError::class, 'reindex failed');
        expect($adapter->getTransactionLevel())->toBe($level);
    } finally {
        while ($adapter->getTransactionLevel() > $level) {
            $adapter->rollBack();
        }
    }

    expect(reindexPhpErrorProcess()->getStatus())->toBe(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX)
        ->and($this->process->isLocked())->toBeFalse();
});

it('stores the new status before it releases the lock', function (): void {
    $process = new ReindexPhpErrorProcess()->load($this->process->getId());
    $process->setStatus(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX);
    new ReflectionProperty(Mage_Index_Model_Process::class, '_indexer')->setValue($process, $this->indexer);

    expect(fn(): ReindexPhpErrorProcess => $process->reindexAll())->toThrow(TypeError::class, 'reindex failed');

    expect($process->statusAtUnlock)->toBe(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX)
        ->and($process->isLocked())->toBeFalse();
});

it('releases the lock when a reindex of single entities throws a PHP error', function (): void {
    expect(fn() => $this->process->reindexEntity([1]))->toThrow(TypeError::class, 'reindex failed');

    expect($this->process->isLocked())->toBeFalse();
});

it('rolls back the transaction of a resource indexer that throws a PHP error', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $rows = reindexPhpErrorPriceRows();
    $level = $adapter->getTransactionLevel();

    try {
        expect(fn() => new ReindexPhpErrorResource()->replaceData())->toThrow(TypeError::class, 'copy failed');
        expect($adapter->getTransactionLevel())->toBe($level)
            ->and(reindexPhpErrorPriceRows())->toBe($rows);
    } finally {
        while ($adapter->getTransactionLevel() > $level) {
            $adapter->rollBack();
        }
    }
});
