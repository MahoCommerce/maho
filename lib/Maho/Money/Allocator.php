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
    private const int NOISE_DECIMALS = 8;

    /**
     * Split $total over $weights by the largest remainder. The parts add up to $total rounded half up to $precision.
     *
     * The order of $weights breaks a tie. A negative total gives negative parts. No weights give no parts,
     * and a total that rounds to zero gives zero parts. With negative weights, the positive and the negative
     * weights each get their exact share of the total, then each share is split over its own weights.
     * When the weights add up to zero, the last weight gets the total.
     *
     * @template TKey of array-key
     * @param array<TKey, float|int> $weights
     * @return array<TKey, float> The parts, with the keys and in the order of $weights.
     */
    public static function allocate(float $total, array $weights, int $precision = 2): array
    {
        $parts = array_map(static fn(): float => 0.0, $weights);
        $total = self::round($total, $precision);
        if ($weights === [] || $total === 0.0) {
            return $parts;
        }
        $sum = (float) array_sum($weights);
        if (round($sum, self::NOISE_DECIMALS) === 0.0) {
            $parts[array_key_last($weights)] = $total;
            return $parts;
        }
        $positive = array_filter($weights, static fn(float|int $weight): bool => $weight > 0);
        $negative = array_map(abs(...), array_filter($weights, static fn(float|int $weight): bool => $weight < 0));
        if ($negative === []) {
            return array_replace($parts, self::split($total, $positive, $precision));
        }
        $positiveTotal = self::round($total * array_sum($positive) / $sum, $precision);
        return array_replace(
            $parts,
            self::split($positiveTotal, $positive, $precision),
            self::split(self::round($total - $positiveTotal, $precision), $negative, $precision),
        );
    }

    /**
     * Round $amount half up to $precision, after it cuts the float noise at 8 decimals.
     *
     * A sum of floats can miss a half cent by noise: 0.95 + 1.045 is 1.9949999999999999, and it rounds to 2.00 here.
     */
    public static function round(float $amount, int $precision = 2): float
    {
        return round(round($amount, self::NOISE_DECIMALS), $precision);
    }

    /**
     * @template TKey of array-key
     * @param array<TKey, float|int> $weights Weights above zero.
     * @return array<TKey, float>
     */
    private static function split(float $total, array $weights, int $precision): array
    {
        if ($weights === [] || $total === 0.0) {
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
}
