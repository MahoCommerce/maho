<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

class Mage_Customer_Block_Account_Dashboard_Newsletter extends Mage_Core_Block_Template
{
    protected ?Mage_Newsletter_Model_Subscriber $_subscription = null;

    public function getSubscriptionObject(): Mage_Newsletter_Model_Subscriber
    {
        $this->_subscription ??= Mage::getModel('newsletter/subscriber')
            ->loadByCustomer(Mage::getSingleton('customer/session')->getCustomer());
        return $this->_subscription;
    }
}
