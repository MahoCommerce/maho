<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

$row = static fn(string $day, float $price, float $finalPrice): array => ['recorded_at' => "2026-{$day} 00:00:00", 'price' => $price, 'final_price' => $finalPrice];

it('adds the option prices to the price of the parent at each moment', function () use ($row): void {
    $rows = new Maho_PriceHistory_Model_Variant()->mergeRows(
        [$row('01-01', 100.0, 100.0), $row('03-01', 100.0, 80.0)],
        [[$row('01-01', 10.0, 10.0), $row('02-01', 30.0, 30.0)], [$row('01-01', 0.0, 0.0), $row('03-01', 5.0, 4.0)]],
    );

    expect($rows)->toBe([$row('01-01', 110.0, 110.0), $row('02-01', 130.0, 130.0), $row('03-01', 135.0, 114.0)]);
});

it('starts the history of a variant when its last option value appears', function () use ($row): void {
    $variant = new Maho_PriceHistory_Model_Variant();

    expect($variant->mergeRows([$row('01-01', 100.0, 100.0)], [[$row('02-01', 10.0, 10.0)]]))->toBe([$row('02-01', 110.0, 110.0)])
        ->and($variant->mergeRows([$row('01-01', 100.0, 100.0)], [[]]))->toBe([]);
});
