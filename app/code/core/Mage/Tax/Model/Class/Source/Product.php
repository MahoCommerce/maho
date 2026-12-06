<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

/**
 * @phpstan-import-type SourceOption from Mage_Eav_Model_Entity_Attribute_Source_Interface
 */
class Mage_Tax_Model_Class_Source_Product extends Mage_Eav_Model_Entity_Attribute_Source_Abstract
{
    #[\Override]
    public function getAllOptions(bool $withEmpty = false, bool $defaultValues = false): array
    {
        $this->_options ??= Mage::getResourceModel('tax/class_collection')
            ->addFieldToFilter('class_type', Mage_Tax_Model_Class::TAX_CLASS_TYPE_PRODUCT)
            ->load()
            ->toOptionArray();

        $options = $this->_options;
        array_unshift($options, ['value' => '0', 'label' => Mage::helper('tax')->__('None')]);
        if ($withEmpty) {
            array_unshift($options, ['value' => '', 'label' => Mage::helper('tax')->__('-- Please Select --')]);
        }
        return $options;
    }

    /**
     * Get a text for option value
     *
     * @param string|int $value
     * @return string|false
     */
    #[\Override]
    public function getOptionText($value): string|false
    {
        $options = $this->getAllOptions(false);

        foreach ($options as $item) {
            if ($item['value'] == $value) {
                return $item['label'];
            }
        }
        return false;
    }

    /**
     * @return list<SourceOption>
     */
    public function toOptionArray(): array
    {
        return $this->getAllOptions();
    }
}
