<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @method Mage_Sales_Model_Resource_Billing_Agreement _getResource()
 * @method Mage_Sales_Model_Resource_Billing_Agreement getResource()
 * @method Mage_Sales_Model_Resource_Billing_Agreement_Collection getCollection()
 */
class Mage_Sales_Model_Billing_Agreement extends Mage_Payment_Model_Billing_AgreementAbstract
{
    public const string STATUS_ACTIVE     = 'active';
    public const string STATUS_CANCELED   = 'canceled';

    /**
     * Related agreement orders
     *
     * @var list<int|Mage_Sales_Model_Order>
     */
    protected array $_relatedOrders = [];

    /**
     * Init model
     */
    #[\Override]
    protected function _construct()
    {
        $this->_init('sales/billing_agreement');
    }

    /**
     * Set created_at parameter
     */
    #[\Override]
    protected function _beforeSave()
    {
        $date = Mage::app()->getLocale()->formatDateForDb('now');
        if ($this->isObjectNew() && !$this->getCreatedAt()) {
            $this->setCreatedAt($date);
        } else {
            $this->setUpdatedAt($date);
        }
        return parent::_beforeSave();
    }

    /**
     * Save agreement order relations
     *
     * @return $this
     */
    #[\Override]
    protected function _afterSave()
    {
        if (!empty($this->_relatedOrders)) {
            $this->_saveOrderRelations();
        }
        return parent::_afterSave();
    }

    /**
     * Retrieve billing agreement status label
     *
     * @return string
     */
    public function getStatusLabel()
    {
        return match ($this->getStatus()) {
            self::STATUS_ACTIVE => Mage::helper('sales')->__('Active'),
            self::STATUS_CANCELED => Mage::helper('sales')->__('Canceled'),
            default => '',
        };
    }

    /**
     * Initialize token
     */
    #[\Override]
    public function initToken(): ?string
    {
        $this->_getAgreementMethod()->initBillingAgreementToken($this);
        return $this->getRedirectUrl();
    }

    /**
     * Get billing agreement details
     * Data from response is inside this object
     */
    #[\Override]
    public function verifyToken(): static
    {
        $this->_getAgreementMethod()->getBillingAgreementTokenInfo($this);
        return $this;
    }

    /**
     * Check for permissions
     *
     * @param int $customerIdSession
     * @return bool
     */
    public function canPerformAction($customerIdSession)
    {
        // Get the customer id from billing agreement and compare to logged in customer id
        return (int) $this->getCustomerId() === (int) $customerIdSession;
    }

    /**
     * Create billing agreement
     */
    #[\Override]
    public function place(): static
    {
        $this->verifyToken();

        $this->_getAgreementMethod()->placeBillingAgreement($this);

        $this->setCustomerId($this->getCustomer()->getId())
            ->setMethodCode($this->getMethodCode())
            ->setReferenceId($this->getBillingAgreementId())
            ->setStatus(self::STATUS_ACTIVE)
            ->setAgreementLabel($this->getPaymentMethodInstance()->getTitle())
            ->save();
        return $this;
    }

    /**
     * Cancel billing agreement
     */
    #[\Override]
    public function cancel(): static
    {
        $this->setStatus(self::STATUS_CANCELED);
        $this->_getAgreementMethod()->updateBillingAgreementStatus($this);
        return $this->save();
    }

    /**
     * Return the payment method of the agreement. Throw a LogicException when the method does not manage billing agreements.
     */
    protected function _getAgreementMethod(): Mage_Payment_Model_Billing_Agreement_MethodInterface
    {
        $method = $this->getPaymentMethodInstance();
        if (!$method instanceof Mage_Payment_Model_Billing_Agreement_MethodInterface) {
            throw new LogicException(sprintf('The payment method "%s" does not manage billing agreements.', $this->getMethodCode()));
        }
        return $method;
    }

    /**
     * Check whether can cancel billing agreement
     *
     * @return bool
     */
    public function canCancel()
    {
        return ($this->getStatus() != self::STATUS_CANCELED);
    }

    /**
     * Retrieve billing agreement statuses array
     *
     * @return array<string, string>
     */
    public function getStatusesArray(): array
    {
        return [
            self::STATUS_ACTIVE     => Mage::helper('sales')->__('Active'),
            self::STATUS_CANCELED   => Mage::helper('sales')->__('Canceled'),
        ];
    }

