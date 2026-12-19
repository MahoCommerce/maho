<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\ApiPlatform\Kernel;

uses(Tests\MahoBackendTestCase::class);

/**
 * Put a file in the prod container directory, so a flush finds a container to replace.
 */
function cacheFlushObserverOldContainer(): string
{
    $dir = Kernel::cacheRoot() . '/prod';
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    file_put_contents($dir . '/marker.php', '<?php');

    return $dir;
}

it('builds a new API container with its routes before it replaces the old one on a full cache flush', function (): void {
    $dir = cacheFlushObserverOldContainer();

    Mage::dispatchEvent('adminhtml_cache_flush_all');

    expect(is_file($dir . '/Maho_ApiPlatform_KernelProdContainer.php'))->toBeTrue()
        ->and(is_file($dir . '/url_matching_routes.php'))->toBeTrue()
        ->and(is_file($dir . '/marker.php'))->toBeFalse()
        ->and(glob(Kernel::cacheRoot() . '.new.*'))->toBe([]);
});

it('compiles a container that reads MAHO_GRAPHQL_INTROSPECTION when the API runs', function (): void {
    cacheFlushObserverOldContainer();

    Kernel::rebuildCache();

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Kernel::cacheRoot() . '/prod', FilesystemIterator::SKIP_DOTS));
    $readers = 0;
    foreach ($files as $file) {
        if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), "'bool:MAHO_GRAPHQL_INTROSPECTION'")) {
            $readers++;
        }
    }

    expect($readers)->toBeGreaterThan(0);
});

it('keeps the current API container when the new one fails to build', function (): void {
    $dir = cacheFlushObserverOldContainer();

    $cors = $_ENV['CORS_ALLOW_ORIGIN'] ?? null;
    $_ENV['CORS_ALLOW_ORIGIN'] = '{';
    try {
        Mage::dispatchEvent('adminhtml_cache_flush_all');
    } finally {
        if ($cors === null) {
            unset($_ENV['CORS_ALLOW_ORIGIN']);
        } else {
            $_ENV['CORS_ALLOW_ORIGIN'] = $cors;
        }
    }

    expect(is_file($dir . '/marker.php'))->toBeTrue()
        ->and(glob(Kernel::cacheRoot() . '.new.*'))->toBe([]);

    unlink($dir . '/marker.php');
});

it('builds no API container on a full cache flush when none was compiled', function (): void {
    if (is_dir(Kernel::cacheRoot())) {
        Maho\Io\File::rmdirRecursive(Kernel::cacheRoot());
    }

    Mage::dispatchEvent('adminhtml_cache_flush_all');

    expect(is_dir(Kernel::cacheRoot()))->toBeFalse();
});

it('keeps the compiled API Platform container until the API request that flushes ends', function (): void {
    $dir = cacheFlushObserverOldContainer();

    $activeRequests = new ReflectionProperty(Kernel::class, 'activeRequests');
    $activeRequests->setValue(null, 1);
    try {
        Mage::dispatchEvent('adminhtml_cache_flush_all');
    } finally {
        $activeRequests->setValue(null, 0);
    }

    expect(is_file($dir . '/marker.php'))->toBeTrue();

    // Without a container, the rebuild that waits for the end of this process does nothing
    Maho\Io\File::rmdirRecursive(Kernel::cacheRoot());
});
