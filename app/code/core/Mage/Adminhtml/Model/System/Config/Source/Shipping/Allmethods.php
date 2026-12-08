<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Source_Shipping_Allmethods
{
    /**
     * Return the shipping methods of each carrier, grouped by carrier.
     * When $isActiveOnlyFlag is true, return only the methods of the active carriers.
     *
     * @return array<int|string, array{value: string, label: string}|array{label: ?string, value: list<array{value: string, label: string}>}>
     */
    public function toOptionArray(bool $isActiveOnlyFlag = false): array
    {
        $methods = [['value' => '', 'label' => '']];
        $carriers = Mage::getSingleton('shipping/config')->getAllCarriers();
        foreach ($carriers as $carrierCode => $carrierModel) {
            if (!$carrierModel->isActive() && $isActiveOnlyFlag) {
                continue;
            }
            $carrierMethods = $carrierModel->getAllowedMethods();
            if (!$carrierMethods) {
                continue;
            }
            $options = [];
            foreach ($carrierMethods as $methodCode => $methodTitle) {
                // Handle cases where methodTitle might be an array (e.g., nested shipping method groups)
                if (is_array($methodTitle)) {
                    foreach ($methodTitle as $subMethodCode => $subMethodTitle) {
                        $options[] = [
                            'value' => $carrierCode . '_' . $subMethodCode,
                            'label' => '[' . $carrierCode . '] ' . $subMethodTitle,
                        ];
                    }
                } else {
                    $options[] = [
                        'value' => $carrierCode . '_' . $methodCode,
                        'label' => '[' . $carrierCode . '] ' . $methodTitle,
                    ];
                }
            }
            $methods[$carrierCode] = [
                'label' => Mage::getStoreConfig('carriers/' . $carrierCode . '/title'),
                'value' => $options,
            ];
        }

        return $methods;
    }
}
