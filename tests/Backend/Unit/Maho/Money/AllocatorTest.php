<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Money\Allocator;

/**
 * @param array<array-key, float> $parts
 */
function allocatorSum(array $parts, int $precision): float
{
    return round(array_sum($parts), $precision);
}

it('gives the remainder to the largest fractional parts', function () {
    expect(Allocator::allocate(1.00, [2, 3, 1], 2))->toBe([0.33, 0.50, 0.17]);
});

it('breaks a tie by the order of the input', function () {
    expect(Allocator::allocate(1.00, [1, 1, 1], 2))->toBe([0.34, 0.33, 0.33])
        ->and(Allocator::allocate(0.02, ['c' => 1, 'a' => 1, 'b' => 1], 2))->toBe(['c' => 0.01, 'a' => 0.01, 'b' => 0.0]);
});

it('keeps the keys of the weights', function () {
    expect(Allocator::allocate(10.00, [17 => 1.5, 4 => 3.0, 'fee' => 0.5], 2))
        ->toBe([17 => 3.00, 4 => 6.00, 'fee' => 1.00]);
});

it('returns parts that add up to the total', function (float $total, array $weights, int $precision) {
    $parts = Allocator::allocate($total, $weights, $precision);

    expect(allocatorSum($parts, $precision))->toBe(round($total, $precision))
        ->and(array_keys($parts))->toBe(array_keys($weights));
})->with([
    'a discount over three items' => [0.10, [19.99, 5.01, 0.22], 2],
    'a small item with a 10% discount' => [0.02, [0.22], 2],
    'weights with four decimals' => [12.34, [1.2345, 6.789, 0.0001], 2],
    'a total with four decimals' => [10.0049, [1, 2], 2],
    'many equal weights' => [1.00, array_fill(0, 7, 1.0), 2],
    'no decimals' => [1000.0, [1, 1, 1], 0],
    'three decimals' => [1.000, [1, 1, 1], 3],
    'a large total' => [99999999.99, [3, 7, 11], 2],
    'float noise in a weight' => [0.30, [0.1 + 0.2, 0.3], 2],
]);

it('rounds the total half up before the split, as roundPrice() does', function () {
    expect(Allocator::allocate(1.005, [1], 2))->toBe([1.01])
        ->and(Allocator::allocate(10.0049, [1, 1], 2))->toBe([5.00, 5.00]);
});

it('allocates the absolute value of a negative total and restores the sign', function () {
    expect(Allocator::allocate(-1.00, [2, 3, 1], 2))->toBe([-0.33, -0.50, -0.17]);
});

it('gives nothing to a weight of zero', function () {
    expect(Allocator::allocate(1.00, [0, 1, 1, 0], 2))->toBe([0.0, 0.50, 0.50, 0.0])
        ->and(Allocator::allocate(0.01, [0, 1, 1], 2))->toBe([0.0, 0.01, 0.0]);
});

it('returns zero parts for a zero total, even when every weight is zero', function () {
    expect(Allocator::allocate(0.0, [0, 0], 2))->toBe([0.0, 0.0])
        ->and(Allocator::allocate(0.004, ['a' => 1], 2))->toBe(['a' => 0.0])
        ->and(Allocator::allocate(0.0, [], 2))->toBe([]);
});

it('refuses weights that cannot split a total', function (float $total, array $weights, int $precision) {
    Allocator::allocate($total, $weights, $precision);
})->with([
    'a negative weight' => [1.00, [1, -1], 2],
    'no weights' => [1.00, [], 2],
    'only zero weights' => [1.00, [0, 0.0], 2],
    'an infinite weight' => [1.00, [INF, 1], 2],
    'a weight that is not a number' => [1.00, [NAN], 2],
    'an infinite total' => [INF, [1], 2],
    'a negative precision' => [1.00, [1], -1],
])->throws(InvalidArgumentException::class);
