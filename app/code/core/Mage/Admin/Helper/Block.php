<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Admin
 */

class Mage_Admin_Helper_Block extends Mage_Core_Helper_Abstract
{
    /**
     * Types cache
     *
     * @var array
     */
    protected $_allowedTypes;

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
        return is_string($type) && isset($this->_allowedTypes[$type]) && !$this->isTypeDisallowed($type);
    }

    /**
     * Return true when a custom layout update cannot create a block of $type: an admin block, or a class on
     * the validators/custom_layout/disallowed_block list or a subclass of one. The check uses the class that
     * $type gives, so another spelling of the same block gets the same result.
     */
    public function isTypeDisallowed(string $type): bool
    {
        $update = new \Maho\Simplexml\Element('<config/>');
        $update->addChild('block')->addAttribute('type', $type);
        return !Mage::getModel('core/layout_validator')->isValid($update);
    }

    /**
     *  Get disallowed names for block
     *
     * @return array
     */
    public function getDisallowedBlockNames()
    {
        return Mage::getResourceModel('admin/block')->getDisallowedBlockNames();
    }
}
