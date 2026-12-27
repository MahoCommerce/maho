<?php

/**
 * How Applier::plan() reads the live tables: together in a few queries on MySQL, MariaDB and PostgreSQL, one by one when DBAL
 * cannot read an undeclared table. The plan is the same in both cases.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\Schema\ForeignKeyConstraint;
use Doctrine\DBAL\Schema\Index;
use Doctrine\DBAL\Schema\PrimaryKeyConstraint;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Maho\Db\Adapter\Pdo\Pgsql;
use Maho\Db\Adapter\Pdo\Sqlite;
use Maho\Db\Schema as MahoSchema;
use Maho\Db\Schema\Applier;
use Maho\Db\Schema\Collector;
use Psr\Log\AbstractLogger;

uses(Tests\MahoBackendTestCase::class);

const READS_PARENT_TABLE = 'applier_reads_parent';
const READS_CHILD_TABLE = 'applier_reads_child';
const READS_FORMER_TABLE = 'applier_reads_former';
const READS_LATTER_TABLE = 'applier_reads_latter';
const READS_UNKNOWN_TABLE = 'applier_reads_unknown_type';
const READS_CASE_TABLE = 'Applier_Reads_Case';
// Sorts after "public", so that a table taken from this schema by mistake replaces the correct one
const READS_OTHER_SCHEMA = 'zz_applier_reads_other';

/** The probe tables as they are in the database, or as a later version of a module declares them. */
function readsProbeSchema(bool $later): Schema
{
    $id = static fn(): Doctrine\DBAL\Schema\Column => MahoSchema::column('entity_id', Types::INTEGER, unsigned: true, autoincrement: true);
    $key = static fn(): PrimaryKeyConstraint => PrimaryKeyConstraint::editor()->setUnquotedColumnNames('entity_id')->create();

    $parent = Table::editor()
        ->setUnquotedName(READS_PARENT_TABLE)
        ->addColumn($id())
        ->addColumn(MahoSchema::column('code', Types::STRING, length: $later ? 64 : 32, default: '', comment: "Code of the parent's row"))
        ->addColumn(MahoSchema::column('price', Types::DECIMAL, precision: 12, scale: 4, notNull: false))
        ->addIndex(Index::editor()->setUnquotedColumnNames('code'))
        ->addPrimaryKeyConstraint($key())
        ->setComment('Parent');
    if ($later) {
        $parent->addColumn(MahoSchema::column('position', Types::SMALLINT, default: 0));
    } else {
        $parent->addIndex(Index::editor()->setUnquotedName('IDX_APPLIER_READS_DROPPED')->setUnquotedColumnNames('price')->create());
    }

    $child = Table::editor()
        ->setUnquotedName(READS_CHILD_TABLE)
        ->addColumn($id())
        ->addColumn(MahoSchema::column('parent_id', Types::INTEGER, unsigned: true))
        ->addColumn(MahoSchema::column('note', Types::TEXT, notNull: false))
        ->addPrimaryKeyConstraint($key())
        ->addForeignKeyConstraint(
            ForeignKeyConstraint::editor()
                ->setUnquotedName('FK_APPLIER_READS_CHILD')
                ->setUnquotedReferencingColumnNames('parent_id')
                ->setUnquotedReferencedTableName(READS_PARENT_TABLE)
                ->setUnquotedReferencedColumnNames('entity_id')
                ->create(),
        );

    $renamed = Table::editor()
        ->setUnquotedName($later ? READS_LATTER_TABLE : READS_FORMER_TABLE)
        ->addColumn($id())
        ->addColumn(MahoSchema::column($later ? 'email' : 'mail', Types::STRING, length: 255, notNull: false))
        ->addPrimaryKeyConstraint($key());
    if ($later) {
        $renamed->setOptions(MahoSchema::renamed(from: READS_FORMER_TABLE, columns: ['email' => 'mail']));
    }

    return Schema::editor()->setTables($parent->create(), $child->create(), $renamed->create())->create();
}

/** The number of queries that plan() makes for $target. */
function readsQueryCount(Doctrine\DBAL\Connection $live, Schema $target): int
{
    $queries = new class extends AbstractLogger {
        public int $count = 0;

        #[\Override]
        public function log($level, string|\Stringable $message, array $context = []): void
        {
            if (str_starts_with((string) $message, 'Executing')) {
                $this->count++;
            }
        }
    };
    $configuration = new Configuration();
    $configuration->setMiddlewares([new Middleware($queries)]);
    Applier::plan(DriverManager::getConnection($live->getParams(), $configuration), $target, '', false);

    return $queries->count;
}

