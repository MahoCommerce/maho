<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Sales_Order_Shipment_View_Form extends Mage_Adminhtml_Block_Sales_Order_Abstract
{
    /**
     * Retrieve shipment model instance
     *
     * @return Mage_Sales_Model_Order_Shipment
     */
    public function getShipment(): ?Mage_Sales_Model_Order_Shipment
    {
        return Mage::registry('current_shipment');
    }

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
     * Get create label button html
     */
    public function getCreateLabelButton(): string
    {
        return $this->getLayout()
            ->createBlock('adminhtml/widget_button')
            ->setData([
                'label'   => Mage::helper('sales')->__('Create Shipping Label...'),
                'onclick' => 'packaging.showWindow();',
            ])
            ->toHtml();
    }

    /**
     * Get print label button html
     */
    public function getPrintLabelButton(): string
    {
        $data = [];
        $data['shipment_id'] = $this->getShipment()->getId();
        $url = $this->getUrl('*/sales_order_shipment/printLabel', $data);
        return $this->getLayout()
            ->createBlock('adminhtml/widget_button')
            ->setData([
                'label'   => Mage::helper('sales')->__('Print Shipping Label'),
                'onclick' => Mage::helper('core/js')->getSetLocationJs($url),
            ])
            ->toHtml();
    }

    /**
     * Show packages button html
     */
    public function getShowPackagesButton(): string
    {
        return $this->getLayout()
            ->createBlock('adminhtml/widget_button')
            ->setData([
                'label'   => Mage::helper('sales')->__('Show Packages'),
                'onclick' => 'showPackedWindow();',
            ])
            ->toHtml();
    }

    /**
     * Check is carrier has functionality of creation shipping labels
     */
    public function canCreateShippingLabel(): bool
    {
        $shippingCarrier = $this->getOrder()->getShippingCarrier();
        return $shippingCarrier && $shippingCarrier->isShippingLabelsAvailable();
    }
}
