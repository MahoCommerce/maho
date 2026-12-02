<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Model_Product_Type_Configurable_Price extends Mage_Catalog_Model_Product_Type_Price
{
    /**
     * Get product final price
     *
     * @param float|null $qty
     * @param Mage_Catalog_Model_Product $product
     * @return  double
     */
    #[\Override]
    public function getFinalPrice($qty, $product)
    {
        if (is_null($qty) && !is_null($product->getCalculatedFinalPrice())) {
            return $product->getCalculatedFinalPrice();
        }

        $basePrice = $this->getBasePrice($product, $qty);
        $finalPrice = $basePrice;
        $product->setFinalPrice($finalPrice);
        Mage::dispatchEvent('catalog_product_get_final_price', ['product' => $product, 'qty' => $qty]);
        $finalPrice = $product->getData('final_price');

        $finalPrice += $this->getTotalConfigurableItemsPrice($product, $finalPrice);
        $finalPrice += $this->_applyOptionsPrice($product, $qty, $basePrice) - $basePrice;
        $finalPrice = max(0, $finalPrice);

        $product->setFinalPrice($finalPrice);
        return $finalPrice;
    }

    /**
     * Get Total price for configurable items
     *
     * @param Mage_Catalog_Model_Product $product
     * @param float $finalPrice
     * @return float
     */
    public function getTotalConfigurableItemsPrice($product, $finalPrice)
    {
        $price = 0.0;

        /** @var Mage_Catalog_Model_Product_Type_Configurable $productType */
        $productType = $product->getTypeInstance(true);
        $productType->setStoreFilter($product->getStore(), $product);
        $attributes = $productType->getConfigurableAttributes($product);

        $selectedAttributes = $productType->getSelectedAttributeValues($product);

        /** @var Mage_Catalog_Model_Product_Type_Configurable_Attribute $attribute */
        foreach ($attributes as $attribute) {
            $productAttribute = $attribute->getProductAttribute();
            if (!$productAttribute) {
                continue;
            }
            $attributeId = $productAttribute->getId();
            $value = $this->_getValueByIndex(
                $attribute->getPrices() ?: [],
                $selectedAttributes[$attributeId] ?? null,
            );
            $product->setParentId(true);
            if ($value) {
                if ($value['pricing_value'] != 0) {
                    $product->setConfigurablePrice($this->calcSelectionPrice($value, (float) $finalPrice));
                    Mage::dispatchEvent(
                        'catalog_product_type_configurable_price',
                        ['product' => $product],
                    );
                    $price += $product->getConfigurablePrice();
                }
            }
        }
        return $price;
    }

    /**
     * The price of one option value, as a percent of $productPrice when the value is a percent.
     * It fires no event, so no catalog price rule changes the result.
     *
     * @param array<string, mixed> $priceInfo a row of getPrices() of a configurable attribute
     */
    public function calcSelectionPrice(array $priceInfo, float $productPrice): float
    {
        if ($priceInfo['is_percent']) {
            return $productPrice * ($priceInfo['pricing_value'] / 100);
        }
        return (float) $priceInfo['pricing_value'];
    }

    /**
     * The option price of each configurable value, as [attribute_code][value_index] => price.
     * Checkout charges the parent price plus the option prices of the selected values, never the child price.
     * Give the parent as $product to apply its catalog price rules to each option price, as checkout does.
     *
     * @param array<int, array<string, mixed>> $attributesInfo from getConfigurableAttributesAsArray()
     * @return array<string, array<string, float>>
     */
    public function getVariantPriceDeltas(array $attributesInfo, float $basePrice, ?Mage_Catalog_Model_Product $product = null): array
    {
        $deltas = [];
        foreach ($attributesInfo as $attribute) {
            $code = (string) $attribute['attribute_code'];
            foreach ($attribute['values'] ?? [] as $value) {
                if ((float) ($value['pricing_value'] ?? 0) == 0.0) {
                    continue;
                }
                $price = $this->calcSelectionPrice($value, $basePrice);
                if ($product !== null) {
                    $product->setParentId(true)->setConfigurablePrice($price);
                    Mage::dispatchEvent('catalog_product_type_configurable_price', ['product' => $product]);
                    $price = (float) $product->getConfigurablePrice();
                }
                $deltas[$code][(string) $value['value_index']] = $price;
            }
        }
        return $deltas;
    }

    /**
     * Return the price row of the selected option ID. Only a plain option ID matches.
     *
     * @param array $values
     * @param int|string|null $index
     * @return array|false
     */
    protected function _getValueByIndex($values, $index)
    {
        if (is_string($index) && $index !== '' && ctype_digit($index)) {
            $index = (int) $index;
        }
        if (!is_int($index)) {
            return false;
        }

        foreach ($values as $value) {
            if ((int) $value['value_index'] === $index) {
                return $value;
            }
        }
        return false;
    }

    /**
     * Apply tier price for configurable product based on total quantity in cart
     */
    #[\Override]
    protected function _applyTierPrice($product, $qty, $finalPrice)
    {
        if (is_null($qty)) {
            return $finalPrice;
        }

        // Calculate total quantity of this configurable product across cart
        $totalQty = $this->getConfigurableProductTotalQty($product, $qty);

        // Use the total quantity to determine tier pricing
        $tierPrice = $product->getTierPrice($totalQty);
        if (is_numeric($tierPrice)) {
            $finalPrice = min($finalPrice, $tierPrice);
        }

        return $finalPrice;
    }

    /**
     * Get total quantity of configurable product in cart
     */
    protected function getConfigurableProductTotalQty(Mage_Catalog_Model_Product $product, float $qty): float
    {
        // If we're not in cart context, return the given quantity
        if (!$product->hasCustomOptions()) {
            return $qty;
        }

        $totalQty = 0;
        $configurableProductId = $product->getId();
        $currentItemId = $product->getCustomOption('item_id') ? $product->getCustomOption('item_id')->getValue() : null;

        foreach ($this->getAllVisibleItems() as $item) {
            // getProduct() writes the options of $item into the product object that all lines of this product share
            if ($item->getProductId() == $configurableProductId) {
                // If this is the current item being calculated, use the provided qty
                if ($currentItemId && $item->getId() == $currentItemId) {
                    $totalQty += $qty;
                } else {
                    $totalQty += $item->getQty();
                }
            }
        }

        // If no items found (shouldn't happen), return the provided qty
        return $totalQty ?: $qty;
    }

    /**
     * Get all visible items from cart
     */
    protected function getAllVisibleItems(): array
    {
        // Admin order create
        if (Mage::app()->getStore()->isAdmin()) {
            $adminQuote = Mage::getSingleton('adminhtml/session_quote');
            if ($adminQuote && $adminQuote->getQuote()) {
                return $adminQuote->getQuote()->getAllVisibleItems();
            }
        }

        // Frontend checkout/cart
        if (Mage::getSingleton('checkout/session')->hasQuote()) {
            return Mage::getSingleton('checkout/session')->getQuote()->getAllVisibleItems();
        }

        return [];
    }
}