beforeEach(function (): void {
    $this->adapter = Mage::getSingleton('core/resource')->getConnection('core_setup');
    $this->connection = $this->adapter->getConnection();
    $this->clean = function (): void {
        foreach ([READS_CHILD_TABLE, READS_PARENT_TABLE, READS_FORMER_TABLE, READS_LATTER_TABLE, READS_UNKNOWN_TABLE] as $table) {
            $this->adapter->dropTable($table);
        }
        if ($this->adapter instanceof Pgsql) {
            $this->connection->executeStatement('DROP SCHEMA IF EXISTS ' . READS_OTHER_SCHEMA . ' CASCADE');
            $this->connection->executeStatement('DROP TABLE IF EXISTS ' . READS_CASE_TABLE . ', "' . READS_CASE_TABLE . '"');
        }
    };
    ($this->clean)();
    Applier::execute($this->adapter, Applier::plan($this->connection, readsProbeSchema(false), '', false));

    // With this table, DBAL cannot read all the tables together, so plan() reads each declared table alone
    $this->addUnknownTable = function (): void {
        $this->connection->executeStatement('CREATE TABLE ' . READS_UNKNOWN_TABLE . ' (id INT NOT NULL, place POINT)');
        expect(fn() => $this->connection->createSchemaManager()->introspectTables())->toThrow(Doctrine\DBAL\Exception::class);
    };
    $this->skipOnSqlite = function (): void {
        if ($this->adapter instanceof Sqlite) {
            $this->markTestSkipped('plan() reads each table alone on SQLite.');
        }
    };
});

afterEach(function (): void {
    ($this->clean)();
});

it('reads all the declared tables in a few queries', function (): void {
    ($this->skipOnSqlite)();
    [$schema] = Collector::collect();

    expect(count($schema->getTables()))->toBeGreaterThan(300)
        ->and(readsQueryCount($this->connection, $schema))->toBeLessThan(30);
});

it('plans the same statements when DBAL cannot read an undeclared table', function (): void {
    ($this->skipOnSqlite)();
    $isPostgres = $this->adapter instanceof Pgsql;
    if ($isPostgres) {
        // DBAL still gives this index to the table in memory, because of the foreign key. plan() must add it again.
        [$index] = array_values($this->connection->createSchemaManager()->introspectTableIndexesByUnquotedName(READS_CHILD_TABLE));
        $this->connection->executeStatement('DROP INDEX ' . $index->getObjectName()->toString());
    }
    $together = Applier::plan($this->connection, readsProbeSchema(true));
    ($this->addUnknownTable)();

    $statements = strtolower(implode("\n", $together));
    expect(Applier::plan($this->connection, readsProbeSchema(true)))->toBe($together)
        ->and($statements)->toContain(READS_LATTER_TABLE, 'email', 'code', 'position', 'idx_applier_reads_dropped')
        ->and(str_contains($statements, READS_CHILD_TABLE))->toBe($isPostgres);
});

it('needs nothing more once the plan is applied', function (): void {
    Applier::execute($this->adapter, Applier::plan($this->connection, readsProbeSchema(true)));

    expect(Applier::plan($this->connection, readsProbeSchema(true)))->toBe([]);
});

it('does not take a table of another PostgreSQL schema for its own', function (): void {
    if (!$this->adapter instanceof Pgsql) {
        $this->markTestSkipped('Only PostgreSQL has schemas inside a database.');
    }
    $expected = Applier::plan($this->connection, readsProbeSchema(true));

    $this->connection->executeStatement('CREATE SCHEMA ' . READS_OTHER_SCHEMA);
    $this->connection->executeStatement('CREATE TABLE ' . READS_OTHER_SCHEMA . '.' . READS_PARENT_TABLE . ' (label TEXT)');
    $this->connection->executeStatement('CREATE INDEX idx_applier_reads_label ON ' . READS_OTHER_SCHEMA . '.' . READS_PARENT_TABLE . ' (label)');

    expect(Applier::plan($this->connection, readsProbeSchema(true)))->toBe($expected);
});

it('does not take the index of a PostgreSQL table whose name differs only by its case', function (): void {
    if (!$this->adapter instanceof Pgsql) {
        $this->markTestSkipped('Only PostgreSQL changes the case of a name without quotes.');
    }
    $declared = Schema::editor()->setTables(
        Table::editor()->setUnquotedName(READS_CASE_TABLE)->addColumn(MahoSchema::column('label', Types::STRING, length: 32))->create(),
    )->create();
    $this->connection->executeStatement('CREATE TABLE ' . READS_CASE_TABLE . ' (label VARCHAR(32) NOT NULL)');
    $this->connection->executeStatement('CREATE TABLE "' . READS_CASE_TABLE . '" (label VARCHAR(32) NOT NULL)');
    $this->connection->executeStatement('CREATE INDEX idx_applier_reads_case ON "' . READS_CASE_TABLE . '" (label)');

    expect(Applier::plan($this->connection, $declared, '', false))->toBe([]);
    ($this->addUnknownTable)();
    expect(Applier::plan($this->connection, $declared, '', false))->toBe([]);
});

it('reads no table when the database has none of the declared ones', function (): void {
    $queries = readsQueryCount($this->connection, Schema::editor()->setTables(
        Table::editor()->setUnquotedName(READS_LATTER_TABLE)->addColumn(MahoSchema::column('label', Types::STRING, length: 32))->create(),
    )->create());

    expect($queries)->toBeLessThan(10);
});
