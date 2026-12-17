<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Db\Driver\Sqlite;

use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

final class Driver extends AbstractDriverMiddleware
{
    #[\Override]
    public function connect(#[\SensitiveParameter] array $params): Connection
    {
        $connection = parent::connect($params);

        $connection->exec('PRAGMA foreign_keys = ON');
        $connection->exec('PRAGMA journal_mode = WAL');
        $connection->exec('PRAGMA cache_size = -64000');
        $connection->exec('PRAGMA synchronous = NORMAL');
        $connection->exec('PRAGMA mmap_size = 268435456');
        $connection->exec('PRAGMA temp_store = MEMORY');

        // SQLite refuses DDL in a transaction, and a new connection is outside one. So getLock() never needs DDL.
        $connection->exec('CREATE TABLE IF NOT EXISTS core_advisory_lock (lock_key TEXT PRIMARY KEY, expire_time INTEGER NOT NULL)');
        // Former name. No module declares this table, so the Renamer cannot see it.
        $connection->exec('DROP TABLE IF EXISTS maho_advisory_locks');

        $pdo = $connection->getNativeConnection();
        assert($pdo instanceof \Pdo\Sqlite);
        $pdo->createFunction('REGEXP', self::regexp(...), 2);
        $pdo->createFunction('GREATEST', self::greatest(...), -1);
        $pdo->createFunction('LEAST', self::least(...), -1);

        return new Connection($connection);
    }

    /**
     * Match $value against $pattern without case, as MySQL REGEXP does.
     */
    private static function regexp(float|int|string|null $pattern, float|int|string|null $value): ?int
    {
        if ($pattern === null || $value === null) {
            return null;
        }
        return (int) @preg_match('/' . str_replace('/', '\\/', (string) $pattern) . '/i', (string) $value);
    }

    /**
     * Return the largest argument that is not null, as GREATEST() does on PostgreSQL.
     */
    private static function greatest(float|int|string|null ...$args): float|int|string|null
    {
        $args = array_filter($args, fn(float|int|string|null $v): bool => $v !== null);
        return $args === [] ? null : max($args);
    }

    /**
     * Return the smallest argument that is not null, as LEAST() does on PostgreSQL.
     */
    private static function least(float|int|string|null ...$args): float|int|string|null
    {
        $args = array_filter($args, fn(float|int|string|null $v): bool => $v !== null);
        return $args === [] ? null : min($args);
    }
}
