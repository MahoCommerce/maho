<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

abstract class Mage_Sales_Model_Payment_Method_Billing_AgreementAbstract extends Mage_Payment_Model_Method_Abstract
{
    public const string TRANSPORT_BILLING_AGREEMENT_ID = 'ba_agreement_id';
    public const string PAYMENT_INFO_REFERENCE_ID      = 'ba_reference_id';

    #[\Override]
    protected string $_infoBlockType = 'sales/payment_info_billing_agreement';
    #[\Override]
    protected string $_formBlockType = 'sales/payment_form_billing_agreement';

    /**
     * Is method instance available
     */
    protected ?bool $_isAvailable = null;

    /**
     * Check whether method is available
     */
    #[\Override]
    public function isAvailable(?Mage_Sales_Model_Quote $quote = null): bool
    {
        if (is_null($this->_isAvailable)) {
            if ($quote !== null) {
                $availableBA = Mage::getModel('sales/billing_agreement')->getAvailableCustomerBillingAgreements(
                    $quote->getCustomer()->getId() === null ? null : (int) $quote->getCustomer()->getId(),
                );
                $isAvailableBA = count($availableBA) > 0;
                $this->_canUseCheckout = $this->_canUseInternal = $isAvailableBA;
            }
            $this->_isAvailable = parent::isAvailable($quote) && $this->_isAvailable($quote);
            $this->_canUseCheckout = ($this->_isAvailable && $this->_canUseCheckout);
            $this->_canUseInternal = ($this->_isAvailable && $this->_canUseInternal);
        }
        return $this->_isAvailable;
    }

    /**
     * Assign data to info model instance
     *
     * @param \Maho\DataObject|array<string, mixed> $data
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function assignData(Maho\DataObject|array $data): static
    {
        $result = parent::assignData($data);

        $key = self::TRANSPORT_BILLING_AGREEMENT_ID;
        $id = false;
        if (is_array($data) && isset($data[$key])) {
            $id = $data[$key];
        } elseif ($data instanceof \Maho\DataObject && $data->getData($key)) {
            $id = $data->getData($key);
        }
        if ($id) {
            $info = $this->getInfoInstance();
            $ba = Mage::getModel('sales/billing_agreement')->load($id);
            if ($ba->getId() && $ba->getCustomerId() == $info->getQuote()->getCustomer()->getId()) {
                $info->setAdditionalInformation($key, $id)
                    ->setAdditionalInformation(self::PAYMENT_INFO_REFERENCE_ID, $ba->getReferenceId());
            }
        }
        return $result;
    }

    abstract protected function _isAvailable(?Mage_Sales_Model_Quote $quote): bool;
}
