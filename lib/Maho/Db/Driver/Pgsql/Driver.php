<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Db\Driver\Pgsql;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

final class Driver extends AbstractDriverMiddleware
{
    #[\Override]
    public function connect(#[\SensitiveParameter] array $params): Connection
    {
        $connection = parent::connect($params);

        $connection->exec("SET client_encoding = 'UTF8'");
        $connection->exec('SET standard_conforming_strings = on');
        $connection->exec("SET TIME ZONE 'UTC'");

        return $connection;
    }
}
