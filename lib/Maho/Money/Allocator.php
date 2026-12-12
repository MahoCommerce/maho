<?php

/**
 * Split an amount of money into parts that add up to the amount.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho
 */

declare(strict_types=1);

namespace Maho\Money;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\AllocationMode;
use Brick\Money\Currency;
use Brick\Money\Money;

final class Allocator
{
    /**
     * Split $total over $weights by the largest remainder. The parts add up to $total rounded half up to $precision.
     *
     * The order of $weights breaks a tie. A negative total gives negative parts. No weights give no parts,
     * and a total that rounds to zero gives zero parts.
     *
     * @template TKey of array-key
     * @param array<TKey, float|int> $weights Weights of zero or more, with a sum above zero when the total is not zero.
     * @return array<TKey, float> The parts, with the keys and in the order of $weights.
     */
    public static function allocate(float $total, array $weights, int $precision = 2): array
    {
        if ($weights === [] || round($total, $precision) === 0.0) {
            return array_map(static fn(): float => 0.0, $weights);
        }
        // brick needs a currency only for the precision. XXX is the ISO 4217 code for "no currency".
        $currency = new Currency('XXX', null, 'Allocation', $precision);
        $parts = Money::of(BigDecimal::fromFloatShortest($total), $currency, roundingMode: RoundingMode::HalfUp)->allocate(
            array_map(BigDecimal::fromFloatShortest(...), $weights),
            AllocationMode::FloorToLargestRemainder,
        );

        return array_combine(array_keys($weights), array_map(static fn(Money $part): float => $part->getAmount()->toFloat(), $parts));
    }

    /**
     * Round each of $amounts up or down to $precision, so that the rounded amounts add up to their sum rounded half up.
     *
     * The amounts can have any sign. Each amount gets its value rounded down, then the units that are left go to the
     * amounts with the largest fractions. The order of $amounts breaks a tie.
     *
     * @template TKey of array-key
     * @param array<TKey, float> $amounts
     * @return array<TKey, float> The rounded amounts, with the keys and in the order of $amounts.
     */
    public static function round(array $amounts, int $precision = 2): array
    {
        $units = [];
        $fractions = [];
        $sum = BigDecimal::zero();
        foreach ($amounts as $key => $amount) {
            $minor = BigDecimal::fromFloatShortest($amount)->withPointMovedRight($precision);
            $floor = $minor->toScale(0, RoundingMode::Floor);
            $units[$key] = $floor->toInt();
            $fractions[$key] = $minor->minus($floor);
            $sum = $sum->plus($minor);
        }
        uasort($fractions, static fn(BigDecimal $a, BigDecimal $b): int => $b->compareTo($a));
        $left = $sum->toScale(0, RoundingMode::HalfUp)->toInt() - array_sum($units);
        foreach (array_slice(array_keys($fractions), 0, $left) as $key) {
            $units[$key]++;
        }

        return array_map(static fn(int $unit): float => BigDecimal::of($unit)->withPointMovedLeft($precision)->toFloat(), $units);
    }
}
