<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Giftcard
 */

declare(strict_types=1);

class Maho_Giftcard_Block_Adminhtml_Sales_Order_Create_Totals_Giftcard extends Mage_Adminhtml_Block_Sales_Order_Create_Totals_Default
{
    #[\Override]
    protected ?string $_template = 'maho/giftcard/sales/order/create/totals/giftcard.phtml';
}
