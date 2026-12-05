<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

class Mage_Payment_Model_Source_Cctype
{
    /**
     * Allowed CC types
     *
     * @var list<string>
     */
    protected array $_allowedTypes = [];

    /**
     * Return allowed cc types for current method
     *
     * @return list<string>
     */
    public function getAllowedTypes(): array
    {
        return $this->_allowedTypes;
    }

    /**
     * Setter for allowed types
     *
     * @param list<string> $values
     */
    public function setAllowedTypes(array $values): static
    {
        $this->_allowedTypes = $values;
        return $this;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        /**
         * making filter by allowed cards
         */
        $allowed = $this->getAllowedTypes();
        $options = [];

        foreach (Mage::getSingleton('payment/config')->getCcTypes() as $code => $name) {
            if (in_array($code, $allowed) || !count($allowed)) {
                $options[] = [
                    'value' => $code,
                    'label' => $name,
                ];
            }
        }

        return $options;
    }
}
