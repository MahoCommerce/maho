<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

/**
 * Customer address model
 *
 * @package    Mage_Customer
 *
 * @method Mage_Customer_Model_Resource_Customer _getResource()
 * @method Mage_Customer_Model_Resource_Customer getResource()
 * @method Mage_Customer_Model_Resource_Customer_Collection getCollection()
 *
 * @method bool hasEmail()
 */
class Mage_Customer_Model_Address extends Mage_Customer_Model_Address_Abstract
{
    protected ?Mage_Customer_Model_Customer $_customer = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('customer/address');
    }

    /**
     * Retrieve address customer identifier
     */
    #[\Override]
    public function getCustomerId(): ?int
    {
        $value = $this->getData('customer_id') ?: $this->getParentId();
        return $value === null ? null : (int) $value;
    }

    /**
     * Declare address customer identifier
     *
     * @param int $id
     * @return $this
     */
    public function setCustomerId(int|string|null $id): static
    {
        $this->setParentId($id);
        $this->setData('customer_id', $id);
        return $this;
    }

    /**
     * Retrieve address customer
     *
     * @return Mage_Customer_Model_Customer|false
     */
    public function getCustomer(): false|\Mage_Customer_Model_Customer|null
    {
        if (!$this->getCustomerId()) {
            return false;
        }
        if (empty($this->_customer)) {
            $this->_customer = Mage::getModel('customer/customer')
                ->load($this->getCustomerId());
        }
        return $this->_customer;
    }

    /**
     * Specify address customer
     *
     * @return $this
     */
    public function setCustomer(Mage_Customer_Model_Customer $customer): static
    {
        $this->_customer = $customer;
        if ($this->getCustomerId() != $customer->getId()) {
            $this->setCustomerId($customer->getId());
        }
        return $this;
    }

    /**
     * Delete customer address
     *
     * @return $this
     */
    #[\Override]
    public function delete(): static
    {
        parent::delete();
        $this->setData([]);
        return $this;
    }

    /**
     * Retrieve address entity attributes
     *
     * @return array<string, Mage_Eav_Model_Entity_Attribute_Abstract>
     */
    public function getAttributes(): array
    {
        $attributes = $this->getData('attributes');
        if (is_null($attributes)) {
            $attributes = $this->_getResource()
                ->loadAllAttributes($this)
                ->getSortedAttributes();
            $this->setData('attributes', $attributes);
        }
        return $attributes;
    }

    public function __clone()
    {
        $this->setId(null);
    }

    /**
     * Return Entity Type instance
     */
    public function getEntityType(): Mage_Eav_Model_Entity_Type
    {
        return $this->_getResource()->getEntityType();
    }

    /**
     * Return Entity Type ID
     *
     * @return int
     */
    public function getEntityTypeId(): ?int
    {
        $entityTypeId = $this->getData('entity_type_id');
        if (!$entityTypeId) {
            $entityTypeId = $this->getEntityType()->getId();
            $this->setData('entity_type_id', $entityTypeId);
        }
        return $entityTypeId;
    }

    #[\Override]
    public function getRegionId(): ?int
    {
        $value = $this->getData('region_id');
        return $value ? (int) $value : null;
    }

    public function setRegionId(int|string|null $value): static
    {
        return $this->setData('region_id', (int) $value);
    }

    public function getEmail(): ?string
    {
        $value = $this->getData('email');
        return $value === null ? null : (string) $value;
    }

    public function getPostIndex(): ?int
    {
        $value = $this->getData('post_index');
        return $value === null ? null : (int) $value;
    }

    /**
     * A customer that is not saved yet, such as a new customer in the admin, has no ID, so the address reads the
     * customer that it holds.
     */
    #[\Override]
    protected function getConditionCustomer(): ?Mage_Customer_Model_Customer
    {
        $customer = $this->_customer ?: $this->getCustomer();
        return $customer instanceof Mage_Customer_Model_Customer ? $customer : null;
    }
}
