<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

class Mage_Customer_Model_Resource_Address extends Mage_Eav_Model_Entity_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $resource = Mage::getSingleton('core/resource');
        $this->setType('customer_address')->setConnection(
            $resource->getConnection('customer_read'),
            $resource->getConnection('customer_write'),
        );
    }

    /**
     * Set default shipping to address
     *
     * @return $this
     */
    #[\Override]
    protected function _afterSave(\Maho\DataObject $address): static
    {
        if ($address->getIsCustomerSaveTransaction()) {
            return $this;
        }
        if ($address->getId() && ($address->getIsDefaultBilling() || $address->getIsDefaultShipping())) {
            $customer = Mage::getModel('customer/customer')
                ->load($address->getCustomerId());

            if ($address->getIsDefaultBilling()) {
                $customer->setDefaultBilling($address->getId());
            }
            if ($address->getIsDefaultShipping()) {
                $customer->setDefaultShipping($address->getId());
            }
            $customer->save();
        }
        return $this;
    }

    /**
     * Remove a deleted address from the default billing and shipping address of its customer.
     *
     * @return $this
     */
    #[\Override]
    protected function _afterDelete(\Maho\DataObject $address): static
    {
        parent::_afterDelete($address);
        if (!$address->getCustomerId()) {
            return $this;
        }
        $customer = Mage::getModel('customer/customer')->load($address->getCustomerId());
        foreach (['default_billing', 'default_shipping'] as $code) {
            if ($customer->getId() && (int) $customer->getData($code) === (int) $address->getId()) {
                $customer->setData($code)->getResource()->saveAttribute($customer, $code);
            }
        }
        return $this;
    }
}
