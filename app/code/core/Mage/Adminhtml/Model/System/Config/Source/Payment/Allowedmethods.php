<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Source_Payment_Allowedmethods extends Mage_Adminhtml_Model_System_Config_Source_Payment_Allmethods
{
    /**
     * @return array<string, Mage_Payment_Model_Method_Abstract>
     */
    protected function _getPaymentMethods(): array
    {
        return Mage::getSingleton('payment/config')->getActiveMethods();
    }

    /**
     * Return the options of the parent for the active payment methods only. Leave out a group with no active method.
     *
     * @return array<string, array{value: string, label: string}|array{label: string, value?: array<string, array{value: string, label: string}>}>
     */
    #[\Override]
    public function toOptionArray(): array
    {
        $activeMethods = $this->_getPaymentMethods();
        $options = [];
        foreach (parent::toOptionArray() as $code => $option) {
            $value = $option['value'] ?? [];
            if (is_array($value)) {
                $value = array_intersect_key($value, $activeMethods);
                if ($value !== []) {
                    $options[$code] = ['label' => $option['label'], 'value' => $value];
                }
            } elseif (isset($activeMethods[$value])) {
                $options[$code] = $option;
            }
        }
        return $options;
    }
}
