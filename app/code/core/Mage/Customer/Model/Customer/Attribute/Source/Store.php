<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

class Mage_Customer_Model_Customer_Attribute_Source_Store extends Mage_Eav_Model_Entity_Attribute_Source_Table
{
    /**
     * @var array<int|string, string>|null
     */
    protected ?array $_storeLabels = null;

    #[\Override]
    public function getAllOptions(bool $withEmpty = true, bool $defaultValues = false): array
    {
        if (!$this->_options) {
            $collection = Mage::getResourceModel('core/store_collection');
            if ($this->getAttribute()->getAttributeCode() == 'store_id') {
                $collection->setWithoutDefaultFilter();
            }
            $this->_options = Mage::getSingleton('adminhtml/system_store')->getStoreValuesForForm();
            if ($this->getAttribute()->getAttributeCode() == 'created_in') {
                array_unshift($this->_options, ['value' => '0', 'label' => Mage::helper('customer')->__('Admin')]);
            }
        }
        return $this->_options;
    }

    /**
     * @return list<string>|string|false
     */
    #[\Override]
    public function getOptionText(int|string|null $value): array|string|false
    {
        if (!$value) {
            $value = '0';
        }

        if ($this->_storeLabels === null) {
            $collection = Mage::getResourceModel('core/store_collection');
            if ($this->getAttribute()->getAttributeCode() == 'store_id') {
                $collection->setWithoutDefaultFilter();
            }
            $options = $collection->load()->toOptionArray();
            if ($this->getAttribute()->getAttributeCode() == 'created_in') {
                array_unshift($options, ['value' => '0', 'label' => Mage::helper('customer')->__('Admin')]);
            }
            $this->_storeLabels = array_column($options, 'label', 'value');
        }

        if (strpos((string) $value, ',')) {
            $values = [];
            foreach (explode(',', (string) $value) as $val) {
                if (isset($this->_storeLabels[$val])) {
                    $values[] = $this->_storeLabels[$val];
                }
            }
            return $values;
        }
        return $this->_storeLabels[$value] ?? false;
    }
}
