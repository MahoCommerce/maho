<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

/**
 * @phpstan-import-type SourceOption from Mage_Eav_Model_Entity_Attribute_Source_Interface
 * @template TCollection of Mage_Eav_Model_Entity_Collection_Abstract = Mage_Eav_Model_Entity_Collection_Abstract
 */
abstract class Mage_Eav_Model_Entity_Attribute_Source_Abstract implements Mage_Eav_Model_Entity_Attribute_Source_Interface
{
    /**
     * Reference to the attribute instance
     */
    protected ?Mage_Eav_Model_Entity_Attribute_Abstract $_attribute = null;

    /**
     * Options array
     *
     * @var list<SourceOption>|null
     */
    protected ?array $_options = null;

    /**
     * Set attribute instance
     *
     * @return $this
     */
    public function setAttribute(Mage_Eav_Model_Entity_Attribute_Abstract $attribute): static
    {
        $this->_attribute = $attribute;
        return $this;
    }

    /**
     * Get attribute instance
     *
     * @return Mage_Eav_Model_Entity_Attribute_Abstract
     */
    public function getAttribute(): ?Mage_Eav_Model_Entity_Attribute_Abstract
    {
        return $this->_attribute;
    }

    /**
     * Get a text for option value
     *
     * @param  string|int $value
     * @return string|list<string>|false
     */
    #[\Override]
    public function getOptionText($value): mixed
    {
        $options = $this->getAllOptions();
        // Fixed for tax_class_id and custom_design
        if (count($options)) {
            foreach ($options as $option) {
                if (isset($option['value']) && $option['value'] == $value) {
                    return $option['label'] ?? $option['value'];
                }
            } // End
        }
        return false;
    }

    /**
     * @return string|null|array<mixed>
     */
    public function getOptionId(string $value): array|int|string|null
    {
        $bcWarning = false;
        foreach ($this->getAllOptions() as $option) {
            if (strcasecmp($option['label'], $value) == 0) {
                return $option['value'];
            }
            if ($option['value'] == $value) {
                $bcWarning = true;
            }
        }
        if ($bcWarning) {
            Mage::log(
                'Mage_Eav_Model_Entity_Attribute_Source_Abstract::getOptionId() no longer accepts option_id as param',
                Mage::LOG_WARNING,
            );
        }
        return null;
    }

    /**
     * Add Value Sort To Collection Select
     *
     * @param TCollection $collection
     */
    public function addValueSortToCollection(Mage_Eav_Model_Entity_Collection_Abstract $collection, string $dir = \Maho\Data\Collection::SORT_ORDER_DESC): static
    {
        return $this;
    }

    /**
     * Get a text for index option value
     *
     * @param string|int $value
     * @return string|bool|array<mixed>
     */
    public function getIndexOptionText(int|string|null $value): array|bool|string
    {
        return $this->getOptionText($value);
    }
}
