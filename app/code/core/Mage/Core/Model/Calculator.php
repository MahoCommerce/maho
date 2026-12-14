<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @deprecated since 27.1 Use Mage_Core_Model_Store::roundPrice(), or Maho\Money\Allocator to split an amount into parts.
 */
class Mage_Core_Model_Calculator
{
    /**
     * Delta collected during rounding steps
     */
    protected float $_delta = 0.0;

    /**
     * Store instance
     */
    protected ?Mage_Core_Model_Store $_store = null;

    /**
     * Initialize calculator
     */
    public function __construct(Mage_Core_Model_Store|int|null $store)
    {
        if (!($store instanceof Mage_Core_Model_Store)) {
            $store = Mage::app()->getStore($store);
        }
        $this->_store = $store;
    }

    /**
     * Round price considering delta
     *
     * @param bool $negative Indicates if we perform addition (true) or subtraction (false) of rounded value
     */
    public function deltaRound(float $price, bool $negative = false): float
    {
        $roundedPrice = $price;
        if ($roundedPrice) {
            if ($negative) {
                $this->_delta = -$this->_delta;
            }
            $price  += $this->_delta;
            $roundedPrice = $this->_store->roundPrice($price);
            $this->_delta = $price - $roundedPrice;
            if ($negative) {
                $this->_delta = -$this->_delta;
            }
        }
        return $roundedPrice;
    }
}
