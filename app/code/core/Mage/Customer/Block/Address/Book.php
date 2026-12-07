<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

/**
 * Customer address book block
 *
 * @package    Mage_Customer
 */
class Mage_Customer_Block_Address_Book extends Mage_Core_Block_Template
{
    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->getLayout()->getBlock('head')
            ->setTitle(Mage::helper('customer')->__('Address Book'));

        return parent::_prepareLayout();
    }

    public function getAddAddressUrl(): string
    {
        return $this->getUrl('customer/address/new', ['_secure' => true]);
    }

    public function getBackUrl(): string
    {
        if ($this->getRefererUrl()) {
            return $this->getRefererUrl();
        }
        return $this->getUrl('customer/account/', ['_secure' => true]);
    }

    public function getDeleteUrl(): string
    {
        return $this->getUrl(
            'customer/address/delete',
            [Mage_Core_Model_Url::FORM_KEY => Mage::getSingleton('core/session')->getFormKey()],
        );
    }

    public function getAddressEditUrl(Mage_Customer_Model_Address $address): string
    {
        return $this->getUrl('customer/address/edit', ['_secure' => true, 'id' => $address->getId()]);
    }

    /**
     * @return Mage_Customer_Model_Address
     */
    public function getPrimaryBillingAddress(): ?Mage_Customer_Model_Address
    {
        return $this->getCustomer()->getPrimaryBillingAddress();
    }

    /**
     * @return Mage_Customer_Model_Address
     */
    public function getPrimaryShippingAddress(): ?Mage_Customer_Model_Address
    {
        return $this->getCustomer()->getPrimaryShippingAddress();
    }

    public function hasPrimaryAddress(): bool
    {
        return $this->getPrimaryBillingAddress() || $this->getPrimaryShippingAddress();
    }

    /**
     * @return bool|Mage_Customer_Model_Address[]
     */
    public function getAdditionalAddresses(): bool|array
    {
        $addresses = $this->getCustomer()->getAdditionalAddresses();
        return empty($addresses) ? false : $addresses;
    }

    public function getAddressHtml(Mage_Customer_Model_Address $address): ?string
    {
        return $address->format('html');
        //return $address->toString($address->getHtmlFormat());
    }

    /**
     * @return Mage_Customer_Model_Customer
     */
    public function getCustomer(): ?Mage_Customer_Model_Customer
    {
        $customer = $this->getData('customer');
        if (is_null($customer)) {
            $customer = Mage::getSingleton('customer/session')->getCustomer();
            $this->setData('customer', $customer);
        }
        return $customer;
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
