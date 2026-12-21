<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * @return array{recorded_at: string, price: float, final_price: float}
 */
function priceHistoryRow(string $recordedAt, float $price, float $finalPrice): array
{
    return ['recorded_at' => $recordedAt, 'price' => $price, 'final_price' => $finalPrice];
}

beforeEach(function () {
    $this->calculator = new Maho_PriceHistory_Model_Calculator();
});

it('crosses out the price that was in effect for the whole period before the reduction', function () {
    $result = $this->calculator->calculate([
        priceHistoryRow('2026-01-01 00:00:00', 100.0, 100.0),
        priceHistoryRow('2026-03-01 08:00:00', 100.0, 80.0),
    ], 30, false);

    expect($result['lowest_price'])->toBe(100.0)
        ->and($result['reference_price'])->toBe(100.0)
        ->and($result['discount_percent'])->toBe(20)
        ->and($result['coverage_complete'])->toBeTrue()
        ->and($result['is_noncompliant'])->toBeFalse()
        ->and($result['reduction_started_at'])->toBe('2026-03-01 08:00:00');
});

it('counts the row in effect when the period starts, even when it started before the period', function () {
    $result = $this->calculator->calculate([
        priceHistoryRow('2026-01-01 00:00:00', 100.0, 70.0),
        priceHistoryRow('2026-02-20 00:00:00', 100.0, 100.0),
        priceHistoryRow('2026-03-01 00:00:00', 100.0, 80.0),
    ], 30, false);

    expect($result['lowest_price'])->toBe(70.0)
        ->and($result['reference_price'])->toBeNull()
        ->and($result['discount_percent'])->toBeNull()
        ->and($result['is_noncompliant'])->toBeTrue();
});

it('ignores a row that ended before the period started', function () {
    $result = $this->calculator->calculate([
        priceHistoryRow('2025-12-01 00:00:00', 100.0, 50.0),
        priceHistoryRow('2026-01-01 00:00:00', 100.0, 100.0),
        priceHistoryRow('2026-03-01 00:00:00', 100.0, 80.0),
    ], 30, false);

    expect($result['lowest_price'])->toBe(100.0)
        ->and($result['reference_price'])->toBe(100.0);
});

it('announces no reduction when the regular price went up before the sale', function () {
    $result = $this->calculator->calculate([
        priceHistoryRow('2026-01-01 00:00:00', 100.0, 100.0),
        priceHistoryRow('2026-02-20 00:00:00', 120.0, 120.0),
        priceHistoryRow('2026-03-01 00:00:00', 120.0, 100.0),
    ], 30, false);

    expect($result['lowest_price'])->toBe(100.0)
        ->and($result['reference_price'])->toBeNull()
        ->and($result['is_noncompliant'])->toBeTrue();
});

it('crosses out the price of the last step of a progressive reduction', function () {
    $result = $this->calculator->calculate([
        priceHistoryRow('2026-01-01 00:00:00', 100.0, 100.0),
        priceHistoryRow('2026-02-20 00:00:00', 100.0, 90.0),
        priceHistoryRow('2026-03-01 00:00:00', 100.0, 80.0),
    ], 30, false);

    expect($result['reference_price'])->toBe(90.0)
        ->and($result['discount_percent'])->toBe(11)
        ->and($result['is_noncompliant'])->toBeTrue();
});

it('announces no reduction when the final price equals the lowest price', function () {
    $result = $this->calculator->calculate([
        priceHistoryRow('2026-01-01 00:00:00', 100.0, 80.0),
        priceHistoryRow('2026-02-20 00:00:00', 100.0, 100.0),
        priceHistoryRow('2026-03-01 00:00:00', 100.0, 80.0),
    ], 30, false);

    expect($result['lowest_price'])->toBe(80.0)
        ->and($result['reference_price'])->toBeNull();
});

