<?php

/**
 * Address of a database server, read from the <host> and <port> values of a connection.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Db
 */

declare(strict_types=1);

namespace Maho\Db;

final readonly class HostAddress
{
    private function __construct(
        public string $host,
        public ?string $port,
        public bool $isSocket,
    ) {}

    /**
     * Accepts "host", "host:port", "ipv6", "[ipv6]", "[ipv6]:port" and a socket path.
     * A port in $value wins over $port. A $socket (the <unix_socket> value) wins over a host name.
     */
    public static function parse(string $value, string $port = '', string $socket = ''): self
    {
        $isSocket = str_contains($value, '/');
        $host = $value;

        if (!$isSocket && $socket !== '') {
            return new self($socket, $port !== '' ? $port : null, true);
        }

        // An IPv6 address without brackets has two colons or more, and holds no port.
        if (!$isSocket && preg_match('/^(?|\[([^\]]+)\](?::(\d*))?|([^:]*):(\d*))$/', $value, $matches) === 1) {
            $host = $matches[1];
            $port = ($matches[2] ?? '') !== '' ? $matches[2] : $port;
        }

        return new self($host, $port !== '' ? $port : null, $isSocket);
    }
}
