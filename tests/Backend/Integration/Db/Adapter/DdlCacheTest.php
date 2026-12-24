<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Db\Adapter\AbstractPdoAdapter;
use Maho\Db\Adapter\AdapterInterface;
use Maho\Db\Ddl\Table;

uses(Tests\MahoBackendTestCase::class);

/**
 * The adapter keeps the description of a table in the cache for the next requests, and in memory for the rest of the
 * request.
 */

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
            ->addColumn('code', Table::TYPE_TEXT, 32, [], 'Code')
            ->addIndex('IDX_DDL_CACHE_TEST_CODE', ['code'])
            ->setComment('DDL cache test'),
    );
});

afterEach(function (): void {
    $this->adapter->allowDdlCache();
    $this->adapter->dropTable(DDL_CACHE_TABLE);
    $this->cacheProperty->setValue($this->adapter, $this->appCache);
    $this->adapter->resetDdlCache(DDL_CACHE_TABLE);
});

it('asks the cache once per request for the', function (Closure $read): void {
    $first = $read($this->adapter);
    ddlCacheNextRequest($this->adapter, $this->store);

    $answers = [$read($this->adapter), $read($this->adapter), $read($this->adapter)];

    expect($answers)->toBe([$first, $first, $first])
        ->and($first)->not->toBeEmpty()
        ->and($this->store->loads)->toHaveCount(1);
})->with([
    'columns' => [static fn(AdapterInterface $adapter): array => $adapter->describeTable(DDL_CACHE_TABLE)],
    'indexes' => [static fn(AdapterInterface $adapter): array => $adapter->getIndexList(DDL_CACHE_TABLE)],
]);

it('asks the cache once per request for the empty foreign key list of a table', function (): void {
    expect($this->adapter->getForeignKeys(DDL_CACHE_TABLE))->toBe([]);
    ddlCacheNextRequest($this->adapter, $this->store);

    expect($this->adapter->getForeignKeys(DDL_CACHE_TABLE))->toBe([])
        ->and($this->adapter->getForeignKeys(DDL_CACHE_TABLE))->toBe([])
        ->and($this->store->loads)->toHaveCount(1);
});

it('reads the table again after a change of the table', function (): void {
    expect(array_keys($this->adapter->describeTable(DDL_CACHE_TABLE)))->toBe(['id', 'code']);
    ddlCacheNextRequest($this->adapter, $this->store);
    $this->adapter->describeTable(DDL_CACHE_TABLE);

    $this->adapter->addColumn(DDL_CACHE_TABLE, 'label', ['type' => Table::TYPE_TEXT, 'length' => 64, 'comment' => 'Label']);

    expect(array_keys($this->adapter->describeTable(DDL_CACHE_TABLE)))->toBe(['id', 'code', 'label']);
    ddlCacheNextRequest($this->adapter, $this->store);
    expect(array_keys($this->adapter->describeTable(DDL_CACHE_TABLE)))->toBe(['id', 'code', 'label']);
});

it('reads the table again after a reset of the cache', function (?string $table): void {
    $columns = $this->adapter->describeTable(DDL_CACHE_TABLE);
    ddlCacheNextRequest($this->adapter, $this->store);
    $this->adapter->describeTable(DDL_CACHE_TABLE);
    $this->adapter->resetDdlCache($table);

    expect($this->store->data)->toBe([])
        ->and($this->adapter->describeTable(DDL_CACHE_TABLE))->toBe($columns)
        ->and($this->store->loads)->toHaveCount(2)
        ->and($this->store->data)->toHaveCount(1);
})->with([
    'of the table' => [DDL_CACHE_TABLE],
    'of all tables' => [null],
]);

it('keeps the descriptions of two tables apart', function (): void {
    $columns = array_keys($this->adapter->describeTable(DDL_CACHE_TABLE));
    $other = Mage::getSingleton('core/resource')->getTableName('core/flag');
    $otherColumns = array_keys($this->adapter->describeTable($other));
    ddlCacheNextRequest($this->adapter, $this->store);

    foreach ([1, 2] as $_) {
        expect(array_keys($this->adapter->describeTable(DDL_CACHE_TABLE)))->toBe($columns)
            ->and(array_keys($this->adapter->describeTable($other)))->toBe($otherColumns);
    }
    expect($this->store->loads)->toHaveCount(2)
        ->and($otherColumns)->not->toBe($columns);
});

it('does not use the cache when the DDL cache is off', function (): void {
    $this->adapter->describeTable(DDL_CACHE_TABLE);
    ddlCacheNextRequest($this->adapter, $this->store);
    $this->store->data = array_map(static fn(): array => ['wrong' => []], $this->store->data);

    $this->adapter->disallowDdlCache();

    expect(array_keys($this->adapter->describeTable(DDL_CACHE_TABLE)))->toBe(['id', 'code'])
        ->and($this->store->loads)->toBe([]);
});
