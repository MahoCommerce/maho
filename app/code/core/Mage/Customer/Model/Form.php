<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

/**
 * @extends Mage_Eav_Model_Form<Mage_Customer_Model_Attribute>
 */
class Mage_Customer_Model_Form extends Mage_Eav_Model_Form
{
    /**
     * Current module pathname
     */
    #[\Override]
    protected string $_moduleName = 'customer';

    /**
     * Current EAV entity type code
     */
    #[\Override]
    protected string $_entityTypeCode = 'customer';

    /**
     * Get EAV Entity Form Attribute Collection for Customer
     * exclude 'created_at'
     *
     * @return Mage_Eav_Model_Resource_Form_Attribute_Collection<Mage_Customer_Model_Attribute>
     */
    #[\Override]
    protected function _getFormAttributeCollection(): Mage_Eav_Model_Resource_Form_Attribute_Collection
    {
        $collection = parent::_getFormAttributeCollection()
            ->addFieldToFilter('attribute_code', ['neq' => 'created_at']);
        $setId = $this->getAttributeSetId();
        if ($setId) {
            $collection->addAttributeSetFilter($setId);
        }
        return $collection;
    }

    /**
     * Return the attribute set of the customer group of the form, or null when there is no entity.
     */
    public function getAttributeSetId(): ?int
    {
        if ($this->_entity === null) {
            return null;
        }
        return Mage::helper('customer')->getGroupAttributeSetId(
            $this->getCustomerGroupId(),
            (string) $this->getEntityType()->getEntityTypeCode(),
        );
    }

    /**
     * Return the customer group of the form: the one of the entity, then the one of the customer session.
     */
    public function getCustomerGroupId(): int
    {
        $entity = $this->_entity;
        if ($entity instanceof Mage_Customer_Model_Customer) {
            return (int) $entity->getGroupId();
        }
        if ($entity instanceof Mage_Sales_Model_Quote_Address) {
            return (int) $entity->getQuote()?->getCustomerGroupId();
        }
        if ($entity instanceof Mage_Sales_Model_Order_Address) {
            return (int) $entity->getOrder()?->getCustomerGroupId();
        }
        if ($entity instanceof Mage_Customer_Model_Address && $entity->getCustomer()) {
            return (int) $entity->getCustomer()->getGroupId();
        }

        // On the admin customer page, a new address belongs to the customer of the page
        $customer = Mage::registry('current_customer');
        if ($customer instanceof Mage_Customer_Model_Customer) {
            return (int) $customer->getGroupId();
        }

        // A new address without a customer belongs to a customer who registers now
        $session = Mage::getSingleton('customer/session');
        return $session->isLoggedIn()
            ? (int) $session->getCustomerGroupId()
            : Mage::helper('customer')->getDefaultCustomerGroupId($this->getStore());
    }
}
