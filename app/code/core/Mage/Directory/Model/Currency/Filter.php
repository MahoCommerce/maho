<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Directory
 */

class Mage_Directory_Model_Currency_Filter
{
    /**
     * Rate value
     */
    protected ?float $_rate = null;

    /**
     * Currency NumberFormatter object
     */
    protected ?NumberFormatter $_currency = null;

    /**
     * Mage_Directory_Model_Currency_Filter constructor.
     * @param string|array<mixed> $code
     * @param int $rate
     */
    public function __construct(array|string $code, float|int|null $rate = 1)
    {
        $this->_currency = Mage::app()->getLocale()->currency($code);
        $this->_rate = $rate;
    }

    /**
     * Set filter rate
     */
    public function setRate(float $rate): void
    {
        $this->_rate = $rate;
    }

    /**
     * Filter value
     *
     * @param   double $value
     * @return  string
     */
    public function filter(?float $value): string|false
    {
        $value = Mage::app()->getLocale()->getNumber($value);
        $value = Mage::app()->getStore()->roundPrice($this->_rate * $value);
        //$value = round($value, 2);
        return $this->_currency->format($value);
    }
}
