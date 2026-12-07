<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

abstract class Mage_Adminhtml_Block_Sales_Order_Create_Abstract extends Mage_Adminhtml_Block_Widget
{
    /**
     * Retrieve create order model object
     */
    public function getCreateOrderModel(): Mage_Adminhtml_Model_Sales_Order_Create
    {
        return Mage::getSingleton('adminhtml/sales_order_create');
    }

    /**
     * Retrieve quote session object
     */
    protected function _getSession(): Mage_Adminhtml_Model_Session_Quote
    {
        return Mage::getSingleton('adminhtml/session_quote');
    }

    /**
     * Retrieve quote model object
     *
     * @return Mage_Sales_Model_Quote
     */
    public function getQuote(): ?Mage_Sales_Model_Quote
    {
        return $this->_getSession()->getQuote();
    }

    /**
     * Retrieve customer model object
     */
    public function getCustomer(): Mage_Customer_Model_Customer
    {
        return $this->_getSession()->getCustomer();
    }

    /**
     * Retrieve customer identifier
     */
    public function getCustomerId(): ?int
    {
        return $this->_getSession()->getCustomerId();
    }

    /**
     * Retrieve store model object
     */
    public function getStore(): Mage_Core_Model_Store
    {
        return $this->_getSession()->getStore();
    }

    /**
     * Retrieve store identifier
     */
    public function getStoreId(): ?int
    {
        return $this->_getSession()->getStoreId();
    }

    /**
     * Retrieve formatted price
     *
     * @param   float $value
     * @return  string
     */
    public function formatPrice(float|int|null $value): float|string
    {
        return $this->getStore()->formatPrice($value);
    }

    public function convertPrice(?float $value, bool $format = true): float|string
    {
        return $this->getStore()->convertPrice($value, $format);
    }
}
