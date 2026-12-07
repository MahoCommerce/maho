<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Sales_Order_Shipment_View_Items extends Mage_Adminhtml_Block_Sales_Items_Abstract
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
    #[\Override]
    public function getSource(): Mage_Sales_Model_Order_Shipment
    {
        return $this->getShipment();
    }
}
