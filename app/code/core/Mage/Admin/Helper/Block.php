<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Admin
 */

class Mage_Admin_Helper_Block extends Mage_Core_Helper_Abstract
{
    /**
     * Types cache, by block type
     *
     * @var array<string, int>
     */
    protected array $_allowedTypes;

    public function __construct()
    {
        $this->_allowedTypes = Mage::getResourceModel('admin/block')->getAllowedTypes();
    }

    /**
     * Return true when $type is on the allowlist and the layout validator accepts a block of $type.
     *
     * @param string $type
     * @return bool
     */
    public function isTypeAllowed($type)
    {
        return is_string($type) && isset($this->_allowedTypes[$type])
            && !Mage::getSingleton('core/layout_validator')->isBlockTypeDisallowed($type);
    }

    /**
     *  Get disallowed names for block
     *
     * @return list<string>
     */
    public function getDisallowedBlockNames(): array
    {
        return Mage::getResourceModel('admin/block')->getDisallowedBlockNames();
    }
}
