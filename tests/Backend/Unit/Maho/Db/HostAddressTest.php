<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Db
 */

declare(strict_types=1);

use Maho\Db\HostAddress;

it('reads the host, the port and the socket path', function (string $value, string $port, string $expectedHost, ?string $expectedPort, bool $isSocket): void {
    $address = HostAddress::parse($value, $port);

    expect($address->host)->toBe($expectedHost)
        ->and($address->port)->toBe($expectedPort)
        ->and($address->isSocket)->toBe($isSocket);
})->with([
    'host' => ['db.example.com', '', 'db.example.com', null, false],
    'host, port node' => ['db.example.com', '3307', 'db.example.com', '3307', false],
    'host:port' => ['127.0.0.1:3314', '', '127.0.0.1', '3314', false],
    'the port in the host wins over the port node' => ['db:3314', '3307', 'db', '3314', false],
    'an empty port in the host uses the port node' => ['db:', '3307', 'db', '3307', false],
    'IPv6' => ['::1', '', '::1', null, false],
    'IPv6, port node' => ['fd00::5', '3307', 'fd00::5', '3307', false],
    'IPv6 in brackets' => ['[fd00::5]', '', 'fd00::5', null, false],
    'IPv6 in brackets with a port' => ['[::1]:3314', '', '::1', '3314', false],
    'IPv6 with a zone' => ['[fe80::1%eth0]:3314', '', 'fe80::1%eth0', '3314', false],
    'a port that is not a number stays in the host' => ['db:abc', '', 'db:abc', null, false],
    'socket file' => ['/run/mysqld/mysqld.sock', '', '/run/mysqld/mysqld.sock', null, true],
    'socket directory, port node' => ['/run/postgresql', '5433', '/run/postgresql', '5433', true],
    'a PostgreSQL server list keeps every port' => ['db1,db2', '5432,5433', 'db1,db2', '5432,5433', false],
    'empty' => ['', '', '', null, false],
]);

it('uses the socket value for a host name, but not for a socket path in the host', function (): void {
    expect(HostAddress::parse('localhost', '', '/run/db.sock'))->host->toBe('/run/db.sock')->isSocket->toBeTrue()
        ->and(HostAddress::parse('/run/a.sock', '', '/run/b.sock'))->host->toBe('/run/a.sock');
});
