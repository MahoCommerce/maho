<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

abstract class Mage_Catalog_Block_Product_View_Options_Abstract extends Mage_Core_Block_Template
{
    /**
     * Product object
     */
    protected ?Mage_Catalog_Model_Product $_product = null;

    /**
     * Product option object
     */
    protected ?Mage_Catalog_Model_Product_Option $_option = null;

    /**
     * Set Product object
     */
    #[\Override]
    public function setProduct(?Mage_Catalog_Model_Product $product = null): static
    {
        $this->_product = $product;
        return $this;
    }

    /**
     * Retrieve Product object
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct(): ?Mage_Catalog_Model_Product
    {
        return $this->_product;
    }

    /**
     * Set option
     */
    public function setOption(Mage_Catalog_Model_Product_Option $option): Mage_Catalog_Block_Product_View_Options_Abstract
    {
        $this->_option = $option;
        return $this;
    }

    /**
     * Get option
     *
     * @return Mage_Catalog_Model_Product_Option
     */
    public function getOption(): ?Mage_Catalog_Model_Product_Option
    {
        return $this->_option;
    }

    /**
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getFormatedPrice(): string
    {
        if ($option = $this->getOption()) {
            return $this->_formatPrice([
                'is_percent'    => ($option->getPriceType() === 'percent'),
                'pricing_value' => $option->getPrice($option->getPriceType() === 'percent'),
            ]);
        }
        return '';
    }

    /**
     * Return formatted price
     *
     * @param array{is_percent: bool, pricing_value: float|int} $value
     * @throws Mage_Core_Model_Store_Exception
     */
    protected function _formatPrice(array $value, bool $flag = true): string
    {
        if ($value['pricing_value'] == 0) {
            return '';
        }

        $taxHelper = Mage::helper('tax');
        $store = $this->getProduct()->getStore();

        $sign = '+';
        if ($value['pricing_value'] < 0) {
            $sign = '-';
            $value['pricing_value'] = 0 - $value['pricing_value'];
        }

        /** @var Mage_Core_Helper_Data $helper */
        $helper = $this->helper('core');

        $priceStr = $sign;
        $_priceInclTax = $this->getPrice($value['pricing_value'], true);
        $_priceExclTax = $this->getPrice($value['pricing_value']);
        if ($taxHelper->displayPriceIncludingTax()) {
            $priceStr .= $helper::currencyByStore($_priceInclTax, $store, true, $flag);
        } elseif ($taxHelper->displayPriceExcludingTax()) {
            $priceStr .= $helper::currencyByStore($_priceExclTax, $store, true, $flag);
        } elseif ($taxHelper->displayBothPrices()) {
            $priceStr .= $helper::currencyByStore($_priceExclTax, $store, true, $flag);
            if ($_priceInclTax != $_priceExclTax) {
                $priceStr .= ' (' . $sign . $helper::currencyByStore($_priceInclTax, $store, true, $flag) . ' ' . $this->__('Incl. Tax') . ')';
            }
        }

        if ($flag) {
            $priceStr = '<span class="price-notice">' . $priceStr . '</span>';
        }

        return $priceStr;
    }

    /**
     * Get price with including/excluding tax
     *
     * @param bool $includingTax
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getPrice(float $price, ?bool $includingTax = null): float
    {
        if (!is_null($includingTax)) {
            $price = Mage::helper('tax')->getPrice($this->getProduct(), $price, true);
        } else {
            $price = Mage::helper('tax')->getPrice($this->getProduct(), $price);
        }
        return $price;
    }

    /**
     * Returns price converted to current currency rate
     *
     * @return float
     */
    public function getCurrencyPrice(float $price): ?float
    {
        /** @var Mage_Core_Helper_Data $helper */
        $helper = $this->helper('core');
        $store = $this->getProduct()->getStore();
        return $helper::currencyByStore($price, $store, false);
    }
}
