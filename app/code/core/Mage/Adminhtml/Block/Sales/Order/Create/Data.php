<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Sales_Order_Create_Data extends Mage_Adminhtml_Block_Sales_Order_Create_Abstract
{
    /**
     * Retrieve available currency codes
     *
     * @return list<string>
     */
    public function getAvailableCurrencies(): array
    {
        // The order's store, not the admin store
        $store = $this->getStore();
        $codes = array_keys($store->getServeableCurrencyRates());

        // The base currency needs no rate to record an order in, even when kept off the storefront
        $baseCode = (string) $store->getBaseCurrencyCode();
        if (!in_array($baseCode, $codes, true)) {
            $codes[] = $baseCode;
        }

        return $codes;
    }

    /**
     * Retrieve curency name by code
     */
    #[\Deprecated(message: 'since 25.9.0')]
    public function getCurrencyName(string $code): string
    {
        return $code;
    }

    /**
     * Retrieve curency symbol by code
     */
    public function getCurrencySymbol(string $code): string
    {
        return Mage::app()->getLocale()->getCurrencySymbol($code);
    }

    /**
     * Retrieve current order currency code
     */
    public function getCurrentCurrencyCode(): string
    {
        return $this->getStore()->getCurrentCurrencyCode();
    }
}
