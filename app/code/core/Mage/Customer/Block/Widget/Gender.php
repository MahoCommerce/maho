<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

class Mage_Customer_Block_Widget_Gender extends Mage_Customer_Block_Widget_Abstract
{
    /**
     * Initialize block
     */
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('customer/widget/gender.phtml');
    }

    /**
     * Check if gender attribute enabled in system
     */
    public function isEnabled(): bool
    {
        return (bool) $this->_getAttribute('gender')->getIsVisible();
    }

    /**
     * Check if gender attribute marked as required
     */
    public function isRequired(): bool
    {
        return (bool) $this->_getAttribute('gender')->getIsRequired();
    }

    /**
     * Get current customer from session
     */
    public function getCustomer(): Mage_Customer_Model_Customer
    {
        return Mage::getSingleton('customer/session')->getCustomer();
    }
}
