<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Directory
 */

/**
 * Abstract model for import currency
 *
 * @package    Mage_Directory
 *
 * @property string $_url
 */
abstract class Mage_Directory_Model_Currency_Import_Abstract
{
    /**
     * @var list<string>
     */
    protected array $_messages = [];

    /**
     * Retrieve currency codes
     *
     * @return array<int, string>
     */
    protected function _getCurrencyCodes()
    {
        return Mage::getModel('directory/currency')->getConfigAllowCurrencies();
    }

    /**
     * Retrieve default currency codes
     *
     * @return array<int, string>
     */
    protected function _getDefaultCurrencyCodes()
    {
        return Mage::getModel('directory/currency')->getConfigBaseCurrencies();
    }

    /**
     * Retrieve rate
     *
     * @param   string $currencyFrom
     * @param   string $currencyTo
     * @return  float
     */
    abstract protected function _convert($currencyFrom, $currencyTo);

    /**
     * Saving currency rates
     *
     * @param   array<string, array<string, float|null>> $rates
     */
    protected function _saveRates(array $rates): Mage_Directory_Model_Currency_Import_Abstract
    {
        // An empty answer from a service is not an error, but saveRates() rejects an empty set
        if (!$rates) {
            return $this;
        }

        Mage::getModel('directory/currency')->saveRates($rates);
        return $this;
    }

    /**
     * Import rates
     */
    public function importRates(): Mage_Directory_Model_Currency_Import_Abstract
    {
        $data = $this->fetchRates();
        $this->_saveRates($data);
        return $this;
    }

    /**
     * @return array<string, array<string, float|null>>
     */
    public function fetchRates()
    {
        $data = [];
        $currencies = $this->_getCurrencyCodes();
        $defaultCurrencies = $this->_getDefaultCurrencyCodes();
        @set_time_limit(0);
        foreach ($defaultCurrencies as $currencyFrom) {
            $data[$currencyFrom] ??= [];

            foreach ($currencies as $currencyTo) {
                if ($currencyFrom == $currencyTo) {
                    $data[$currencyFrom][$currencyTo] = $this->_numberFormat(1);
                } else {
                    $data[$currencyFrom][$currencyTo] = $this->_numberFormat($this->_convert($currencyFrom, $currencyTo));
                }
            }
            ksort($data[$currencyFrom]);
        }

        return $data;
    }

    /**
     * @param float $number
     */
    protected function _numberFormat(float|int|string|null $number): float
    {
        return $number;
    }

    /**
     * @return list<string>
     */
    public function getMessages(): array
    {
        return $this->_messages;
    }
}
