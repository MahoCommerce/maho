<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

declare(strict_types=1);

abstract class Mage_Payment_Model_Billing_AgreementAbstract extends Mage_Core_Model_Abstract
{
    /**
     * Payment method instance
     *
     * @var Mage_Payment_Model_Method_Abstract|null
     */
    protected false|Mage_Payment_Model_Method_Abstract|null $_paymentMethodInstance = null;

    /**
     * Billing Agreement Errors
     *
     * @var list<string>
     */
    protected array $_errors = [];

    /**
     * Init billing agreement
     */
    abstract public function initToken(): ?string;

    /**
     * Verify billing agreement details
     */
    abstract public function verifyToken(): static;

    /**
     * Create billing agreement
     */
    abstract public function place(): static;

    /**
     * Cancel billing agreement
     */
    abstract public function cancel(): static;

    /**
     * Retrieve payment method instance
     *
     * @return Mage_Payment_Model_Method_Abstract|null
     */
    public function getPaymentMethodInstance(): false|Mage_Payment_Model_Method_Abstract|null
    {
        $this->_paymentMethodInstance ??= Mage::helper('payment')->getMethodInstance($this->getMethodCode());
        if ($this->_paymentMethodInstance) {
            $this->_paymentMethodInstance->setStore($this->getStoreId());
        }
        return $this->_paymentMethodInstance;
    }

    /**
     * Validate data before save
     */
    public function isValid(): bool
    {
        $this->_errors = [];
        if (is_null($this->getPaymentMethodInstance()) || !$this->getPaymentMethodInstance()->getCode()) {
            $this->_errors[] = Mage::helper('payment')->__('Payment method code is not set.');
        }
        if (!$this->getReferenceId()) {
            $this->_errors[] = Mage::helper('payment')->__('Reference ID is not set.');
        }
        return empty($this->_errors);
    }

    /**
     * Before save, it's overridden just to make data validation on before save event
     *
     * @throws Mage_Core_Exception
     * @return $this
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        if ($this->isValid()) {
            return parent::_beforeSave();
        }
        array_unshift($this->_errors, Mage::helper('payment')->__('Unable to save Billing Agreement:'));
        throw new Mage_Core_Exception(implode(' ', $this->_errors));
    }

    public function getMethodCode(): ?string
    {
        $value = $this->getData('method_code');
        return $value === null ? null : (string) $value;
    }

    public function getReferenceId(): ?string
    {
        $value = $this->getData('reference_id');
        return $value === null ? null : (string) $value;
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

}
