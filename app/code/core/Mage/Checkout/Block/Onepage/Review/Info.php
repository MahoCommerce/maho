<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

class Mage_Checkout_Block_Onepage_Review_Info extends Mage_Sales_Block_Items_Abstract
{
    /**
     * @return list<Mage_Sales_Model_Quote_Item>
     */
    public function getItems(): array
    {
        return Mage::getSingleton('checkout/session')->getQuote()->getAllVisibleItems();
    }

    /**
     * @return array<string, Mage_Sales_Model_Quote_Address_Total>
     */
    public function getTotals(): array
    {
        return Mage::getSingleton('checkout/session')->getQuote()->getTotals();
    }

    public function getGrandTotal(): float
    {
        return (float) Mage::getSingleton('checkout/session')->getQuote()->getGrandTotal();
    }
}
