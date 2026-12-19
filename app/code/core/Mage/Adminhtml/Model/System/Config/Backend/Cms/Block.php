<?php

/**
 * The identifier of a CMS block. Saving refuses an identifier that no block has.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Backend_Cms_Block extends Mage_Core_Model_Config_Data
{
    #[\Override]
    protected function _beforeSave(): static
    {
        $identifier = trim((string) $this->getValue());
        $this->setValue($identifier);
        if ($identifier !== '' && !Mage::getResourceModel('cms/block_collection')->addFieldToFilter('identifier', $identifier)->getSize()) {
            Mage::throwException(Mage::helper('adminhtml')->__('There is no CMS block with the identifier "%s".', $identifier));
        }
        return parent::_beforeSave();
    }
}
