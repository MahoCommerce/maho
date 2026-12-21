<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * The "Lowest price in the last 30 days" notice under a crossed-out price.
 */
class Maho_PriceHistory_Block_Notice extends Mage_Core_Block_Template
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('pricehistory/notice.phtml');
    }

    public function setReference(Maho_PriceHistory_Model_Reference $reference): static
    {
        return $this->setData('reference', $reference);
    }

    public function getPeriodDays(): int
    {
        return Mage::helper('pricehistory')->getPeriodDays((int) Mage::app()->getStore()->getWebsiteId());
    }

    /**
     * The crossed-out price in the currency and with the tax of the page, or null when the store hides the amount.
     */
    public function getAmountHtml(): ?string
    {
        $product = $this->getProduct();
        $crossedOutPrice = $product?->getCrossedOutPrice();
        if ($product === null || $crossedOutPrice === null || !Mage::helper('pricehistory')->noticeShowsAmount()) {
            return null;
        }
        $store = Mage::app()->getStore();
        $taxHelper = Mage::helper('tax');
        $includeTax = $taxHelper->displayPriceIncludingTax() || $taxHelper->displayBothPrices();
        $amount = $taxHelper->getPrice($product, $store->roundPrice($store->convertPrice($crossedOutPrice)), $includeTax);
        return Mage::helper('core')->formatPrice($amount, false);
    }

    #[\Override]
    protected function _toHtml(): string
    {
        return $this->getProduct() ? parent::_toHtml() : '';
    }
}
