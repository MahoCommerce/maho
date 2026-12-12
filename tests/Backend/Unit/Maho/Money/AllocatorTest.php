<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Money\Allocator;

it('gives the remainder to the largest fractional parts', function () {
    expect(Allocator::allocate(1.00, [2, 3, 1], 2))->toBe([0.33, 0.50, 0.17]);
});

it('keeps the item keys and breaks a tie by their order', function () {
    expect(Allocator::allocate(0.02, [17 => 1, 4 => 1, 9 => 1], 2))->toBe([17 => 0.01, 4 => 0.01, 9 => 0.0]);
});

it('rounds the total half up, as roundPrice() does', function () {
    expect(Allocator::allocate(1.005, [1], 2))->toBe([1.01])
        ->and(Allocator::allocate(10.0049, [1, 1], 2))->toBe([5.00, 5.00]);
});

it('reads float weights without float error', function () {
    expect(Allocator::allocate(0.30, [0.1 + 0.2, 0.3], 2))->toBe([0.15, 0.15])
        ->and(Allocator::allocate(1.00, [1.0E-5, 1], 2))->toBe([0.0, 1.0]);
});

it('uses the precision that the caller gives', function () {
    expect(Allocator::allocate(1000.0, [1, 1, 1], 0))->toBe([334.0, 333.0, 333.0])
        ->and(Allocator::allocate(1.0, [1, 1, 1], 3))->toBe([0.334, 0.333, 0.333]);
});

it('allocates the absolute value of a negative total and restores the sign', function () {
    expect(Allocator::allocate(-1.00, [2, 3, 1], 2))->toBe([-0.33, -0.50, -0.17]);
});

it('returns zero parts for a total that rounds to zero, even when every weight is zero', function () {
    expect(Allocator::allocate(0.0, [0, 0], 2))->toBe([0.0, 0.0])
        ->and(Allocator::allocate(0.004, ['a' => 1], 2))->toBe(['a' => 0.0]);
});

it('refuses weights that cannot split a total', function (float $total, array $weights) {
    Allocator::allocate($total, $weights, 2);
})->with([
    'a negative weight' => [1.00, [1, -1]],
    'only zero weights' => [1.00, [0, 0.0]],
    'an infinite weight' => [1.00, [INF, 1]],
    'an infinite total' => [INF, [1]],
])->throws(InvalidArgumentException::class);
