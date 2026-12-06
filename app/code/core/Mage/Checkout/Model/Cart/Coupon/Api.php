<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_Checkout_Model_Cart_Coupon_Api extends Mage_Checkout_Model_Api_Resource
{
    /**
     * @param  int $quoteId
     * @param  string $couponCode
     * @param  int|string $store
     */
    public function add($quoteId, $couponCode, $store = null): bool
    {
        return $this->_applyCoupon($quoteId, $couponCode, $store);
    }

    /**
     * @param  int $quoteId
     * @param  int|string $store
     */
    public function remove($quoteId, $store = null): bool
    {
        $couponCode = '';
        return $this->_applyCoupon($quoteId, $couponCode, $store);
    }

    /**
     * @param  int $quoteId
     * @param  int|string $store
     */
    public function get($quoteId, $store = null): string
    {
        $quote = $this->_getQuote($quoteId, $store);

        return $quote->getCouponCode();
    }

    /**
     * @param  int $quoteId
     * @param  string $couponCode
     * @param  int|string $store
     */
    protected function _applyCoupon($quoteId, $couponCode, $store = null): bool
    {
        $quote = $this->_getQuote($quoteId, $store);

        if (!$quote->getItemsCount()) {
            $this->_fault('quote_is_empty');
        }

        $oldCouponCode = $quote->getCouponCode();
        if (!strlen($couponCode) && !strlen($oldCouponCode)) {
            return false;
        }

        try {
            $quote->getShippingAddress()->setCollectShippingRates(true);
            $quote->setCouponCode(strlen($couponCode) ? $couponCode : '')
                ->collectTotals()
                ->save();
        } catch (Exception $e) {
            $this->_fault('cannot_apply_coupon_code', $e->getMessage());
        }

        if ($couponCode) {
            if ($couponCode != $quote->getCouponCode()) {
                $this->_fault('coupon_code_is_not_valid');
            }
        }

        return true;
    }
}
