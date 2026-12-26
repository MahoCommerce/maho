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

    public function setReference(Maho_PriceHistory_Model_Reference $reference): static
    {
        return $this->setData('reference', $reference);
    }

    /**
     * The period of the notice, in days. 0 when the history is shorter than the period, and the period of the store
     * when the product has no value yet.
     */
    public function getPeriodDays(): int
    {
        $product = $this->getProduct();
        if ($product === null) {
            return 0;
        }
        $reference = $this->getData('reference');
        if ($reference instanceof Maho_PriceHistory_Model_Reference && !Mage::helper('pricehistory')->isOverrideEnabled($product->getStore())) {
            return $reference->getCoverageComplete() ? Mage::helper('pricehistory')->getPeriodDaysForStore($product->getStore()) : 0;
        }
        $periodDays = $product->getCrossedOutPricePeriodDays();
        if ($periodDays === null && $product->hasData('crossed_out_price')) {
            $periodDays = 0;
        }
        return $periodDays ?? Mage::helper('pricehistory')->getPeriodDaysForStore($product->getStore());
    }

    /**
     * The lowest price in the currency and with the tax and the FPT of the page, or null when the notice shows
     * no amount. A product with options shows none, because an option changes the crossed-out price on the page.
     * In report mode the store keeps its own crossed-out price, so the amount comes from the reference row.
     */
    public function getAmountHtml(): ?string
    {
        $product = $this->getProduct();
        if ($product === null || $product->getHasOptions() || !Mage::helper('pricehistory')->noticeShowsAmount()) {
            return null;
        }
        $reference = $this->getData('reference');
        if (!Mage::helper('pricehistory')->isOverrideEnabled($product->getStore())) {
            $amount = $reference instanceof Maho_PriceHistory_Model_Reference && $product->isCrossedOutPriceCurrent()
                ? $reference->getLowestPrice()
                : null;
        } else {
            $amount = $product->getCrossedOutPrice();
        }
        if ($amount === null) {
            return null;
        }
        $store = Mage::app()->getStore();
        $taxHelper = Mage::helper('tax');
        $weeeHelper = Mage::helper('weee');
        $includeTax = $taxHelper->displayPriceIncludingTax() || $taxHelper->displayBothPrices();
        $amount = $taxHelper->getPrice($product, $store->roundPrice($store->convertPrice($amount)), $includeTax);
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
