<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Sales_Order_Shipment_Create_Form extends Mage_Adminhtml_Block_Sales_Order_Abstract
{
    /**
     * Retrieve invoice order
     */
    #[\Override]
    public function getOrder(): \Mage_Sales_Model_Order
    {
        return $this->getShipment()->getOrder();
    }

    /**
     * Retrieve source
     */
    public function getSource(): Mage_Sales_Model_Order_Shipment
    {
        return $this->getShipment();
    }

    /**
     * Retrieve shipment model instance
     *
     * @return Mage_Sales_Model_Order_Shipment
     */
    public function getShipment(): ?Mage_Sales_Model_Order_Shipment
    {
        return Mage::registry('current_shipment');
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->setChild(
            'items',
            $this->getLayout()->createBlock('adminhtml/sales_order_shipment_create_items'),
        );
        $this->setChild(
            'tracking',
            $this->getLayout()->createBlock('adminhtml/sales_order_shipment_create_tracking'),
        );

        return $this;
    }

    public function getPaymentHtml(): string
    {
        return $this->getChildHtml('order_payment');
    }

    public function getItemsHtml(): string
    {
        return $this->getChildHtml('order_items');
    }

    public function getSaveUrl(): string
    {
        return $this->getUrl('*/*/save', ['order_id' => $this->getShipment()->getOrderId()]);
    }
}
