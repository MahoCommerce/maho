<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

class Maho_Paypal_Block_Paylater_Message extends Mage_Core_Block_Template
{
    protected bool $_shouldRender = true;
    protected ?Maho_Paypal_Model_Config $_paypalConfig = null;

    #[\Override]
    protected function _beforeToHtml(): static
    {
        $result = parent::_beforeToHtml();

        $isInCatalog = (bool) $this->getIsInCatalogProduct();
        $placement = $isInCatalog ? 'product' : 'cart';

        if (!$this->_getConfig()->isPayLaterEnabled($placement)) {
            $this->_shouldRender = false;
            return $result;
        }

        if ($isInCatalog) {
            $currentProduct = Mage::registry('current_product');
            // PayPal shows the amount in the message, so a price that MAP hides gets no message.
            if ($currentProduct === null
                || !$currentProduct->isSaleable()
                || Mage::helper('catalog')->canApplyMsrp($currentProduct)
            ) {
                $this->_shouldRender = false;
                return $result;
            }
            $this->setAmount(number_format((float) $currentProduct->getFinalPrice(), 2, '.', ''));
        } else {
            $quote = Mage::getSingleton('checkout/session')->getQuote();
            $this->setAmount(number_format((float) $quote->getGrandTotal(), 2, '.', ''));
        }
        $this->setPlacement($placement);
        $this->setCurrencyCode($this->_getConfig()->getCurrencyCode());

        $this->setMessageHtmlId(Mage::helper('core')->uniqHash('paypal_paylater_'));

        return $result;
    }

    #[\Override]
    protected function _toHtml(): string
    {
        if (!$this->_shouldRender) {
            return '';
        }
        return parent::_toHtml();
    }

    public function getJsSdkUrl(): string
    {
        return $this->_getConfig()->getJsSdkUrl();
    }

    public function getClientTokenUrl(): string
    {
        return $this->_getConfig()->getClientTokenUrl();
    }

    protected function _getConfig(): Maho_Paypal_Model_Config
    {
        $this->_paypalConfig ??= Mage::getModel('paypal/config');
        return $this->_paypalConfig;
    }
}
