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

use Brick\Money\AllocationMode;
use Brick\Money\Currency;
use Brick\Money\Money;

final class Allocator
{
    /**
     * Split $total over $weights in proportion. The parts always add up to $total rounded to $precision.
     *
     * The method rounds $total half up to $precision first, the same as Mage_Core_Model_Store::roundPrice().
     * Each part gets its share rounded down. The units that are left go to the parts with the largest
     * fractions, and the order of $weights breaks a tie. The same input always gives the same parts.
     * A negative total gives negative parts. A total that rounds to zero gives zero parts.
     *
     * @template TKey of array-key
     * @param array<TKey, float|int> $weights Weights of zero or more, with a sum above zero.
     * @param int $precision The number of decimals of the currency.
     * @return array<TKey, float> The parts, with the keys and in the order of $weights.
     * @throws \InvalidArgumentException When a weight is negative or not finite, or when no weight is above zero.
     */
    public static function allocate(float $total, array $weights, int $precision): array
    {
        if ($precision < 0) {
            throw new \InvalidArgumentException('The precision must be zero or more.');
        }
        if (!is_finite($total)) {
            throw new \InvalidArgumentException('The total must be a finite number.');
        }
        foreach ($weights as $key => $weight) {
            if (!is_finite((float) $weight) || $weight < 0) {
                throw new \InvalidArgumentException("The weight of key \"{$key}\" must be a finite number of zero or more.");
            }
        }

        $scale = 10 ** $precision;
        // The second round() removes the float error of the multiplication, as in 1.01 * 100.
        $units = (int) round(round($total, $precision) * $scale);
        if ($units === 0) {
            return array_map(static fn(): float => 0.0, $weights);
        }
        if (array_sum($weights) <= 0) {
            throw new \InvalidArgumentException('At least one weight must be above zero.');
        }

        $currency = new Currency('XXX', null, 'Allocation', $precision);
        $parts = Money::ofMinor($units, $currency)->allocate(
            array_map(self::toDecimal(...), array_values($weights)),
            AllocationMode::FloorToLargestRemainder,
        );

        return array_combine(
            array_keys($weights),
            array_map(static fn(Money $part): float => $part->getMinorAmount()->toInt() / $scale, $parts),
        );
    }

    /**
     * Write $weight as a decimal string. A float gets the shortest string that gives the same float back.
     */
    private static function toDecimal(float|int $weight): string
    {
        return is_int($weight) ? (string) $weight : var_export($weight, true);
    }
}
