<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Db\Driver\Mysql;

use Doctrine\DBAL\Driver as DriverInterface;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Maho\Db\Adapter\Pdo\Mysql;

final class Driver extends AbstractDriverMiddleware
{
    public function __construct(DriverInterface $driver, private readonly ?string $sqlMode = null)
    {
        parent::__construct($driver);
    }

    #[\Override]
    public function connect(#[\SensitiveParameter] array $params): Connection
    {
        $connection = parent::connect($params);

        // Pin a strict baseline per connection, so behavior is deterministic
        // regardless of server or provider global defaults (issue #688). The
        // validation flags are exactly the MySQL 8+ factory default; stricter
        // or different flags were considered and deliberately excluded, see
        // PR #1123 before changing this list. The three zero-date/division
        // flags are deprecated as standalone flags; trim them here when a
        // MySQL release drops them.
        //
        // NO_AUTO_VALUE_ON_ZERO is the one addition on top of the factory
        // default: it makes an explicit 0 bound to an AUTO_INCREMENT column
        // store 0 (instead of triggering next-value generation), matching how
        // PostgreSQL and SQLite already behave, so insert semantics are
        // identical across all three engines. New-row inserts omit the PK (or
        // bind NULL) and still auto-generate as usual. Because it is now always
        // on, insertForce() no longer needs to toggle SQL_MODE; startSetup()
        // still lifts the two zero-date flags, and only those, see there.
        if ($this->sqlMode !== null) {
            // Escape hatch: a <sql_mode> node on the connection in local.xml
            // overrides the baseline verbatim (an empty value restores the
            // legacy fully-relaxed behavior).
            $sqlMode = $this->sqlMode;
        } else {
            $modes = [
                'STRICT_TRANS_TABLES',
                'NO_ZERO_IN_DATE',
                'NO_ZERO_DATE',
                'ERROR_FOR_DIVISION_BY_ZERO',
                'NO_ENGINE_SUBSTITUTION',
                'NO_AUTO_VALUE_ON_ZERO',
            ];
            if (!$this->getDatabasePlatform($connection) instanceof MariaDBPlatform) {
                // MariaDB is exempt from ONLY_FULL_GROUP_BY: its implementation lacks the
                // functional-dependency detection of MySQL/PostgreSQL (MDEV-11588), so it
                // would reject SQL-standard queries like SELECT t.* ... GROUP BY t.pk.
                array_unshift($modes, 'ONLY_FULL_GROUP_BY');
            }
            $sqlMode = implode(',', $modes);
        }
        $connection->exec('SET SQL_MODE=' . $connection->quote($sqlMode));

        // The DSN sets only the charset. The server then picks its own default
        // collation (utf8mb4_0900_ai_ci on MySQL 8), which differs from the tables.
        $session = "time_zone = '+00:00'";
        if (($params['charset'] ?? Mysql::DEFAULT_CHARSET) === Mysql::DEFAULT_CHARSET) {
            $session .= ', collation_connection = ' . $connection->quote(Mysql::DEFAULT_COLLATION);
        }
        $connection->exec('SET ' . $session);

        return $connection;
    }
}
