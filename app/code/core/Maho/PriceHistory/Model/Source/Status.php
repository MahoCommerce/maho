<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * What the store shows for a reduction that the product has.
 */
class Maho_PriceHistory_Model_Source_Status
{
    public const string SHOWN = 'shown';
    public const string HIDDEN_NOT_LOWER = 'hidden_not_lower';
    public const string HIDDEN_INCOMPLETE = 'hidden_incomplete';

    /**
     * @return array<string, string>
     */
    public function toOptionHash(): array
    {
        $helper = Mage::helper('pricehistory');
        return [
            self::SHOWN => $helper->__('Shown with the lowest price'),
            self::HIDDEN_NOT_LOWER => $helper->__('Hidden: not below the lowest price'),
            self::HIDDEN_INCOMPLETE => $helper->__('Hidden: history shorter than the period'),
        ];
    }

    /**
     * The SQL expression of the status, for a reference row with the alias $alias.
     */
    public static function getExpression(string $alias = 'main_table'): Maho\Db\Expr
    {
        return new Maho\Db\Expr(sprintf(
            "CASE WHEN %1\$s.reference_price IS NOT NULL THEN '%2\$s' WHEN %1\$s.coverage_complete = 1 THEN '%3\$s' ELSE '%4\$s' END",
            $alias,
            self::SHOWN,
            self::HIDDEN_NOT_LOWER,
            self::HIDDEN_INCOMPLETE,
        ));
    }

    public static function getStatus(Maho_PriceHistory_Model_Reference $reference): string
    {
        return match (true) {
            $reference->getReferencePrice() !== null => self::SHOWN,
            (bool) $reference->getCoverageComplete() => self::HIDDEN_NOT_LOWER,
            default => self::HIDDEN_INCOMPLETE,
        };
    }
}
