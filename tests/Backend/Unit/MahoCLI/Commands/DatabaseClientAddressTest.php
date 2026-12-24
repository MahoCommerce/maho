<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

use Maho\Simplexml\Element;
use MahoCLI\Commands\DBConnect;
use MahoCLI\Commands\DBQuery;

/**
 * Run db:query or db:connect with a fake client on PATH, and return what the client received:
 * its arguments, then the content of its option file or password file.
 */
function runWithFakeDatabaseClient(string $class, string $engine, string $connection, #[\SensitiveParameter]
    string $password = 'secret'): string
{
    $directory = sys_get_temp_dir() . '/maho_dbclient_' . uniqid();
    mkdir($directory);
    $script = <<<'SH'
        #!/bin/sh
        {
            printf '%s\n' "$@"
            for argument in "$@"; do
                case "$argument" in --defaults-extra-file=*) cat "${argument#*=}" ;; esac
            done
            case "$0" in *psql) cat "$PGPASSFILE" ;; esac
        } > "$(dirname "$0")/received"
        SH;
    foreach (['mysql', 'psql'] as $binary) {
        file_put_contents("{$directory}/{$binary}", $script);
        chmod("{$directory}/{$binary}", 0755);
    }
    $path = (string) getenv('PATH');
    putenv("PATH={$directory}:{$path}");

    $method = match ([$class, $engine]) {
        [DBQuery::class, 'mysql'] => 'executeMysql',
        [DBQuery::class, 'pgsql'] => 'executePgsql',
        [DBConnect::class, 'mysql'] => 'connectMysql',
        [DBConnect::class, 'pgsql'] => 'connectPgsql',
    };
    $arguments = [new Element(
        "<connection>{$connection}<username>maho</username><password>{$password}</password><dbname>shop</dbname></connection>",
    )];
    if ($class === DBQuery::class) {
        $arguments[] = 'SELECT 1';
    }

    try {
        $exitCode = new ReflectionMethod($class, $method)->invoke(new $class(), ...$arguments);
        expect($exitCode)->toBe(0);

        return (string) file_get_contents("{$directory}/received");
    } finally {
        putenv("PATH={$path}");
        array_map(unlink(...), glob("{$directory}/*") ?: []);
        rmdir($directory);
    }
}

it('gives the MySQL client the address that the application uses', function (string $class, string $connection, string $expected): void {
    expect(runWithFakeDatabaseClient($class, 'mysql', $connection))
        ->toContain("\n{$expected}shop\n")
        ->toEndWith("[client]\nuser=\"maho\"\npassword=\"secret\"\n");
})->with([DBQuery::class, DBConnect::class])->with([
    'host' => ['<host>db</host>', "-h\ndb\n-P\n3306\n--protocol=tcp\n"],
    'host:port' => ['<host>127.0.0.1:3314</host>', "-h\n127.0.0.1\n-P\n3314\n--protocol=tcp\n"],
    'port node' => ['<host>127.0.0.1</host><port>3314</port>', "-h\n127.0.0.1\n-P\n3314\n--protocol=tcp\n"],
    'IPv6 with a port' => ['<host>[::1]:3314</host>', "-h\n::1\n-P\n3314\n--protocol=tcp\n"],
    'localhost ignores the port' => ['<host>localhost:3314</host>', "-h\nlocalhost\n--protocol=socket\n"],
    'socket' => ['<host>/run/mysqld/mysqld.sock</host>', "-h\nlocalhost\n--protocol=socket\n--socket=/run/mysqld/mysqld.sock\n"],
    'unix_socket node' => ['<host>localhost</host><unix_socket>/run/db.sock</unix_socket>', "-h\nlocalhost\n--protocol=socket\n--socket=/run/db.sock\n"],
]);

it('gives psql the address that the application uses, and a password for any address', function (string $class, string $connection, string $address): void {
    expect(runWithFakeDatabaseClient($class, 'pgsql', $connection))
        ->toStartWith("{$address}-U\nmaho\n-d\ndbname='shop' gssencmode='disable'\n")
        ->toEndWith("*:*:*:*:secret\n");
})->with([DBQuery::class, DBConnect::class])->with([
    'host without a port' => ['<host>db</host>', "-h\ndb\n"],
    'host:port' => ['<host>127.0.0.1:5433</host>', "-h\n127.0.0.1\n-p\n5433\n"],
    'port node' => ['<host>127.0.0.1</host><port>5433</port>', "-h\n127.0.0.1\n-p\n5433\n"],
    'IPv6 with a port' => ['<host>[::1]:5433</host>', "-h\n::1\n-p\n5433\n"],
    'socket directory' => ['<host>/run/postgresql</host><port>5433</port>', "-h\n/run/postgresql\n-p\n5433\n"],
]);

it('gives psql the sslmode of the connection', function (string $class): void {
    expect(runWithFakeDatabaseClient($class, 'pgsql', '<host>db</host><sslmode>verify-full</sslmode>'))
        ->toContain("-d\ndbname='shop' sslmode='verify-full' gssencmode='disable'\n");
})->with([DBQuery::class, DBConnect::class]);

it('keeps a colon and a backslash in the psql password', function (string $class): void {
    expect(runWithFakeDatabaseClient($class, 'pgsql', '<host>db</host>', 'pa:ss\\word'))
        ->toEndWith("*:*:*:*:pa\\:ss\\\\word\n");
})->with([DBQuery::class, DBConnect::class]);

it('keeps a quote and a backslash in the MySQL password', function (string $class): void {
    expect(runWithFakeDatabaseClient($class, 'mysql', '<host>db</host>', 'a\\sb"#c'))
        ->toContain('password="a\\\\sb\\"#c"' . "\n");
})->with([DBQuery::class, DBConnect::class]);
