<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

/**
 * Class Mage_Customer_Block_Widget_Abstract
 *
 * @package    Mage_Customer
 */
class Mage_Customer_Block_Widget_Abstract extends Mage_Core_Block_Template
{
    /**
     * @return string|null
     */
    public function getConfig(string $key): false|string|null
    {
        /** @var Mage_Customer_Helper_Address $helper */
        $helper = $this->helper('customer/address');
        return $helper->getConfig($key);
    }

    /**
     * @return string
     */
    public function getFieldIdFormat(): ?string
    {
        if (!$this->hasData('field_id_format')) {
            $this->setData('field_id_format', '%s');
        }
        return $this->getData('field_id_format');
    }

    /**
     * @return string
     */
    public function getFieldNameFormat(): ?string
    {
        if (!$this->hasData('field_name_format')) {
            $this->setData('field_name_format', '%s');
        }
        return $this->getData('field_name_format');
    }

    public function getFieldId(string $field): string
    {
        return sprintf($this->getFieldIdFormat(), $field);
    }

    public function getFieldName(string $field): string
    {
        return sprintf($this->getFieldNameFormat(), $field);
    }

    /**
     * Retrieve customer attribute instance
     *
     * @return Mage_Customer_Model_Attribute|false
     */
    protected function _getAttribute(string $attributeCode): false|Mage_Customer_Model_Attribute
    {
        return Mage::getSingleton('eav/config')->getAttribute('customer', $attributeCode);
    }

    public function getObject(): ?\Maho\DataObject
    {
        return $this->getData('object');
    }

    public function setObject(?\Maho\DataObject $value): static
    {
        return $this->setData('object', $value);
    }
}
