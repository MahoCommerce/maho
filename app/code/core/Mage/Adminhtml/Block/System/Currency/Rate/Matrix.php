<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_System_Currency_Rate_Matrix extends Mage_Adminhtml_Block_Template
{
    /**
     * @param array<string, mixed> $args
     */
    public function __construct(array $args = [])
    {
        parent::__construct($args);
        $this->setTemplate('system/currency/rate/matrix.phtml');
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $newRates = Mage::getSingleton('adminhtml/session')->getRates();
        Mage::getSingleton('adminhtml/session')->unsetData('rates');

        $currencyModel = Mage::getModel('directory/currency');
        $currencies = $currencyModel->getConfigAllowCurrencies();
        $defaultCurrencies = $currencyModel->getConfigBaseCurrencies();
        $oldCurrencies = $this->_prepareRates($currencyModel->getCurrencyRates($defaultCurrencies, $currencies));

        foreach ($currencies as $currency) {
            foreach ($oldCurrencies as $key => $value) {
                if (!array_key_exists((string) $currency, $oldCurrencies[$key])) {
                    $oldCurrencies[$key][$currency] = '';
                }
            }
        }

        foreach ($oldCurrencies as $key => $value) {
            ksort($oldCurrencies[$key]);
        }

        sort($currencies);

        $this->setAllowedCurrencies($currencies)
            ->setDefaultCurrencies($defaultCurrencies)
            ->setOldRates($oldCurrencies)
            ->setNewRates($this->_prepareRates($newRates));

        return parent::_prepareLayout();
    }

    protected function getRatesFormAction(): string
    {
        return $this->getUrl('*/*/saveRates');
    }

    /**
     * @param array<string, array<string, float|null>>|null $array the rate of each currency, by currency code and by base currency code
     * @return array<string, array<string, ?string>>|null the formatted rate of each currency, by currency code and by base currency code
     */
    protected function _prepareRates(?array $array): ?array
    {
        if (!is_array($array)) {
            return $array;
        }

        $formatted = [];
        foreach ($array as $key => $rate) {
            $formatted[$key] = [];
            foreach ($rate as $code => $value) {
                // is_finite: "1e400" is numeric and casts to INF, which prints without a point.
                if (!is_numeric($value) || !is_finite((float) $value)) {
                    $formatted[$key][$code] = null;
                    continue;
                }

                // At the column's scale, so a small rate does not reach the input as "2.38E-5"
                $scale = Mage_Directory_Model_Resource_Currency::RATE_SCALE;
                [$whole, $fraction] = explode('.', sprintf("%.{$scale}F", $value));

                $formatted[$key][$code] = $whole . '.' . str_pad(rtrim($fraction, '0'), 4, '0', STR_PAD_RIGHT);
            }
        }
        return $formatted;
    }
}
