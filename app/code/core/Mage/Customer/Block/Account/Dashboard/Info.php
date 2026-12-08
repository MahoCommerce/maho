<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

class Mage_Customer_Block_Account_Dashboard_Info extends Mage_Core_Block_Template
{
    private ?Mage_Newsletter_Model_Subscriber $_subscription = null;

    public function getCustomer(): Mage_Customer_Model_Customer
    {
        return Mage::getSingleton('customer/session')->getCustomer();
    }

    public function getChangePasswordUrl(): string
    {
        return Mage::getUrl('*/account/edit/changepass/1');
    }

    /**
     * Whether the two-factor authentication feature is available to customers
     */
    public function isTwofaAllowed(): bool
    {
        return Mage::getStoreConfigFlag('customer/password/allow_2fa');
    }

    public function getTwofaUrl(): string
    {
        return Mage::getUrl('*/account/twofa');
    }

    /**
     * Get Customer Subscription Object Information
     */
    public function getSubscriptionObject(): Mage_Newsletter_Model_Subscriber
    {
        $this->_subscription ??= Mage::getModel('newsletter/subscriber')->loadByCustomer(
            Mage::getSingleton('customer/session')->getCustomer(),
        );

        return $this->_subscription;
    }

    /**
     * Gets Customer subscription status
     */
    public function getIsSubscribed(): bool
    {
        return $this->getSubscriptionObject()->isSubscribed();
    }

    /**
     *  Newsletter module availability
     */
    public function isNewsletterEnabled(): bool
    {
        return $this->getLayout()->getBlockSingleton('customer/form_register')->isNewsletterEnabled();
    }
}
