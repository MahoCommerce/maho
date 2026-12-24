<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Db\Adapter\AbstractPdoAdapter;
use Maho\Db\Adapter\AdapterInterface;
use Maho\Db\Adapter\Pdo\Mysql;
use Maho\Db\Ddl\Table;

uses(Tests\MahoBackendTestCase::class);

/**
 * A cache that lives in memory and records the IDs that it is asked for
 */
final class DdlCacheTestStore extends Mage_Core_Model_Cache
{
    /** @var array<string, mixed> */
    public array $data = [];

    /** @var list<string> */
    public array $loads = [];

    #[\Override]
    public function load(string $id): mixed
    {
        $this->loads[] = $id;
        return $this->data[$id] ?? false;
    }

    #[\Override]
    public function save(mixed $data, string $id, array $tags = [], ?int $lifeTime = null): bool
    {
        $this->data[$id] = $data;
        return true;
    }

    #[\Override]
    public function remove(string $id): bool
    {
        unset($this->data[$id]);
        return true;
    }

    #[\Override]
    public function clean(array|string $tags = []): bool
    {
        $this->data = [];
        return true;
    }
}

const DDL_CACHE_TABLE = 'ddl_cache_test';

/**
 * Forget what the adapter holds in memory, as the end of a request does
 */
function ddlCacheNextRequest(AdapterInterface $adapter, DdlCacheTestStore $store): void
{
    (new ReflectionProperty(AbstractPdoAdapter::class, '_ddlCache'))->setValue($adapter, []);
    $store->loads = [];
}

beforeEach(function (): void {
    $this->adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->cacheProperty = new ReflectionProperty(AbstractPdoAdapter::class, '_cacheAdapter');
    $this->appCache = $this->cacheProperty->getValue($this->adapter);
    $this->store = new DdlCacheTestStore();
    $this->adapter->setCacheAdapter($this->store);
    $this->adapter->dropTable(DDL_CACHE_TABLE);
    $this->adapter->createTable(
        $this->adapter->newTable(DDL_CACHE_TABLE)
            ->addColumn('id', Table::TYPE_INTEGER, null, ['identity' => true, 'nullable' => false, 'primary' => true], 'ID')
            ->setComment('DDL cache test'),
    );
});

afterEach(function (): void {
    $this->adapter->dropTable(DDL_CACHE_TABLE);
    $this->cacheProperty->setValue($this->adapter, $this->appCache);
    $this->adapter->resetDdlCache(DDL_CACHE_TABLE);
});

it('asks the cache once per request for the', function (Closure $read): void {
    $first = $read($this->adapter);
    ddlCacheNextRequest($this->adapter, $this->store);

    expect([$read($this->adapter), $read($this->adapter), $read($this->adapter)])->toBe([$first, $first, $first])
        ->and($this->store->loads)->toHaveCount(1);
})->with([
    'columns' => [static fn(AdapterInterface $adapter): array => $adapter->describeTable(DDL_CACHE_TABLE)],
    'indexes' => [static fn(AdapterInterface $adapter): array => $adapter->getIndexList(DDL_CACHE_TABLE)],
    'foreign keys, when the table has none' => [static fn(AdapterInterface $adapter): array => $adapter->getForeignKeys(DDL_CACHE_TABLE)],
]);

it('asks the cache once per request for the CREATE TABLE statement', function (): void {
    $first = $this->adapter->getCreateTable(DDL_CACHE_TABLE);
    ddlCacheNextRequest($this->adapter, $this->store);

    expect([$this->adapter->getCreateTable(DDL_CACHE_TABLE), $this->adapter->getCreateTable(DDL_CACHE_TABLE)])->toBe([$first, $first])
        ->and($this->store->loads)->toHaveCount(1);
})->skip(fn(): bool => !Mage::getSingleton('core/resource')->getConnection('core_write') instanceof Mysql, 'Only MySQL and MariaDB have this statement');

it('finds the columns that another connection saves after a first miss', function (): void {
    expect($this->adapter->loadDdlCache(DDL_CACHE_TABLE, Mysql::DDL_DESCRIBE))->toBeFalse();

    $other = clone $this->adapter;
    $columns = $other->describeTable(DDL_CACHE_TABLE);

    expect($this->adapter->loadDdlCache(DDL_CACHE_TABLE, Mysql::DDL_DESCRIBE))->toBe($columns);
});

it('reads the table again after', function (Closure $change, array $columns): void {
    $this->adapter->describeTable(DDL_CACHE_TABLE);
    ddlCacheNextRequest($this->adapter, $this->store);
    $this->adapter->describeTable(DDL_CACHE_TABLE);

    $change($this->adapter);

    expect($this->store->data)->toBe([])
        ->and(array_keys($this->adapter->describeTable(DDL_CACHE_TABLE)))->toBe($columns)
        ->and($this->store->loads)->toHaveCount(2);
})->with([
    'a new column' => [
        static fn(AdapterInterface $adapter) => $adapter
            ->addColumn(DDL_CACHE_TABLE, 'label', ['type' => Table::TYPE_TEXT, 'length' => 64, 'comment' => 'Label']),
        ['id', 'label'],
    ],
    'a reset for the table' => [static fn(AdapterInterface $adapter) => $adapter->resetDdlCache(DDL_CACHE_TABLE), ['id']],
    'a reset for all tables' => [static fn(AdapterInterface $adapter) => $adapter->resetDdlCache(), ['id']],
]);
