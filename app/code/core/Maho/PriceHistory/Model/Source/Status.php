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
    public const string HIDDEN_NO_PRIOR_PRICE = 'hidden_no_prior_price';
    public const string HIDDEN_INCOMPLETE = 'hidden_incomplete';

    /**
     * @return array<string, string>
     */
    public function toOptionHash(): array
    {
        $helper = Mage::helper('pricehistory');
        return [
            self::SHOWN => $helper->__('Allowed, from the lowest price'),
            self::HIDDEN_NOT_LOWER => $helper->__('Not allowed: not below the lowest price'),
            self::HIDDEN_NO_PRIOR_PRICE => $helper->__('Not allowed: reduced since the history started'),
            self::HIDDEN_INCOMPLETE => $helper->__('Not allowed: history shorter than the period'),
        ];
    }

    /**
     * The SQL expression of the status, for a reference row with the alias $alias.
     */
    public static function getExpression(string $alias = 'main_table'): Maho\Db\Expr
    {
        return new Maho\Db\Expr(sprintf(
            "CASE WHEN %1\$s.reference_price IS NOT NULL THEN '%2\$s' WHEN %1\$s.lowest_price IS NOT NULL AND %1\$s.compared_price >= %1\$s.lowest_price THEN '%3\$s' WHEN %1\$s.lowest_price IS NULL THEN '%4\$s' ELSE '%5\$s' END",
            $alias,
            self::SHOWN,
            self::HIDDEN_NOT_LOWER,
            self::HIDDEN_NO_PRIOR_PRICE,
            self::HIDDEN_INCOMPLETE,
        ));
    }

    public static function getStatus(Maho_PriceHistory_Model_Reference $reference): string
    {
        return match (true) {
            $reference->getReferencePrice() !== null => self::SHOWN,
            $reference->getLowestPrice() !== null && $reference->getComparedPrice() !== null
                && $reference->getComparedPrice() >= $reference->getLowestPrice() => self::HIDDEN_NOT_LOWER,
            $reference->getLowestPrice() === null => self::HIDDEN_NO_PRIOR_PRICE,
            default => self::HIDDEN_INCOMPLETE,
        };
    }
}
