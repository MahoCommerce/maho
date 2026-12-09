<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

declare(strict_types=1);

class Mage_Payment_Block_Form_Cc extends Mage_Payment_Block_Form
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('payment/form/cc.phtml');
    }

    /**
     * Retrieve payment configuration object
     */
    protected function _getConfig(): Mage_Payment_Model_Config
    {
        return Mage::getSingleton('payment/config');
    }

    /**
     * Retrieve availables credit card types
     *
     * @return array<string, string>
     */
    public function getCcAvailableTypes(): array
    {
        $types = $this->_getConfig()->getCcTypes();
        $availableTypes = $this->getMethod()->getConfigData('cctypes');
        if ($availableTypes) {
            $availableTypes = explode(',', $availableTypes);
            foreach (array_keys($types) as $code) {
                if (!in_array($code, $availableTypes)) {
                    unset($types[$code]);
                }
            }
        }
        return $types;
    }

    /**
     * Retrieve credit card expire months
     *
     * @return array<int, string>
     */
    public function getCcMonths(): array
    {
        $months = $this->getData('cc_months');
        if (is_null($months)) {
            $months = [0 => $this->__('Month')] + $this->_getConfig()->getMonths();
            $this->setData('cc_months', $months);
        }
        return $months;
    }

    /**
     * Retrieve credit card expire years
     *
     * @return array<int, int|string> the years by year, after the label "Year" at the key 0
     */
    public function getCcYears(): array
    {
        $years = $this->getData('cc_years');
        if (is_null($years)) {
            $years = $this->_getConfig()->getYears();
            $years = [0 => $this->__('Year')] + $years;
            $this->setData('cc_years', $years);
        }
        return $years;
    }

    /**
     * Retrieve has verification configuration
     */
    public function hasVerification(): bool
    {
        $configData = $this->getMethod()->getConfigData('useccv');
        if (is_null($configData)) {
            return true;
        }
        return (bool) $configData;
    }

    /*
     * Whether switch/solo card type available
     */
    public function hasSsCardType(): bool
    {
        $availableTypes = explode(',', (string) $this->getMethod()->getConfigData('cctypes'))
        ;
        $ssPresenations = array_intersect(['SS', 'SM', 'SO'], $availableTypes);
        if ($availableTypes && count($ssPresenations) > 0) {
            return true;
        }
        return false;
    }

    /**
     * Retrieve the solo/switch card start years
     *
     * @return array<int, int|string> the years by year, after the label "Year" at the key 0
     */
    public function getSsStartYears(): array
    {
        $years = [];
        $first = (int) date('Y');

        for ($index = 5; $index >= 0; $index--) {
            $year = $first - $index;
            $years[$year] = $year;
        }
        $years = [0 => $this->__('Year')] + $years;
        return $years;
    }

    /**
     * Render block HTML
     */
    #[\Override]
    protected function _toHtml(): string
    {
        Mage::dispatchEvent('payment_form_block_to_html_before', [
            'block'     => $this,
        ]);
        return parent::_toHtml();
    }
}
