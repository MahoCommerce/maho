<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

class Maho_PriceHistory_Model_Source_IncompleteHistory
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $helper = Mage::helper('pricehistory');
        return [
            ['value' => Maho_PriceHistory_Helper_Data::INCOMPLETE_HISTORY_HIDE, 'label' => $helper->__('Show no crossed-out price')],
            ['value' => Maho_PriceHistory_Helper_Data::INCOMPLETE_HISTORY_KNOWN, 'label' => $helper->__('Use the recorded part of the period')],
        ];
    }
}