    /**
     * Validate data
     *
     * @return bool
     */
    #[\Override]
    public function isValid()
    {
        $result = parent::isValid();
        if (!$this->getCustomerId()) {
            $this->_errors[] = Mage::helper('payment')->__('Customer ID is not set.');
        }
        if (!$this->getStatus()) {
            $this->_errors[] = Mage::helper('payment')->__('Billing Agreement status is not set.');
        }
        return $result && empty($this->_errors);
    }

    /**
     * Import payment data to billing agreement
     *
     * $payment->getBillingAgreementData() contains array with following structure :
     *  [billing_agreement_id]  => string
     *  [method_code]           => string
     *
     * @return $this
     */
    public function importOrderPayment(Mage_Sales_Model_Order_Payment $payment)
    {
        $baData = $payment->getBillingAgreementData();

        $this->_paymentMethodInstance = (isset($baData['method_code']))
            ? Mage::helper('payment')->getMethodInstance($baData['method_code'])
            : $payment->getMethodInstance();
        if ($this->_paymentMethodInstance) {
            $this->_paymentMethodInstance->setStore($payment->getMethodInstance()->getStore());
            $this->setCustomerId($payment->getOrder()->getCustomerId())
                ->setMethodCode($this->_paymentMethodInstance->getCode())
                ->setReferenceId($baData['billing_agreement_id'])
                ->setStatus(self::STATUS_ACTIVE);
        }
        return $this;
    }

    /**
     * Retrieve available customer Billing Agreements
     *
     * @param int $customerId
     * @return Mage_Sales_Model_Resource_Billing_Agreement_Collection
     */
    public function getAvailableCustomerBillingAgreements($customerId)
    {
        $collection = Mage::getResourceModel('sales/billing_agreement_collection');
        $collection->addFieldToFilter('customer_id', $customerId)
            ->addFieldToFilter('status', self::STATUS_ACTIVE)
            ->setOrder('agreement_id');
        return $collection;
    }

    /**
     * Check whether need to create billing agreement for customer
     *
     * @param int $customerId
     * @return bool
     */
    public function needToCreateForCustomer($customerId)
    {
        return $customerId ? count($this->getAvailableCustomerBillingAgreements($customerId)) == 0 : false;
    }

    /**
     * Add order relation to current billing agreement
     *
     * @param int|Mage_Sales_Model_Order $orderId
     * @return $this
     */
    public function addOrderRelation($orderId)
    {
        $this->_relatedOrders[] = $orderId;
        return $this;
    }

    /**
     * Save related orders
     */
    protected function _saveOrderRelations(): void
    {
        foreach ($this->_relatedOrders as $order) {
            $orderId = $order instanceof Mage_Sales_Model_Order ? $order->getId() : (int) $order;
            $this->getResource()->addOrderRelation($this->getId(), $orderId);
        }
    }

    public function getAgreementId(): ?int
    {
        $value = $this->getData('agreement_id');
        return $value === null ? null : (int) $value;
    }

    public function getAgreementLabel(): ?string
    {
        $value = $this->getData('agreement_label');
        return $value === null ? null : (string) $value;
    }

    public function setAgreementLabel(?string $value): static
    {
        return $this->setData('agreement_label', $value);
    }

    public function getBillingAgreementId(): ?int
    {
        $value = $this->getData('billing_agreement_id');
        return $value === null ? null : (int) $value;
    }

    public function setCancelUrl(?string $value): static
    {
        return $this->setData('cancel_url', $value);
    }

    public function getCustomer(): ?Mage_Customer_Model_Customer
    {
        return $this->getData('customer');
    }

    public function setCustomer(?Mage_Customer_Model_Customer $value): static
    {
        return $this->setData('customer', $value);
    }

    public function getCustomerId(): ?int
    {
        $value = $this->getData('customer_id');
        return $value === null ? null : (int) $value;
    }

    public function setCustomerId(?int $value): static
    {
        return $this->setData('customer_id', $value);
    }

    public function getRedirectUrl(): ?string
    {
        $value = $this->getData('redirect_url');
        return $value === null ? null : (string) $value;
    }

    public function setReturnUrl(?string $value): static
    {
        return $this->setData('return_url', $value);
    }

    public function getStatus(): ?string
    {
        $value = $this->getData('status');
        return $value === null ? null : (string) $value;
    }

    public function setStatus(?string $value): static
    {
        return $this->setData('status', $value);
    }

    public function setToken(?string $value): static
    {
        return $this->setData('token', $value);
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData('updated_at');
        return $value === null ? null : (string) $value;
    }

}
