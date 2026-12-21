<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * Find the lowest price of the reference period before a reduction, and the price that the store may cross out.
 *
 * @phpstan-type HistoryRow array{recorded_at: string, price: float|string|null, final_price: float|string|null, ...}
 * @phpstan-type Result array{price: ?float, final_price: ?float, lowest_price: ?float, reference_price: ?float, discount_percent: ?int, reduction_started_at: string, coverage_complete: bool, is_noncompliant: bool}
 */
class Maho_PriceHistory_Model_Calculator
{
    /**
     * The current row is the last row. Its recorded_at is the date of the reduction. The reference period is the
     * $periodDays before that date. The lowest price is the lowest final price that was in effect in that period.
     *
     * @param list<HistoryRow> $rows the history of one product, website and customer group, oldest first
     * @return Result
     */
    public function calculate(array $rows, int $periodDays, bool $useKnownHistory): array
    {
        if ($rows === []) {
            throw new \InvalidArgumentException('The price history is empty.');
        }

        $utc = new DateTimeZone('UTC');
        $current = array_last($rows);
        $reductionStart = new DateTimeImmutable($current['recorded_at'], $utc);
        $periodStart = $reductionStart->modify(sprintf('-%d days', max(1, $periodDays)));

        // A row is in effect until the next row starts, so the row in effect when the period starts counts too.
        $lowest = null;
        for ($i = 0, $last = count($rows) - 1; $i < $last; $i++) {
            if (new DateTimeImmutable($rows[$i + 1]['recorded_at'], $utc) <= $periodStart) {
                continue;
            }
            $finalPrice = $this->toPrice($rows[$i]['final_price']);
            if ($finalPrice !== null && ($lowest === null || $finalPrice < $lowest)) {
                $lowest = $finalPrice;
            }
        }
        $coverageComplete = new DateTimeImmutable($rows[0]['recorded_at'], $utc) <= $periodStart;

        $price = $this->toPrice($current['price']);
        $finalPrice = $this->toPrice($current['final_price']);
        $nativeReduction = $price !== null && $finalPrice !== null && $finalPrice < $price;
        $announce = $nativeReduction
            && $lowest !== null
            && $finalPrice < $lowest
            && ($coverageComplete || $useKnownHistory);

        return [
            'price' => $price,
            'final_price' => $finalPrice,
            'lowest_price' => $lowest,
            'reference_price' => $announce ? $lowest : null,
            'discount_percent' => $announce ? (int) round(($lowest - $finalPrice) / $lowest * 100) : null,
            'reduction_started_at' => $reductionStart->format(Mage_Core_Model_Locale::DATETIME_FORMAT),
            'coverage_complete' => $coverageComplete,
            'is_noncompliant' => $nativeReduction && $lowest !== null && $price > $lowest,
        ];
    }

    private function toPrice(float|string|null $value): ?float
    {
        return $value === null ? null : round((float) $value, 4);
    }
}
