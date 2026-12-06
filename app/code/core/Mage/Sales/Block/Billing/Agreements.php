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
 * Customer account billing agreements block
 */
class Mage_Sales_Block_Billing_Agreements extends Mage_Core_Block_Template
{
    /**
     * Payment methods array
     *
     * @var array<string, string> The title of each payment method code
     */
    protected array $_paymentMethods = [];

    /**
     * Billing agreements collection
     *
     * @var Mage_Sales_Model_Resource_Billing_Agreement_Collection|null
     */
    protected $_billingAgreements = null;

    /**
     * Set Billing Agreement instance
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        parent::_prepareLayout();
        $pager = $this->getLayout()->createBlock('page/html_pager')
            ->setCollection($this->getBillingAgreements())->setIsOutputRequired(false);
        $this->setChild('pager', $pager)
            ->setBackUrl($this->getUrl('customer/account/'));
        $this->getBillingAgreements()->load();
        return $this;
    }

    /**
     * Retrieve billing agreements collection
     *
     * @return Mage_Sales_Model_Resource_Billing_Agreement_Collection
     */
    public function getBillingAgreements()
    {
        $this->_billingAgreements ??= Mage::getResourceModel('sales/billing_agreement_collection')
            ->addFieldToFilter('customer_id', Mage::getSingleton('customer/session')->getCustomerId())
            ->setOrder('agreement_id', 'desc');
        return $this->_billingAgreements;
    }

    /**
     * Retrieve item value by key
     *
     * @param string $key
     * @return string
     */
    public function getItemValue(Mage_Sales_Model_Billing_Agreement $item, $key)
    {
        switch ($key) {
            case 'created_at':
            case 'updated_at':
                $value = ($item->getData($key))
                    ? $this->formatDate($item->getData($key), 'short', true) : $this->__('N/A');
                break;
            case 'edit_url':
                $value = $this->getUrl('*/billing_agreement/view', ['agreement' => $item->getAgreementId()]);
                break;
            case 'payment_method_label':
                $label = $item->getAgreementLabel();
                $value = ($label) ?: $this->__('N/A');
                break;
            case 'status':
                $value = $item->getStatusLabel();
                break;
            default:
                $value = $item->getData($key) ?: $this->__('N/A');
        }
        return $this->escapeHtml($value);
    }

    /**
     * Load available billing agreement methods
     *
     * @return array<string, string> The title of each payment method code
     */
    protected function _loadPaymentMethods(): array
    {
        if (!$this->_paymentMethods) {
            $helper = $this->helper('payment');
            foreach ($helper->getBillingAgreementMethods() as $paymentMethod) {
                $this->_paymentMethods[$paymentMethod->getCode()] = $paymentMethod->getTitle();
            }
        }
        return $this->_paymentMethods;
    }

    /**
     * Retrieve wizard payment options array
     *
     * @return array<string, string> The title of each payment method code
     */
    public function getWizardPaymentMethodOptions(): array
    {
        $helper = $this->helper('payment');
        $paymentMethodOptions = [];
        foreach ($helper->getBillingAgreementMethods() as $paymentMethod) {
            if ($paymentMethod->getConfigData('allow_billing_agreement_wizard') == 1) {
                $paymentMethodOptions[$paymentMethod->getCode()] = $paymentMethod->getTitle();
            }
        }
        return $paymentMethodOptions;
    }

    /**
     * Set data to block
     *
     * @return string
     */
    #[\Override]
    protected function _toHtml()
    {
        $this->setCreateUrl($this->getUrl('*/billing_agreement/startWizard', ['_secure' => $this->_isSecure()]));
        return parent::_toHtml();
    }

    public function setBackUrl(?string $value): static
    {
        return $this->setData('back_url', $value);
    }

    public function setCreateUrl(?string $value): static
    {
        return $this->setData('create_url', $value);
    }
}
