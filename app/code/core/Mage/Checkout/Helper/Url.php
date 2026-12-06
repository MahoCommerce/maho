<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

class Mage_Checkout_Helper_Url extends Mage_Core_Helper_Url
{
    #[\Override]
    protected ?string $_moduleName = 'Mage_Checkout';

    /**
     * Retrieve shopping cart url
     */
    public function getCartUrl(): string
    {
        return $this->_getUrl('checkout/cart');
    }

    /**
     * Retrieve checkout url
     */
    public function getCheckoutUrl(): string
    {
        return $this->_getUrl('checkout/onepage');
    }

    /**
     * One Page (OP) checkout urls
     */
    public function getOPCheckoutUrl(): string
    {
        return $this->_getUrl('checkout/onepage');
    }

    /**
     * Url to Registration Page
     */
    public function getRegistrationUrl(): string
    {
        return $this->_getUrl('customer/account/create');
    }
}
