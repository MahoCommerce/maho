<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Usa
 */

declare(strict_types=1);

class Mage_Usa_Model_Shipping_Carrier_Ups_Source_Pickup extends Mage_Usa_Model_Shipping_Carrier_Abstract_Source_Code
{
    #[\Override]
    protected string $_carrierModel = 'usa/shipping_carrier_ups';
    #[\Override]
    protected string $_codeType = 'pickup';

    /**
     * Each entry is a label/code pair, and the label is not translated at the source.
     *
     * @param array{label: string, code: string}|string $label
     */
    #[\Override]
    protected function getLabel(int|string $value, array|string $label): string
    {
        return Mage::helper('usa')->__($label['label']);
    }
}
