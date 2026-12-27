<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Money\Allocator;

it('gives the units that are left to the largest fractions', function (): void {
    expect(Allocator::allocate(1.00, [2, 3, 1]))->toBe([0.33, 0.50, 0.17]);
});

it('keeps the keys and their order, and the first key wins a tie', function (): void {
    expect(Allocator::allocate(0.02, [17 => 1, 4 => 1, 9 => 1]))->toBe([17 => 0.01, 4 => 0.01, 9 => 0.0]);
});

it('rounds the total half up and uses the precision that the caller gives', function (): void {
    expect(Allocator::allocate(1.005, [1]))->toBe([1.01])
        ->and(Allocator::allocate(1.0, [1, 1, 1], 3))->toBe([0.334, 0.333, 0.333])
        ->and(Allocator::allocate(1000.0, [1, 1, 1], 0))->toBe([334.0, 333.0, 333.0]);
});

it('reads float weights with no float error', function (): void {
    expect(Allocator::allocate(0.30, [0.1 + 0.2, 0.3]))->toBe([0.15, 0.15]);
});

it('gives negative parts for a negative total', function (): void {
    expect(Allocator::allocate(-1.00, [2, 3, 1]))->toBe([-0.33, -0.50, -0.17]);
});

it('splits a total over signed weights and keeps the key order', function (): void {
    expect(Allocator::allocate(3.0, ['b' => -1, 'a' => 2]))->toBe(['b' => -3.0, 'a' => 6.0])
        ->and(Allocator::allocate(-3.0, [2, -1]))->toBe([-6.0, 3.0])
        ->and(Allocator::allocate(1.0, ['x' => 1, 'y' => -1]))->toBe(['x' => 0.0, 'y' => 1.0]);
});

it('gives zero to a weight of zero, zero parts for a zero total, and no parts for no weights', function (): void {
    expect(Allocator::allocate(1.0, ['z' => 0, 'w' => 1]))->toBe(['z' => 0.0, 'w' => 1.0])
        ->and(Allocator::allocate(0.004, ['a' => 1]))->toBe(['a' => 0.0])
        ->and(Allocator::allocate(1.0, []))->toBe([]);
});

it('rounds a half cent up when the float sum misses it by noise', function (): void {
    expect(Allocator::round(0.95 + 1.045))->toBe(2.0)
        ->and(Allocator::round(8.05 * (1 - 1 / 1.2) + (5.00 * (1 - 1 / 1.2) - 0.83)))->toBe(1.35)
        ->and(Allocator::allocate(0.95 + 1.045, ['a' => 1]))->toBe(['a' => 2.0]);
});
