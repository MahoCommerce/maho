<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

class Mage_Customer_Block_Account_Dashboard extends Mage_Core_Block_Template
{
    protected ?Mage_Newsletter_Model_Subscriber $_subscription = null;

    /**
     * @return Mage_Customer_Model_Customer
     */
    public function getCustomer()
    {
        return Mage::getSingleton('customer/session')->getCustomer();
    }

    /**
     * @return string
     */
    public function getAccountUrl()
    {
        return Mage::getUrl('customer/account/edit', ['_secure' => true]);
    }

    /**
     * @return string
     */
    public function getAddressesUrl()
    {
        return Mage::getUrl('customer/address/index', ['_secure' => true]);
    }

    /**
     * @param Mage_Customer_Model_Address $address
     * @return string
     */
    public function getAddressEditUrl($address)
    {
        return Mage::getUrl('customer/address/edit', ['_secure' => true, 'id' => $address->getId()]);
    }

    /**
     * @return string
     */
    public function getOrdersUrl()
    {
        return Mage::getUrl('customer/order/index', ['_secure' => true]);
    }

    /**
     * @return string
     */
    public function getReviewsUrl()
    {
        return Mage::getUrl('review/customer/index', ['_secure' => true]);
    }

    /**
     * @return string
     */
    public function getWishlistUrl()
    {
        return Mage::helper('customer')->getWishlistUrl();
    }

    /**
     * @todo LTS add tags URL
     */
    public function getTagsUrl(): void {}

    /**
     * @return Mage_Newsletter_Model_Subscriber
     */
    public function getSubscriptionObject(): ?\Mage_Newsletter_Model_Subscriber
    {
        $this->_subscription ??= Mage::getModel('newsletter/subscriber')->loadByCustomer($this->getCustomer());

        return $this->_subscription;
    }

    /**
     * @return string
     */
    public function getManageNewsletterUrl()
    {
        return $this->getUrl('*/newsletter/manage');
    }

    /**
     * @return string
     */
    public function getSubscriptionText()
    {
        if ($this->getSubscriptionObject()->isSubscribed()) {
            return Mage::helper('customer')->__('You are currently subscribed to our newsletter.');
        }

        return Mage::helper('customer')->__('You are not subscribed to our newsletter.');
    }

    /**
     * @return false|Mage_Customer_Model_Address[]
     */
    public function getPrimaryAddresses()
    {
        $addresses = $this->getCustomer()->getPrimaryAddresses();
        if (empty($addresses)) {
            return false;
        }
        return $addresses;
    }

    /**
     * Get back url in account dashboard
     *
     * This method is copypasted in:
     * Mage_Wishlist_Block_Customer_Wishlist  - because of strange inheritance
     * Mage_Customer_Block_Address_Book - because of secure url
     *
     * @return string
     */
    public function getBackUrl()
    {
        // the RefererUrl must be set in appropriate controller
        if ($this->getRefererUrl()) {
            return $this->getRefererUrl();
        }
        return $this->getUrl('customer/account/');
    }

    public function getRefererUrl(): ?string
    {
        $value = $this->getData('referer_url');
        return $value === null ? null : (string) $value;
    }

    public function setRefererUrl(?string $value): static
    {
        return $this->setData('referer_url', $value);
    }
}
