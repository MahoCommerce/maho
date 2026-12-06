<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Sales_Order_View_Tab_Info extends Mage_Adminhtml_Block_Sales_Order_Abstract implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    /**
     * Retrieve order model instance
     *
     * @return Mage_Sales_Model_Order
     */
    #[\Override]
    public function getOrder()
    {
        return Mage::registry('current_order');
    }

    /**
     * Retrieve source model instance
     *
     * @return Mage_Sales_Model_Order
     */
    public function getSource()
    {
        return $this->getOrder();
    }

    /**
     * Retrieve order totals block settings
     *
     * @return array<string, bool> the settings of the totals block, by name
     */
    #[\Override]
    public function getOrderTotalData(): array
    {
        return [
            'can_display_total_due'      => true,
            'can_display_total_paid'     => true,
            'can_display_total_refunded' => true,
        ];
    }

    /**
     * @return array<string, bool> the settings of the order info block, by name
     */
    #[\Override]
    public function getOrderInfoData(): array
    {
        return [
            'no_use_order_link' => true,
        ];
    }

    public function getTrackingHtml(): string
    {
        return $this->getChildHtml('order_tracking');
    }

    public function getItemsHtml(): string
    {
        return $this->getChildHtml('order_items');
    }

    /**
     * Retrieve gift options container block html
     *
     * @return string
     */
    public function getGiftOptionsHtml()
    {
        return $this->getChildHtml('gift_options');
    }

    public function getPaymentHtml(): string
    {
        return $this->getChildHtml('order_payment');
    }

    public function getViewUrl(int $orderId): string
    {
        return $this->getUrl('*/*/*', ['order_id' => $orderId]);
    }

    #[\Override]
    public function getTabLabel()
    {
        return Mage::helper('sales')->__('Information');
    }

    #[\Override]
    public function getTabTitle()
    {
        return Mage::helper('sales')->__('Information');
    }

    #[\Override]
    public function canShowTab(): bool
    {
        return true;
    }

    #[\Override]
    public function isHidden(): bool
    {
        return false;
    }
}
