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
 * @phpstan-type Result array{price: ?float, final_price: ?float, lowest_price: ?float, reference_price: ?float, discount_percent: ?int, reduction_started_at: string, period_started_at: string, coverage_complete: bool, is_noncompliant: bool}
 */
class Maho_PriceHistory_Model_Calculator
{
    /**
     * The current row is the last row. The reduction starts when the store started to show the current final price
     * below the regular price. The reference period is the $periodDays before that date. The lowest price is the
     * lowest final price that was in effect in that period.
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
        $start = $this->getReductionStartIndex($rows);
        $reductionStart = new DateTimeImmutable($rows[$start]['recorded_at'], $utc);
        $periodStart = $reductionStart->modify(sprintf('-%d days', max(1, $periodDays)));

        // A row is in effect until the next row starts, so the row in effect when the period starts counts too.
        $lowest = null;
        for ($i = 0; $i < $start; $i++) {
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
            'period_started_at' => $periodStart->format(Mage_Core_Model_Locale::DATETIME_FORMAT),
            'coverage_complete' => $coverageComplete,
            'is_noncompliant' => $nativeReduction && $lowest !== null && $price > $lowest,
        ];
    }

    /**
     * The lowest final price that was in effect at any moment since $from, the current price included.
     *
     * @param list<HistoryRow> $rows oldest first
     */
    public function getLowestPriceSince(array $rows, DateTimeImmutable $from): ?float
    {
        $utc = new DateTimeZone('UTC');
        $lowest = null;
        foreach ($rows as $i => $row) {
            if (isset($rows[$i + 1]) && new DateTimeImmutable($rows[$i + 1]['recorded_at'], $utc) <= $from) {
                continue;
            }
            $finalPrice = $this->toPrice($row['final_price']);
            if ($finalPrice !== null && ($lowest === null || $finalPrice < $lowest)) {
                $lowest = $finalPrice;
            }
        }
        return $lowest;
    }

    /**
     * A change of the regular price or of the minimal price does not start a new reduction. The reduction starts at
     * the first row of the last rows that have the current final price, each below its regular price.
     *
     * @param list<HistoryRow> $rows
     */
    private function getReductionStartIndex(array $rows): int
    {
        $start = count($rows) - 1;
        $finalPrice = $this->toPrice($rows[$start]['final_price']);
        if (!$this->isReduction($rows[$start])) {
            return $start;
        }
        while ($start > 0 && $this->isReduction($rows[$start - 1])
            && $this->toPrice($rows[$start - 1]['final_price']) === $finalPrice) {
            $start--;
        }
        return $start;
    }

    /**
     * @param HistoryRow $row
     */
    private function isReduction(array $row): bool
    {
        $price = $this->toPrice($row['price']);
        $finalPrice = $this->toPrice($row['final_price']);
        return $price !== null && $finalPrice !== null && $finalPrice < $price;
    }

    private function toPrice(float|string|null $value): ?float
    {
        return $value === null ? null : round((float) $value, 4);
    }
}
