<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type SourceOption from Mage_Eav_Model_Entity_Attribute_Source_Interface
 */
class Mage_Adminhtml_Model_System_Config_Source_Shipping_Taxclass
{
    /**
     * @return list<SourceOption>
     */
    public function toOptionArray(): array
    {
        return Mage::getModel('tax/class_source_product')->toOptionArray();
    }
}
