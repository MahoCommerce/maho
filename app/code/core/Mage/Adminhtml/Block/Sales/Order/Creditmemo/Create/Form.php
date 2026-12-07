<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Sales_Order_Creditmemo_Create_Form extends Mage_Adminhtml_Block_Sales_Order_Abstract
{
    /**
     * Retrieve invoice order
     */
    #[\Override]
    public function getOrder(): \Mage_Sales_Model_Order
    {
        return $this->getCreditmemo()->getOrder();
    }

    /**
     * Retrieve source
     */
    public function getSource(): Mage_Sales_Model_Order_Creditmemo
    {
        return $this->getCreditmemo();
    }

    /**
     * Retrieve creditmemo model instance
     *
     * @return Mage_Sales_Model_Order_Creditmemo
     */
    public function getCreditmemo(): ?Mage_Sales_Model_Order_Creditmemo
    {
        return Mage::registry('current_creditmemo');
    }

    public function getSaveUrl(): string
    {
        return $this->getUrl('*/*/save', ['_current' => true]);
    }
}
