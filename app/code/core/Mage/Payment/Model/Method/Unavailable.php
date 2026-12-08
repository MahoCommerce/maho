<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Payment
 */

declare(strict_types=1);

/**
 * Null-object payment method returned when the original payment method
 * is no longer installed or available. Ensures admin pages (order view,
 * invoice, credit memo) degrade gracefully instead of crashing.
 */
class Mage_Payment_Model_Method_Unavailable extends Mage_Payment_Model_Method_Abstract
{
    #[\Override]
    protected ?string $_code = 'unavailable';
    #[\Override]
    protected string $_infoBlockType = 'payment/info';
    #[\Override]
    protected bool $_isGateway = false;
    #[\Override]
    protected bool $_canOrder = false;
    #[\Override]
    protected bool $_canAuthorize = false;
    #[\Override]
    protected bool $_canCapture = false;
    #[\Override]
    protected bool $_canCapturePartial = false;
    #[\Override]
    protected bool $_canCaptureOnce = false;
    #[\Override]
    protected bool $_canRefund = false;
    #[\Override]
    protected bool $_canRefundInvoicePartial = false;
    #[\Override]
    protected bool $_canVoid = false;
    #[\Override]
    protected bool $_canUseInternal = false;
    #[\Override]
    protected bool $_canUseCheckout = false;
    #[\Override]
    protected bool $_canFetchTransactionInfo = false;
    #[\Override]
    protected bool $_canReviewPayment = false;
    #[\Override]
    protected bool $_canCreateBillingAgreement = false;

    protected string $_originalCode = '';

    public function setOriginalCode(string $code): self
    {
        $this->_originalCode = $code;
        return $this;
    }

    #[\Override]
    public function getCode(): ?string
    {
        return $this->_originalCode ?: $this->_code;
    }

    #[\Override]
    public function getTitle(): string
    {
        $code = $this->_originalCode ?: $this->_code;
        return Mage::helper('payment')->__('%s (unavailable)', $code);
    }

    #[\Override]
    public function canEdit(): bool
    {
        return false;
    }

    #[\Override]
    public function isAvailable(?\Mage_Sales_Model_Quote $quote = null): bool
    {
        return false;
    }
}
