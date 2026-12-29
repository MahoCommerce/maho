<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

/**
 * @extends Mage_Eav_Model_Entity_Abstract<Mage_Customer_Model_Customer>
 */
class Mage_Customer_Model_Resource_Customer extends Mage_Eav_Model_Entity_Abstract
{
    public function __construct()
    {
        parent::__construct();
        $this->setType('customer');
        $this->setConnection('customer_read', 'customer_write');
    }

    /**
     * Retrieve customer entity default attributes
     *
     * @return list<string>
     */
    #[\Override]
    protected function _getDefaultAttributes(): array
    {
        return [
            'entity_type_id',
            'attribute_set_id',
            'created_at',
            'updated_at',
            'increment_id',
            'store_id',
            'website_id',
        ];
    }

    /**
     * Check customer scope, email and confirmation key before saving
     *
     * @param Mage_Customer_Model_Customer $customer
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _beforeSave(\Maho\DataObject $customer): static
    {
        parent::_beforeSave($customer);

        if (!$customer->getEmail()) {
            throw Mage::exception('Mage_Customer', Mage::helper('customer')->__('Customer email is required'));
        }

        $this->assertEmailNotInUse($customer);

        // set confirmation key logic
        if ($customer->getForceConfirmed()) {
            $customer->setConfirmation(null);
        } elseif (!$customer->getId()) {
            // The link proves the email, which other flows trust. Staff and sign-in providers confirm with setForceConfirmed().
            $customer->setConfirmation($customer->getRandomConfirmationKey());
        }
        // remove customer confirmation key from database, if empty
        if (!$customer->getConfirmation()) {
            $customer->setConfirmation(null);
        }

        return $this;
    }

    /**
     * Refuse the email of $customer when another customer uses it, in the same website when the accounts are
     * for each website.
     *
     * @throws Mage_Core_Exception_Conflict
     */
    public function assertEmailNotInUse(Mage_Customer_Model_Customer $customer): void
    {
        $adapter = $this->_getWriteAdapter();
        $bind    = ['email' => $customer->getEmail()];

        $select = $adapter->select()
            ->from($this->getEntityTable(), [$this->getEntityIdField()])
            ->where((string) $adapter->getCaseInsensitiveEqualsSql('email', ':email'));
        if ($customer->getSharingConfig()->isWebsiteScope()) {
            $bind['website_id'] = (int) $customer->getWebsiteId();
            $select->where('website_id = :website_id');
        }
        if ($customer->getId()) {
            $bind['entity_id'] = (int) $customer->getId();
            $select->where('entity_id != :entity_id');
        }

        $result = $adapter->fetchOne($select, $bind);
        if ($result) {
            throw new Mage_Core_Exception_Conflict(
                Mage::helper('customer')->__('This email is already in use.'),
                Mage_Customer_Model_Customer::EXCEPTION_EMAIL_EXISTS,
            );
        }
    }

    /**
     * Save customer addresses and set default addresses in attributes backend. A new email or a new password
     * ends the email change that waits for its confirmation link.
     *
     * @param Mage_Customer_Model_Customer $customer
     */
    #[\Override]
    protected function _afterSave(\Maho\DataObject $customer): static
    {
        $this->_saveAddresses($customer);
        $oldEmail = (string) $customer->getOrigData('email');
        if (($oldEmail !== '' && strcasecmp($oldEmail, (string) $customer->getEmail()) !== 0)
            || $customer->dataHasChangedFor('password_created_at')
        ) {
            Mage::getResourceSingleton('customer/email_change')->deleteForCustomer((int) $customer->getId());
        }
        return parent::_afterSave($customer);
    }

