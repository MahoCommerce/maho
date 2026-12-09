<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CurrencySymbol
 */

declare(strict_types=1);

class Mage_CurrencySymbol_Helper_Data extends Mage_Core_Helper_Data
{
    #[\Override]
    protected ?string $_moduleName = 'Mage_CurrencySymbol';

    /**
     * Get currency display options
     *
     * @return array{symbol?: string}
     */
    public function getCurrencyOptions(string $baseCode): array
    {
        $currencyOptions = [];
        $currencySymbol = Mage::getModel('currencysymbol/system_currencysymbol');
        if ($currencySymbol) {
            $customCurrencySymbol = $currencySymbol->getCurrencySymbol($baseCode);

            if ($customCurrencySymbol) {
                $currencyOptions['symbol'] = $customCurrencySymbol;
            }
        }

        return $currencyOptions;
    }
}
