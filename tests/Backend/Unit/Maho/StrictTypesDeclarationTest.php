<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBackendTestCase;

/**
 * Tripwire for declare(strict_types=1) in each PHP file that Maho ships or tests with.
 * Rector adds the declaration only to a file that it can prove safe, so it cannot enforce it.
 * Only core modules are read, so a third-party module on a customer install cannot fail `composer test`.
 */

uses(MahoBackendTestCase::class);

it('declares strict types in each PHP file', function (): void {
    $base = Mage::getBaseDir();
    $files = [...glob("$base/*.php"), ...glob("$base/app/*.php"), ...glob("$base/public/*.php"), ...glob("$base/tests/*.php")];

    foreach (['app/code/core', 'lib', 'tests'] as $dir) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$base/$dir", FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
    }

    $offenders = [];
    foreach (array_unique($files) as $path) {
        if (preg_match('/^declare\(strict_types=1\);$/m', (string) file_get_contents($path)) !== 1) {
            $offenders[] = substr($path, strlen($base) + 1);
        }
    }

    sort($offenders);
    expect($offenders)->toBe([], "Add declare(strict_types=1) after the file docblock of these files:\n" . implode("\n", $offenders));
});
