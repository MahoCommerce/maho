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
}
