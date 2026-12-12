<?php

/**
 * Round amounts that a calculation produces one at a time, so that the rounded amounts of each group add up.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho
 */

declare(strict_types=1);

namespace Maho\Money;

final class RoundingPlan
{
    /** @var array<string, list<float>> */
    private array $amounts = [];

    /** @var array<string, list<float>>|null */
    private ?array $parts = null;

    /** @var array<string, int> */
    private array $next = [];

    public function __construct(private readonly int $precision = 2) {}

    /**
     * Return $amount rounded as the next amount of $group.
     *
     * Before allocate(), record $amount and return it rounded alone. After allocate(), return the next part of
     * $group in the order of the first run.
     */
    public function round(string $group, float $amount): float
    {
        if ($this->parts === null) {
            $this->amounts[$group][] = $amount;
            return round($amount, $this->precision);
        }
        $index = $this->next[$group] = ($this->next[$group] ?? -1) + 1;
        return $this->parts[$group][$index] ?? round($amount, $this->precision);
    }

    /**
     * Round the amounts of each group with Allocator::round(), so that they add up to their rounded sum. Return true
     * when a part is not the amount rounded alone: then the caller must run its calculation again to use the parts.
     */
    public function allocate(): bool
    {
        $this->parts = [];
        $this->next = [];
        $changed = false;
        foreach ($this->amounts as $group => $amounts) {
            $this->parts[$group] = Allocator::round($amounts, $this->precision);
            foreach ($amounts as $index => $amount) {
                $changed = $changed || $this->parts[$group][$index] !== round($amount, $this->precision);
            }
        }
        return $changed;
    }

    /**
     * Return the exact sum of each group minus the sum of its rounded parts, by group.
     *
     * @return array<string, float>
     */
    public function getRemainders(): array
    {
        $remainders = [];
        foreach ($this->amounts as $group => $amounts) {
            $parts = $this->parts[$group] ?? array_map(fn(float $amount): float => round($amount, $this->precision), $amounts);
            $remainders[$group] = array_sum($amounts) - array_sum($parts);
        }
        return $remainders;
    }
}