it('announces no reduction when the page shows none', function () {
    $result = $this->calculator->calculate([
        priceHistoryRow('2026-01-01 00:00:00', 100.0, 100.0),
        priceHistoryRow('2026-03-01 00:00:00', 80.0, 80.0),
    ], 30, false);

    expect($result['lowest_price'])->toBe(100.0)
        ->and($result['reference_price'])->toBeNull()
        ->and($result['is_noncompliant'])->toBeFalse();
});

it('hides a reduction when the history does not cover the period', function () {
    $rows = [
        priceHistoryRow('2026-02-20 00:00:00', 100.0, 100.0),
        priceHistoryRow('2026-03-01 00:00:00', 100.0, 80.0),
    ];

    $hidden = $this->calculator->calculate($rows, 30, false);
    $known = $this->calculator->calculate($rows, 30, true);

    expect($hidden['coverage_complete'])->toBeFalse()
        ->and($hidden['lowest_price'])->toBe(100.0)
        ->and($hidden['reference_price'])->toBeNull()
        ->and($known['reference_price'])->toBe(100.0)
        ->and($known['discount_percent'])->toBe(20);
});

it('announces no reduction from the first row alone', function () {
    $result = $this->calculator->calculate([priceHistoryRow('2026-03-01 00:00:00', 100.0, 80.0)], 30, true);

    expect($result['lowest_price'])->toBeNull()
        ->and($result['reference_price'])->toBeNull()
        ->and($result['coverage_complete'])->toBeFalse()
        ->and($result['is_noncompliant'])->toBeFalse();
});

it('measures the period in UTC, so a change of the clocks moves no edge', function () {
    // Europe moves its clocks on 29 March 2026. The period still starts exactly 30 x 24 hours earlier.
    $rows = [
        priceHistoryRow('2026-02-27 00:59:00', 100.0, 70.0),
        priceHistoryRow('2026-02-27 01:00:00', 100.0, 100.0),
        priceHistoryRow('2026-03-29 01:00:00', 100.0, 80.0),
    ];
    expect($this->calculator->calculate($rows, 30, false)['lowest_price'])->toBe(100.0);

    $rows[1]['recorded_at'] = '2026-02-27 01:00:01';
    expect($this->calculator->calculate($rows, 30, false)['lowest_price'])->toBe(70.0);
});

it('uses the period of the rule', function () {
    $rows = [
        priceHistoryRow('2026-01-01 00:00:00', 100.0, 70.0),
        priceHistoryRow('2026-02-20 00:00:00', 100.0, 100.0),
        priceHistoryRow('2026-03-01 00:00:00', 100.0, 80.0),
    ];

    expect($this->calculator->calculate($rows, 7, false)['reference_price'])->toBe(100.0)
        ->and($this->calculator->calculate($rows, 60, false)['reference_price'])->toBeNull();
});

it('keeps the reduction when only the regular price changes, but not when the reduction starts later', function () {
    $regularPriceRaised = $this->calculator->calculate([
        priceHistoryRow('2026-01-01 00:00:00', 100.0, 100.0),
        priceHistoryRow('2026-03-01 00:00:00', 100.0, 80.0),
        priceHistoryRow('2026-03-10 00:00:00', 110.0, 80.0),
    ], 30, false);
    $reductionAnnouncedLater = $this->calculator->calculate([
        priceHistoryRow('2026-01-01 00:00:00', 90.0, 90.0),
        priceHistoryRow('2026-01-10 00:00:00', 80.0, 80.0),
        priceHistoryRow('2026-03-10 00:00:00', 100.0, 80.0),
    ], 30, false);

    expect($regularPriceRaised['reference_price'])->toBe(100.0)
        ->and($regularPriceRaised['reduction_started_at'])->toBe('2026-03-01 00:00:00')
        ->and($reductionAnnouncedLater['reference_price'])->toBeNull()
        ->and($reductionAnnouncedLater['reduction_started_at'])->toBe('2026-03-10 00:00:00');
});
