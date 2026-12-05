<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The year range of the date custom options went from the configuration into the min and max attributes as it was.
 */
it('reads each year of the range as a number', function (?string $range, int $start, int $end): void {
    $type = $this->createPartialMock(Mage_Catalog_Model_Product_Option_Type_Date::class, ['getConfigData']);
    $type->method('getConfigData')->willReturn($range);

    expect($type->getYearStart())->toBe($start)
        ->and($type->getYearEnd())->toBe($end);
})->with([
    'both years' => ['1990,2030', 1990, 2030],
    'markup after a year' => ['1990"><script>alert(1)</script>,2030" onfocus="alert(1)', 1990, 2030],
    'no end' => ['1990,', 1990, (int) date('Y')],
    'not a year' => ['abc,xyz', (int) date('Y'), (int) date('Y')],
    'not set' => [null, (int) date('Y'), (int) date('Y')],
]);
