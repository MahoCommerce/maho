<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Source_Customer_Group
{
    /**
     * @var list<array{value: int|'', label: string}>|null
     */
    protected ?array $_options = null;

    /**
     * @return list<array{value: int|'', label: string}> the customer groups, with the group IDs as values
     */
    public function toOptionArray(): array
    {
        if (!$this->_options) {
            $this->_options = array_map(
                static fn(array $option): array => ['value' => (int) $option['value'], 'label' => (string) $option['label']],
                Mage::getResourceModel('customer/group_collection')->setRealGroupsFilter()->loadData()->toOptionArray(),
            );
            array_unshift($this->_options, ['value' => '', 'label' => Mage::helper('adminhtml')->__('-- Please Select --')]);
        }
        return $this->_options;
    }
}
