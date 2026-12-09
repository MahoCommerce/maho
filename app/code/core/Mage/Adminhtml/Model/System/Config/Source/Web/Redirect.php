<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Source_Web_Redirect
{
    /**
     * @return list<array{value: int, label: string}>
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 0, 'label' => Mage::helper('adminhtml')->__('No')],
            ['value' => 1, 'label' => Mage::helper('adminhtml')->__('Yes (302 Found)')],
            ['value' => 301, 'label' => Mage::helper('adminhtml')->__('Yes (301 Moved Permanently)')],
        ];
    }
}
