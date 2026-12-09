<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Source_Catalog_ListSort
{
    /**
     * @return list<array{label: string, value: string}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        $options[] = [
            'label' => Mage::helper('catalog')->__('Best Value'),
            'value' => 'position',
        ];
        foreach ($this->_getCatalogConfig()->getAttributesUsedForSortBy() as $attribute) {
            $options[] = [
                'label' => Mage::helper('catalog')->__($attribute['frontend_label']),
                'value' => $attribute['attribute_code'],
            ];
        }
        foreach ($this->_getCatalogConfig()->getAutomaticSortOptions() as $code => $label) {
            $options[] = ['label' => $label, 'value' => $code];
        }
        return $options;
    }

    /**
     * Retrieve Catalog Config Singleton
     */
    protected function _getCatalogConfig(): Mage_Catalog_Model_Config
    {
        return Mage::getSingleton('catalog/config');
    }
}
