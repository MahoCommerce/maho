<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package MahoCLI
 */

declare(strict_types=1);

use MahoCLI\Commands\Install;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Run the database step of install --force in an empty folder.
 * The method reads local.xml below the current folder, so it must never run in the store folder.
 */
function runForceInstallInEmptyFolder(string $host, string $engine): void
{
    $previous = (string) getcwd();
    $folder = sys_get_temp_dir() . '/' . uniqid('maho-install-force-', true);
    mkdir($folder);

    try {
        // Stop here if the folder did not change: the next call can delete local.xml
        if (!chdir($folder) || file_exists(getcwd() . '/app/etc/local.xml')) {
            throw new RuntimeException('Cannot use an empty folder');
        }
        new ReflectionMethod(Install::class, 'handleForceInstall')
            ->invoke(new Install(), new BufferedOutput(), $host, 'maho', 'maho', 'maho', $engine);
    } finally {
        chdir($previous);
        rmdir($folder);
    }
}

it('connects to the PostgreSQL port that --db_host names', function (): void {
    expect(fn() => runForceInstallInEmptyFolder('127.0.0.1:1', 'pgsql'))
        ->toThrow(PDOException::class, 'server at "127.0.0.1", port 1 failed');
})->skip(!extension_loaded('pdo_pgsql'), 'pdo_pgsql is not installed');

it('connects to the MySQL socket that --db_host names', function (): void {
    expect(fn() => runForceInstallInEmptyFolder('/nonexistent/a.sock', 'mysql'))
        ->toThrow(PDOException::class, 'No such file or directory');
})->skip(!extension_loaded('pdo_mysql'), 'pdo_mysql is not installed');
