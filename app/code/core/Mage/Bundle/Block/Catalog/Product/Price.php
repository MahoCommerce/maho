<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

declare(strict_types=1);

/**
 * Bundle product price block
 *
 * @package    Mage_Bundle
 *
 * @method $this unsWithoutPrice()
 */
class Mage_Bundle_Block_Catalog_Product_Price extends Mage_Catalog_Block_Product_Price
{
    public function isRatesGraterThenZero(): bool
    {
        $_request = Mage::getSingleton('tax/calculation')->getDefaultRateRequest();
        $_request->setProductClassId($this->getProduct()->getTaxClassId());
        $defaultTax = Mage::getSingleton('tax/calculation')->getRate($_request);

        $_request = Mage::getSingleton('tax/calculation')->getRateRequest();
        $_request->setProductClassId($this->getProduct()->getTaxClassId());
        $currentTax = Mage::getSingleton('tax/calculation')->getRate($_request);

        return ((float) $defaultTax > 0 || (float) $currentTax > 0);
    }

    /**
     * The price that the store crosses out next to the lowest configuration price, with the same tax as $minimalPrice.
     * Null means that the store announces no reduction.
     *
     * @param float $minimalPrice the lowest configuration price of the page, without the FPT
     */
    public function getCrossedOutMinimalPrice(float $minimalPrice): ?float
    {
        $product = $this->getProduct();
        $crossedOutPrice = $product->getCrossedOutMinimalPrice();
        $comparedPrice = (float) $product->getData('price_reference')?->getComparedPrice();
        if ($crossedOutPrice === null || $comparedPrice <= 0) {
            return null;
        }
        $catalogMinimalPrice = Mage::helper('bundle')->getPriceModel($product)->getCatalogMinimalPrice($product);
        // The price index follows a dated price some hours later, so the history can belong to the previous price
        if (abs($comparedPrice - $catalogMinimalPrice) >= 0.015) {
            return null;
        }
        // A dynamic bundle has no tax class, so the tax comes from the price that the page shows
        $price = $product->getStore()->roundPrice($crossedOutPrice * $minimalPrice / $catalogMinimalPrice);
        return $price > $minimalPrice ? (float) $price : null;
    }

    /**
     * Check if we have display prices including and excluding tax
     * With corrections for Dynamic prices
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    public function displayBothPrices(): bool
    {
        $product = $this->getProduct();
        if ($product->getPriceType() == Mage_Bundle_Model_Product_Price::PRICE_TYPE_DYNAMIC
            && Mage::helper('bundle')->getPriceModel($product)->getIsPricesCalculatedByIndex() !== false
        ) {
            return false;
        }

        /** @var Mage_Tax_Helper_Data $helper */
        $helper = $this->helper('tax');
        return $helper->displayBothPrices(Mage::app()->getStore()->getId());
    }

    /**
     * Convert block to html string
     */
    #[\Override]
    protected function _toHtml(): string
    {
        $product = $this->getProduct();
        if ($this->getMAPTemplate() && Mage::helper('catalog')->canApplyMsrp($product)
                && $product->getPriceType() != Mage_Bundle_Model_Product_Price::PRICE_TYPE_DYNAMIC
        ) {
            $hiddenPriceHtml = parent::_toHtml();
            if (Mage::helper('catalog')->isShowPriceOnGesture($product)) {
                $this->setWithoutPrice();
            }
            $realPriceHtml = parent::_toHtml();
            $this->unsWithoutPrice();
            $bundleBlock = $this->getLayout()->getBlock('product.info.bundle');
            $product->setAddToCartUrl($bundleBlock instanceof Mage_Catalog_Block_Product_Abstract
                ? $bundleBlock->getAddToCartUrl($product)
                : $this->getAddToCartUrl($product));
            $html = $this->getLayout()
                ->createBlock('catalog/product_price')
                ->setTemplate($this->getMAPTemplate())
                ->setRealPriceHtml($hiddenPriceHtml)
                ->setPriceElementIdPrefix('bundle-price-')
                ->setIdSuffix($this->getIdSuffix())
                ->setProduct($product)
                ->toHtml();

            return $realPriceHtml . $html;
        }

        return parent::_toHtml();
    }

    public function getMAPTemplate(): ?string
    {
        $value = $this->getData('m_a_p_template');
        return $value === null ? null : (string) $value;
    }

    public function setWithoutPrice(?bool $value = true): static
    {
        return $this->setData('without_price', $value);
    }
}
