<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Db\Driver\Mysql;

use Doctrine\DBAL\Driver as DriverInterface;
use Doctrine\DBAL\Driver\Middleware as MiddlewareInterface;

/**
 * Sets the session settings of Maho each time DBAL opens a MySQL or MariaDB connection.
 *
 * DBAL closes a connection that the server dropped, and opens a new one on the next query.
 * Only a driver sees every open, so the session settings cannot live in the adapter.
 */
final class Middleware implements MiddlewareInterface
{
    /**
     * @param ?string $sqlMode Replaces the default SQL mode when set
     */
    public function __construct(private readonly ?string $sqlMode = null) {}

    #[\Override]
    public function wrap(DriverInterface $driver): DriverInterface
    {
        return new Driver($driver, $this->sqlMode);
    }
}
