<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Db
 */

declare(strict_types=1);

use Maho\Db\Adapter\Pdo\Pgsql;
use Maho\Db\Adapter\Pdo\Sqlite;
use Maho\Db\HostAddress;

uses(Tests\MahoBackendTestCase::class);

it('connects with the port in the host, which wins over the port value', function (): void {
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    if ($connection instanceof Sqlite) {
        $this->markTestSkipped('SQLite has no host.');
    }

    $config = $connection->getConfig();
    $address = HostAddress::parse((string) ($config['host'] ?? 'localhost'), (string) ($config['port'] ?? ''));
    if ($address->isSocket || !empty($config['unix_socket'])) {
        $this->markTestSkipped('A socket connection has no host and port.');
    }

    if ($connection instanceof Pgsql && $address->port === null && getenv('PGSERVICE')) {
        $this->markTestSkipped('The service file can set the port.');
    }

    $host = str_contains($address->host, ':') ? "[{$address->host}]" : $address->host;
    $port = $address->port ?? ($connection instanceof Pgsql ? (getenv('PGPORT') ?: '5432') : '3306');
    if (str_contains($address->host . $port, ',')) {
        $this->markTestSkipped('A server list has no single port.');
    }
    $class = $connection::class;
    $second = new $class(['host' => "{$host}:{$port}", 'port' => '1'] + $config);

    try {
        expect((int) $second->fetchOne('SELECT 1'))->toBe(1);
    } finally {
        $second->closeConnection();
    }
});
