<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

class Mage_Checkout_Block_Cart_Shipping extends Mage_Checkout_Block_Cart_Abstract
{
    /**
     * Available Carriers Instances
     *
     * @var list<Mage_Shipping_Model_Carrier_Abstract>|null
     */
    protected ?array $_carriers = null;

    /**
     * Estimate Rates
     *
     * @var array<string, list<Mage_Sales_Model_Quote_Address_Rate>>
     */
    protected array $_rates = [];

    /**
     * Address Model
     */
    protected ?Mage_Sales_Model_Quote_Address $_address = null;

    /**
     * Get Estimate Rates
     *
     * @return array<string, list<Mage_Sales_Model_Quote_Address_Rate>>
     */
    public function getEstimateRates(): array
    {
        if (empty($this->_rates)) {
            $groups = $this->getAddress()->getGroupedAllShippingRates();
            $this->_rates = $groups;
        }
        return $this->_rates;
    }

    /**
     * Get Address Model
     *
     * @return Mage_Sales_Model_Quote_Address
     */
    public function getAddress()
    {
        $this->_address ??= $this->getQuote()->getShippingAddress();
        return $this->_address;
    }

    /**
     * Get Carrier Name
     *
     * @param string $carrierCode
     * @return mixed
     */
    public function getCarrierName($carrierCode)
    {
        if ($name = Mage::getStoreConfig('carriers/' . $carrierCode . '/title')) {
            return $name;
        }
        return $carrierCode;
    }

    /**
     * Get Shipping Method
     *
     * @return string
     */
    public function getAddressShippingMethod(): ?string
    {
        return $this->getAddress()->getShippingMethod();
    }

    /**
     * Get Estimate Country Id
     *
     * @return string
     */
    public function getEstimateCountryId(): ?string
    {
        return $this->getAddress()->getCountryId();
    }

    /**
     * Get Estimate Postcode
     *
     * @return string
     */
    public function getEstimatePostcode(): ?string
    {
        return $this->getAddress()->getPostcode();
    }

    /**
     * Get Estimate City
     *
     * @return string
     */
    public function getEstimateCity(): ?string
    {
        return $this->getAddress()->getCity();
    }

    /**
     * Get Estimate Region Id
     */
    public function getEstimateRegionId(): ?int
    {
        return $this->getAddress()->getRegionId();
    }

    /**
     * Get Estimate Region
     *
     * @return string
     */
    public function getEstimateRegion()
    {
        return $this->getAddress()->getRegion();
    }

    /**
     * Show City in Shipping Estimation
     */
    public function getCityActive(): bool
    {
        return Mage::getStoreConfigFlag('carriers/dhl/active')
            || Mage::getStoreConfigFlag('carriers/dhlint/active');
    }

    /**
     * Show State in Shipping Estimation
     */
    public function getStateActive(): bool
    {
        return Mage::getStoreConfigFlag('carriers/dhl/active')
            || Mage::getStoreConfigFlag('carriers/tablerate/active')
            || Mage::getStoreConfigFlag('carriers/dhlint/active');
    }

    /**
     * Convert price from default currency to current currency
     *
     * @param float $price
     * @return float
     */
    public function formatPrice($price)
    {
        return $this->getQuote()->getStore()->convertPrice($price, true);
    }

    /**
     * Get Shipping Price
     *
     * @param float $price
     * @param bool $flag
     * @return float
     */
    public function getShippingPrice($price, $flag)
    {
        /** @var Mage_Tax_Helper_Data $helper */
        $helper = $this->helper('tax');
        return $this->formatPrice($helper->getShippingPrice(
            $price,
            $flag,
            $this->getAddress(),
            $this->getQuote()->getCustomerTaxClassId(),
        ));
    }

    /**
     * Obtain available carriers instances
     *
     * @return list<Mage_Shipping_Model_Carrier_Abstract>
     */
    public function getCarriers(): array
    {
        if ($this->_carriers === null) {
            $this->_carriers = [];
            $this->getEstimateRates();
            foreach ($this->_rates as $rateGroup) {
                if (!empty($rateGroup)) {
                    foreach ($rateGroup as $rate) {
                        $this->_carriers[] = $rate->getCarrierInstance();
                    }
                }
            }
        }
        return $this->_carriers;
    }

    /**
     * Check if one of carriers require state/province
     */
    public function isStateProvinceRequired(): bool
    {
        return array_any($this->getCarriers(), fn(\Mage_Shipping_Model_Carrier_Abstract $carrier) => $carrier->isStateProvinceRequired());
    }

    /**
     * Check if one of carriers require city
     */
    public function isCityRequired(): bool
    {
        return array_any($this->getCarriers(), fn(\Mage_Shipping_Model_Carrier_Abstract $carrier) => $carrier->isCityRequired());
    }

    /**
     * Check if one of carriers require zip code
     */
    public function isZipCodeRequired(): bool
    {
        return array_any($this->getCarriers(), fn(\Mage_Shipping_Model_Carrier_Abstract $carrier) => $carrier->isZipCodeRequired($this->getEstimateCountryId()));
    }

    /**
     * Return 'Estimate Shipping and Tax' form action url
     */
    public function getFormActionUrl(): string
    {
        return $this->getUrl('checkout/cart/estimatePost', ['_secure' => $this->_isSecure()]);
    }

    /**
     * Return 'Update Estimate Shipping and Tax' form action url
     */
    public function getUpdateFormActionUrl(): string
    {
        return $this->getUrl('checkout/cart/estimateUpdatePost', ['_secure' => $this->_isSecure()]);
    }
}
