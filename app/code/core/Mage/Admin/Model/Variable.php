<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Admin
 */

declare(strict_types=1);

/**
 * @method Mage_Admin_Model_Resource_Variable _getResource()
 * @method Mage_Admin_Model_Resource_Variable getResource()
 * @method Mage_Admin_Model_Resource_Variable_Collection getCollection()
 */
class Mage_Admin_Model_Variable extends Mage_Core_Model_Abstract
{
    /**
     * Initialize variable model
     */
    #[\Override]
    protected function _construct()
    {
        $this->_init('admin/variable');
    }

    /**
     * @return list<string>|true
     */
    public function validate(): array|true
    {
        $errors = [];

        if (!Mage::helper('core')->isValidNotBlank($this->getVariableName())) {
            $errors[] = Mage::helper('adminhtml')->__('Variable Name is required field.');
        }

        if (!Mage::helper('core')->isValidRegex((string) $this->getVariableName(), '/^[-_a-zA-Z0-9\/]*$/')) {
            $errors[] = Mage::helper('adminhtml')->__('Variable Name is incorrect.');
        }

        if (Mage::getModel('adminhtml/email_pathValidator')->isValid($this->getVariableName())) {
            $errors[] = Mage::helper('adminhtml')->__('Encrypted configuration paths cannot be used as variables.');
        }

        if (!in_array($this->getIsAllowed(), ['0', '1'])) {
            $errors[] = Mage::helper('adminhtml')->__('Is Allowed is required field.');
        }

        if (empty($errors)) {
            return true;
        }
        return $errors;
    }

    /**
     * Check is config directive with given path can be parsed via configDirective method
     *
     * @param string $path
     * @return bool
     */
    public function isPathAllowed($path)
    {
        return Mage::helper('admin/variable')->isPathAllowed($path);
    }

    public function getIsAllowed(): ?bool
    {
        $value = $this->getData('is_allowed');
        return $value === null ? null : (bool) $value;
    }

    public function getVariableName(): ?string
    {
        $value = $this->getData('variable_name');
        return $value === null ? null : (string) $value;
    }

}
