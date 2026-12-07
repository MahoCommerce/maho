<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

/**
 * Default Total Row Renderer
 *
 * @package    Mage_Checkout
 */
class Mage_Checkout_Block_Total_Default extends Mage_Checkout_Block_Cart_Totals
{
    #[\Override]
    protected ?string $_template = 'checkout/total/default.phtml';

    protected ?Mage_Core_Model_Store $_store = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->setTemplate($this->_template);
        $this->_store = Mage::app()->getStore();
    }

    /**
     * Get style assigned to total object
     *
     * @return string
     */
    public function getStyle(): ?string
    {
        return $this->getTotal()->getStyle();
    }

    /**
     * @return $this
     */
    public function setTotal(Mage_Sales_Model_Quote_Address_Total $total): static
    {
        $this->setData('total', $total);
        if ($total->getAddress()) {
            $this->_store = $total->getAddress()->getQuote()->getStore();
        }
        return $this;
    }

    /**
     * @return Mage_Core_Model_Store
     */
    public function getStore(): ?Mage_Core_Model_Store
    {
        return $this->_store;
    }

    public function getTotal(): ?Mage_Sales_Model_Quote_Address_Total
    {
        return $this->getData('total');
    }
}