    /**
     * Save/delete customer address
     */
    protected function _saveAddresses(Mage_Customer_Model_Customer $customer): static
    {
        $defaultBillingId  = $customer->getData('default_billing');
        $defaultShippingId = $customer->getData('default_shipping');
        foreach ($customer->getAddresses() as $address) {
            if ($address->getData('_deleted')) {
                if ($address->getId() == $defaultBillingId) {
                    $customer->setData('default_billing');
                }
                if ($address->getId() == $defaultShippingId) {
                    $customer->setData('default_shipping');
                }
                $address->delete();
            } else {
                if ($address->getParentId() != $customer->getId()) {
                    $address->setParentId($customer->getId() === null ? null : (int) $customer->getId());

                }

                if ($address->hasDataChanges()) {
                    $address->setStoreId($customer->getStoreId())
                        ->setIsCustomerSaveTransaction()
                        ->save();
                } else {
                    $address->setStoreId($customer->getStoreId())
                        ->setIsCustomerSaveTransaction();
                }

                if (($address->getIsPrimaryBilling() || $address->getIsDefaultBilling())
                    && $address->getId() != $defaultBillingId
                ) {
                    $customer->setData('default_billing', $address->getId());
                }
                if (($address->getIsPrimaryShipping() || $address->getIsDefaultShipping())
                    && $address->getId() != $defaultShippingId
                ) {
                    $customer->setData('default_shipping', $address->getId());
                }
            }
        }
        if ($customer->dataHasChangedFor('default_billing')) {
            $this->saveAttribute($customer, 'default_billing');
        }
        if ($customer->dataHasChangedFor('default_shipping')) {
            $this->saveAttribute($customer, 'default_shipping');
        }

        return $this;
    }

    /**
     * Retrieve select object for loading base entity row
     */
    #[\Override]
    protected function _getLoadRowSelect(Mage_Core_Model_Abstract $object, string|int|null $rowId): Maho\Db\Select
    {
        $select = parent::_getLoadRowSelect($object, $rowId);
        if ($object->getWebsiteId() && $object->getSharingConfig()->isWebsiteScope()) {
            $select->where('website_id =?', (int) $object->getWebsiteId());
        }

        return $select;
    }

