<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Report_Grid_Shopcart extends Mage_Adminhtml_Block_Widget_Grid
{
    /**
     * stores current currency code
     */
    protected ?string $_currentCurrencyCode = null;

    /**
     * ids of current stores
     *
     * @var array<array-key, int|string>
     */
    protected array $_storeIds = [];

    /**
     * @param array<array-key, int|string> $storeIds
     */
    public function setStoreIds(array $storeIds): static
    {
        $this->_storeIds = $storeIds;
        return $this;
    }

    /**
     * Retrieve currency code based on selected store
     *
     * @return string
     */
    public function getCurrentCurrencyCode()
    {
        if (is_null($this->_currentCurrencyCode)) {
            reset($this->_storeIds);
            $this->_currentCurrencyCode = (count($this->_storeIds) > 0)
                ? Mage::app()->getStore(current($this->_storeIds))->getBaseCurrencyCode()
                : Mage::app()->getStore()->getBaseCurrencyCode();
        }
        return $this->_currentCurrencyCode;
    }

    /**
     * Get currency rate (base to given currency)
     *
     * @param string|Mage_Directory_Model_Currency $toCurrency
     */
    public function getRate($toCurrency): ?float
    {
        return Mage::helper('directory')->getRate(
            Mage::app()->getStore()->getBaseCurrencyCode(),
            $toCurrency instanceof Mage_Directory_Model_Currency ? (string) $toCurrency->getCode() : (string) $toCurrency,
        );
    }
}
