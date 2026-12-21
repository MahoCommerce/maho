<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

class Maho_PriceHistory_Model_Source_Rule
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $helper = Mage::helper('pricehistory');
        return [
            ['value' => Maho_PriceHistory_Helper_Data::RULE_EU_OMNIBUS, 'label' => $helper->__('EU Omnibus Directive (lowest price of the last 30 days)')],
            ['value' => Maho_PriceHistory_Helper_Data::RULE_CUSTOM, 'label' => $helper->__('Custom period')],
        ];
    }
}
