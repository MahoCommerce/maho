<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/*
 * A PATCH changes a record. A PUT erases each field that the client leaves out, so a resource has a PUT only when its
 * body is always complete: a list or a single value.
 */
it('gives no resource both a PATCH and a PUT', function (): void {
    $files = glob(Mage::getBaseDir() . '/app/code/core/*/*/Api/*.php');
    $both = array_filter($files, static function (string $file): bool {
        $source = (string) file_get_contents($file);
        return str_contains($source, 'new Patch(') && str_contains($source, 'new Put(');
    });

    expect(count($files))->toBeGreaterThan(50)
        ->and(array_map(basename(...), array_values($both)))->toBe([]);
});
