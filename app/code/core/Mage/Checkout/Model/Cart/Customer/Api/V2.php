<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_Checkout_Model_Cart_Customer_Api_V2 extends Mage_Checkout_Model_Cart_Customer_Api
{
    /**
     * Prepare customer entered data for implementing
     *
     * @param  object $data
     */
    #[\Override]
    protected function _prepareCustomerData(array|\stdClass $data): array
    {
        return parent::_prepareCustomerData(get_object_vars($data));
    }

    /**
     * Prepare customer entered data for implementing
     *
     * @param  object $data
     */
    #[\Override]
    protected function _prepareCustomerAddressData(array|\stdClass $data): ?array
    {
        if (is_array($data)) {
            $dataAddresses = [];
            foreach ($data as $addressItem) {
                $dataAddresses[] = get_object_vars($addressItem);
            }
            return parent::_prepareCustomerAddressData($dataAddresses);
        }

        return null;
    }
}
