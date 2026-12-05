<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Admin
 */

declare(strict_types=1);

/**
 * @method Mage_Admin_Model_Resource_Block _getResource()
 * @method Mage_Admin_Model_Resource_Block getResource()
 * @method Mage_Admin_Model_Resource_Block_Collection getCollection()
 */
class Mage_Admin_Model_Block extends Mage_Core_Model_Abstract
{
    /**
     * Initialize variable model
     */
    #[\Override]
    protected function _construct()
    {
        $this->_init('admin/block');
    }

    /**
     * @return list<string>|true
     */
    public function validate(): array|true
    {
        $errors = [];

        if (!Mage::helper('core')->isValidNotBlank($this->getBlockName())) {
            $errors[] = Mage::helper('adminhtml')->__('Block Name is required field.');
        }

        $disallowedBlockNames = Mage::helper('admin/block')->getDisallowedBlockNames();
        if (in_array($this->getBlockName(), $disallowedBlockNames)
            || Mage::getSingleton('core/layout_validator')->isBlockTypeDisallowed((string) $this->getBlockName())
        ) {
            $errors[] = Mage::helper('adminhtml')->__('Block Name is disallowed.');
        }

        if (!Mage::helper('core')->isValidRegex((string) $this->getBlockName(), '/^[-_a-zA-Z0-9]+\/[-_a-zA-Z0-9\/]+$/')) {
            $errors[] = Mage::helper('adminhtml')->__('Block Name is incorrect.');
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
     * Check is block with such type allowed for parsing via blockDirective method
     *
     * @param string $type
     * @return bool
     */
    public function isTypeAllowed($type)
    {
        return Mage::helper('admin/block')->isTypeAllowed($type);
    }

    public function getBlockName(): ?string
    {
        $value = $this->getData('block_name');
        return $value === null ? null : (string) $value;
    }

    public function getIsAllowed(): ?bool
    {
        $value = $this->getData('is_allowed');
        return $value === null ? null : (bool) $value;
    }

}
