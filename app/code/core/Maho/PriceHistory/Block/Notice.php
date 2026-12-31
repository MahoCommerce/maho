<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * The "Lowest price in the 30 days before the reduction" notice under a crossed-out price.
 */
class Maho_PriceHistory_Block_Notice extends Mage_Core_Block_Template
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('pricehistory/notice.phtml');
    }

    /**
     * The number of days that the notice names, or 0 when the history is shorter than the period. In report mode, the
     * notice always names the full period, because the merchant is responsible for the text.
     */
    public function getPeriodDays(): int
    {
        $helper = Mage::helper('pricehistory');
        if ($helper->isNoticeEnabledInReportMode()) {
            return $helper->getPeriodDays(Mage::app()->getStore()->getWebsiteId());
        }
        return (int) $this->getProduct()?->getCrossedOutPricePeriodDays();
    }

    /**
     * The crossed-out price in the currency and with the tax and the FPT of the page, or null when the notice shows
     * no amount. The notice shows no amount in two cases:
     * - The product has options, because an option changes the crossed-out price on the page.
     * - The store uses report mode, because the crossed-out price does not come from the history.
     */
    public function getAmountHtml(): ?string
    {
        $product = $this->getProduct();
        $crossedOutPrice = $product?->getCrossedOutPrice();
        if ($product === null || $crossedOutPrice === null || $product->getHasOptions()
            || !Mage::helper('pricehistory')->noticeShowsAmount()
            || Mage::helper('pricehistory')->isNoticeEnabledInReportMode()) {
            return null;
        }
        $store = Mage::app()->getStore();
        $taxHelper = Mage::helper('tax');
        $weeeHelper = Mage::helper('weee');
        $includeTax = $taxHelper->displayPriceIncludingTax() || $taxHelper->displayBothPrices();
        $amount = $taxHelper->getPrice($product, $store->roundPrice($store->convertPrice($crossedOutPrice)), $includeTax);
        if ($weeeHelper->getAmountForDisplay($product) && $weeeHelper->typeOfDisplay($product, [0, 1, 4])) {
            $fpt = $includeTax ? $weeeHelper->getOriginalAmountInclTaxes($product) : $weeeHelper->getOriginalAmountForDisplay($product);
            $amount += $store->roundPrice($store->convertPrice($fpt));
        }
        return Mage::helper('core')->formatPrice($amount, false);
    }

    #[\Override]
    protected function _toHtml(): string
    {
        return $this->getProduct() ? parent::_toHtml() : '';
    }
}
