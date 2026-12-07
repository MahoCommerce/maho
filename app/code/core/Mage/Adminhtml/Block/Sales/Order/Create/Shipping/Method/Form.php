<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Sales_Order_Create_Shipping_Method_Form extends Mage_Adminhtml_Block_Sales_Order_Create_Abstract
{
    /** @var array<string, list<Mage_Sales_Model_Quote_Address_Rate>>|null the shipping rates by carrier code */
    protected ?array $_rates = null;

    public function __construct()
    {
        parent::__construct();
        $this->setId('sales_order_create_shipping_method_form');
    }

    /**
     * Retrieve quote shipping address model
     */
    public function getAddress(): \Mage_Sales_Model_Quote_Address
    {
        return $this->getQuote()->getShippingAddress();
    }

    /**
     * Retrieve array of shipping rates groups
     *
     * @return array<string, list<Mage_Sales_Model_Quote_Address_Rate>> the shipping rates by carrier code
     */
    public function getShippingRates(): array
    {
        if (empty($this->_rates)) {
            $groups = $this->getAddress()->getGroupedAllShippingRates();
            /*
            if (!empty($groups)) {

                $ratesFilter = new \Maho\Filter\ObjectGrid();
                $ratesFilter->addFilter($this->getStore()->getPriceFilter(), 'price');

                foreach ($groups as $code => $groupItems) {
                    $groups[$code] = $ratesFilter->filter($groupItems);
                }
            }
            */
            return $this->_rates = $groups;
        }
        return $this->_rates;
    }

    /**
     * Rertrieve carrier name from store configuration
     *
     * @param   string $carrierCode
     * @return  string
     */
    public function getCarrierName(?string $carrierCode): ?string
    {
        if ($name = Mage::getStoreConfig('carriers/' . $carrierCode . '/title', $this->getStore()->getId())) {
            return $name;
        }
        return $carrierCode;
    }

    /**
     * Retrieve current selected shipping method
     *
     * @return string
     */
    public function getShippingMethod(): ?string
    {
        return $this->getAddress()->getShippingMethod();
    }

    /**
     * Check activity of method by code
     *
     * @param   string $code
     */
    public function isMethodActive(?string $code): bool
    {
        return $code === $this->getShippingMethod();
    }

    /**
     * Retrieve rate of active shipping method
     *
     * @return Mage_Sales_Model_Quote_Address_Rate | false
     */
    public function getActiveMethodRate(): Mage_Sales_Model_Quote_Address_Rate|false
    {
        foreach ($this->getShippingRates() as $group) {
            foreach ($group as $rate) {
                if ($rate->getCode() == $this->getShippingMethod()) {
                    return $rate;
                }
            }
        }
        return false;
    }

    public function getIsRateRequest(): bool
    {
        return (bool) $this->getRequest()->getParam('collect_shipping_rates');
    }

    public function getShippingPrice(?float $price, bool $flag): string
    {
        return $this->getQuote()->getStore()->convertPrice(
            Mage::helper('tax')->getShippingPrice(
                $price,
                $flag,
                $this->getAddress(),
                null,
                //We should send exact quote store to prevent fetching default config for admin store.
                $this->getAddress()->getQuote()->getStore(),
            ),
            true,
        );
    }
}
