<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

class Mage_Checkout_Block_Onepage_Shipping_Method_Available extends Mage_Checkout_Block_Onepage_Abstract
{
    /** @var array<string, list<Mage_Sales_Model_Quote_Address_Rate>>|null */
    protected ?array $_rates = null;
    protected ?Mage_Sales_Model_Quote_Address $_address = null;

    /**
     * @return array<string, list<Mage_Sales_Model_Quote_Address_Rate>>
     * @throws Exception
     */
    public function getShippingRates(): array
    {
        if (empty($this->_rates)) {
            $this->getAddress()->collectShippingRates()->save();

            $groups = $this->getAddress()->getGroupedAllShippingRates();
            return $this->_rates = $groups;
        }

        return $this->_rates;
    }

    #[\Override]
    public function getAddress(): ?Mage_Sales_Model_Quote_Address
    {
        if (empty($this->_address)) {
            $this->_address = $this->getQuote()->getShippingAddress();
        }
        return $this->_address;
    }

    public function getCarrierName(string $carrierCode): string
    {
        if ($name = Mage::getStoreConfig('carriers/' . $carrierCode . '/title')) {
            return (string) $name;
        }
        return $carrierCode;
    }

    /**
     * @return string
     */
    public function getAddressShippingMethod(): ?string
    {
        return $this->getAddress()->getShippingMethod();
    }

    public function getShippingPrice(?float $price, bool $flag): string
    {
        return (string) $this->getQuote()->getStore()->convertPrice(Mage::helper('tax')->getShippingPrice($price, $flag, $this->getAddress()), true);
    }
}
