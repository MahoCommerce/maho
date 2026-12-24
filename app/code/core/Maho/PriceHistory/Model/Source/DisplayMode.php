<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

class Maho_PriceHistory_Model_Source_DisplayMode
{
    /**
     * @return list<array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $helper = Mage::helper('pricehistory');
        return [
            ['value' => Maho_PriceHistory_Helper_Data::DISPLAY_MODE_OVERRIDE, 'label' => $helper->__('Cross out the lowest price of the period')],
            ['value' => Maho_PriceHistory_Helper_Data::DISPLAY_MODE_REPORT_ONLY, 'label' => $helper->__('Record and report only')],
        ];
    }
}
