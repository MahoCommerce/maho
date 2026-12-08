<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Giftcard
 */

declare(strict_types=1);

class Maho_Giftcard_Block_Sales_Order_Creditmemo_Totals extends Mage_Sales_Block_Order_Creditmemo_Totals
{
    /**
     * Initialize gift card totals
     */
    #[\Override]
    protected function _initTotals(): static
    {
        parent::_initTotals();

        $order = $this->getOrder();
        $giftcardAmount = $order->getGiftcardAmount();

        if ($giftcardAmount != 0) {
            // Get gift card codes for display
            $codes = [];
            $giftcardCodes = $order->getGiftcardCodes();
            if ($giftcardCodes) {
                $codesArray = json_decode($giftcardCodes, true);
                if (is_array($codesArray)) {
                    // Show partial codes for security
                    foreach (array_keys($codesArray) as $code) {
                        if (strlen($code) > 10) {
                            $codes[] = substr($code, 0, 5) . '...' . substr($code, -4);
                        } else {
                            $codes[] = $code;
                        }
                    }
                }
            }

            $label = $this->__('Gift Cards');
            if ($codes !== []) {
                $label .= ' (' . implode(', ', $codes) . ')';
            }

            $this->addTotalBefore(new Maho\DataObject([
                'code'      => 'giftcard',
                'value'     => -abs((float) $giftcardAmount),
                'base_value' => -abs((float) $order->getBaseGiftcardAmount()),
                'label'     => $label,
                'area'      => 'footer',
            ]), 'grand_total');
        }

        return $this;
    }
}
