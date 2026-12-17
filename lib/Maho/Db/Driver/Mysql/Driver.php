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

        if ($this->sqlMode !== null) {
            $sqlMode = $this->sqlMode;
        } else {
            // The MySQL 8 default flags plus NO_AUTO_VALUE_ON_ZERO, which stores an explicit 0 in an
            // AUTO_INCREMENT column as PostgreSQL and SQLite do. Read PR #1123 before you change the list.
            $modes = [
                'STRICT_TRANS_TABLES',
                'NO_ZERO_IN_DATE',
                'NO_ZERO_DATE',
                'ERROR_FOR_DIVISION_BY_ZERO',
                'NO_ENGINE_SUBSTITUTION',
                'NO_AUTO_VALUE_ON_ZERO',
            ];
            // MariaDB cannot detect functional dependencies (MDEV-11588), so it rejects SELECT t.* ... GROUP BY t.pk.
            if (!$this->getDatabasePlatform($connection) instanceof MariaDBPlatform) {
                array_unshift($modes, 'ONLY_FULL_GROUP_BY');
            }
            $sqlMode = implode(',', $modes);
        }
        $connection->exec('SET SQL_MODE=' . $connection->quote($sqlMode));

        // The DSN sets only the charset, and the default collation of the server differs from the tables.
        $session = "time_zone = '+00:00'";
        if (($params['charset'] ?? Mysql::DEFAULT_CHARSET) === Mysql::DEFAULT_CHARSET) {
            $session .= ', collation_connection = ' . $connection->quote(Mysql::DEFAULT_COLLATION);
        }
        $connection->exec('SET ' . $session);

        return $connection;
    }
}