    /**
     * Load customer by email
     *
     * @throws Mage_Core_Exception
     */
    public function loadByEmail(Mage_Customer_Model_Customer $customer, #[\SensitiveParameter] string $email, bool $testOnly = false): static
    {
        $adapter = $this->_getReadAdapter();
        $bind    = ['customer_email' => $email];
        $select  = $adapter->select()
            ->from($this->getEntityTable(), [$this->getEntityIdField()])
            ->where((string) $adapter->getCaseInsensitiveEqualsSql('email', ':customer_email'))
            ->order($adapter->getCheckSql('email = :customer_email', '0', '1'));

        if ($customer->getSharingConfig()->isWebsiteScope()) {
            if (!$customer->hasData('website_id')) {
                Mage::throwException(
                    Mage::helper('customer')->__('Customer website ID must be specified when using the website scope'),
                );
            }
            $bind['website_id'] = (int) $customer->getWebsiteId();
            $select->where('website_id = :website_id');
        }

        $customerId = $adapter->fetchOne($select, $bind);
        if ($customerId) {
            $this->load($customer, $customerId);
        } else {
            $customer->setData([]);
        }

        return $this;
    }

    /**
     * Change customer password
     */
    public function changePassword(Mage_Customer_Model_Customer $customer, #[\SensitiveParameter]
        string $newPassword): static
    {
        $customer->setPassword($newPassword)->setPasswordCreatedAt(time());
        $this->beginTransaction();
        try {
            $this->saveAttribute($customer, 'password_hash');
            $this->saveAttribute($customer, 'password_created_at');
            Mage::getResourceSingleton('customer/email_change')->deleteForCustomer((int) $customer->getId());
            $this->addCommitCallback($customer->keepOwnSession(...))->commit();
        } catch (Throwable $e) {
            $this->rollBack();
            throw $e;
        }
        return $this;
    }

    /**
     * Check whether there are email duplicates of customers in global scope
     */
    public function findEmailDuplicates(): bool
    {
        $adapter = $this->_getReadAdapter();
        $select  = $adapter->select()
            ->from($this->getTable('customer/entity'), ['email', 'cnt' => 'COUNT(*)'])
            ->group('email')
            ->order('cnt DESC')
            ->limit(1);
        $lookup = $adapter->fetchRow($select);
        if (empty($lookup)) {
            return false;
        }
        return $lookup['cnt'] > 1;
    }

    public function checkCustomerId(int $customerId): bool
    {
        $adapter = $this->_getReadAdapter();
        $bind    = ['entity_id' => $customerId];
        $select  = $adapter->select()
            ->from($this->getTable('customer/entity'), 'entity_id')
            ->where('entity_id = :entity_id')
            ->limit(1);

        $result = $adapter->fetchOne($select, $bind);
        if ($result) {
            return true;
        }
        return false;
    }

    /**
     * Get customer website id
     */
    public function getWebsiteId(int $customerId): ?string
    {
        $adapter = $this->_getReadAdapter();
        $bind    = ['entity_id' => $customerId];
        $select  = $adapter->select()
            ->from($this->getTable('customer/entity'), 'website_id')
            ->where('entity_id = :entity_id');

        $websiteId = $adapter->fetchOne($select, $bind);
        return $websiteId === null ? null : (string) $websiteId;
    }

    /**
     * Custom setter of increment ID if its needed
     */
    #[\Override]
    public function setNewIncrementId(\Maho\DataObject $object): static
    {
        if (Mage::getStoreConfig(Mage_Customer_Model_Customer::XML_PATH_GENERATE_HUMAN_FRIENDLY_ID)) {
            parent::setNewIncrementId($object);
        }
        return $this;
    }

    /**
     * Stores the hash of a new reset password link token and its creation time. The rp_token of the customer is
     * the hash too. The store never keeps the token itself.
     */
    public function changeResetPasswordLinkToken(Mage_Customer_Model_Customer $customer, string $newResetPasswordLinkToken): static
    {
        if ($newResetPasswordLinkToken !== '') {
            $customer->setRpToken(hash('sha256', $newResetPasswordLinkToken));
            $currentDate = Mage::app()->getLocale()->formatDateForDb('now');
            $customer->setRpTokenCreatedAt($currentDate);
            $this->saveAttribute($customer, 'rp_token');
            $this->saveAttribute($customer, 'rp_token_created_at');
        }
        return $this;
    }

    /**
     * Stores new reset password link customer Id
     *
     * @throws Exception
     */
    public function changeResetPasswordLinkCustomerId(
        Mage_Customer_Model_Customer $customer,
        string $newResetPasswordLinkCustomerId,
    ): static {
        if ($newResetPasswordLinkCustomerId !== '' && $newResetPasswordLinkCustomerId !== '0') {
            $customer->setRpCustomerId($newResetPasswordLinkCustomerId);
            $this->saveAttribute($customer, 'rp_customer_id');
        }
        return $this;
    }

    /**
     * Get password created at timestamp for a customer by id.
     * A customer without a value has time 0.
     */
    public function getPasswordTimestamp(int $customerId): int
    {
        // A read database can be late, and an old time signs out the customer who just changed the password
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()
            ->from(['t0' => $this->getEntityTable()], ['password_created_at' => 't2.value'])
            ->joinLeft(
                ['t1' => $this->getTable('eav/attribute')],
                't0.entity_type_id = t1.entity_type_id',
                [],
            )
            ->joinLeft(
                ['t2' => $this->getTable(['customer/entity', 'int'])],
                't1.attribute_id = t2.attribute_id AND t2.entity_id = t0.entity_id',
                [],
            )
            ->where('t0.entity_id = ?', $customerId)
            ->where('t1.attribute_code = ?', 'password_created_at');

        return (int) $adapter->fetchOne($select);
    }

    /**
     * Get email by customer ID.
     */
    public function getEmail(int $customerId): string|false
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getEntityTable(), 'email')
            ->where('entity_id = ?', $customerId);

        return $this->_getReadAdapter()->fetchOne($select);
    }
}
