<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Catalog super product configurable part block
 *
 * @package    Mage_Catalog
 *
 * @method bool hasAllowProducts()
 */
class Mage_Catalog_Block_Product_View_Type_Configurable extends Mage_Catalog_Block_Product_View_Abstract
{
    /**
     * Get helper for calculation purposes
     */
    protected function _getHelper(): Mage_Catalog_Helper_Product_Type_Composite
    {
        return $this->helper('catalog/product_type_composite');
    }

    /**
     * Get allowed attributes
     *
     * @return Mage_Catalog_Model_Product_Type_Configurable_Attribute[]
     */
    public function getAllowAttributes(): \Mage_Catalog_Model_Resource_Product_Type_Configurable_Attribute_Collection|array
    {
        /** @var Mage_Catalog_Model_Product_Type_Configurable $productType */
        $productType = $this->getProduct()->getTypeInstance(true);
        return $productType->getConfigurableAttributes($this->getProduct());
    }

    /**
     * Check if allowed attributes have options
     */
    public function hasOptions(): bool
    {
        $attributes = $this->getAllowAttributes();
        if (count($attributes)) {
            foreach ($attributes as $attribute) {
                /** @var Mage_Catalog_Model_Product_Type_Configurable_Attribute $attribute */
                if ($attribute->getData('prices')) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Get Allowed Products
     *
     * @return list<Mage_Catalog_Model_Product>
     */
    public function getAllowProducts(): array
    {
        if (!$this->hasAllowProducts()) {
            $products = [];
            $skipSaleableCheck = Mage::helper('catalog/product')->getSkipSaleableCheck();
            /** @var Mage_Catalog_Model_Product_Type_Configurable $productType */
            $productType = $this->getProduct()->getTypeInstance(true);
            $allProducts = $productType->getUsedProducts(null, $this->getProduct());
            foreach ($allProducts as $product) {
                if ($product->isSaleable()
                    || $skipSaleableCheck
                    || (!$product->getStockItem()->getIsInStock()
                        && Mage::helper('cataloginventory')->isShowOutOfStock())
                ) {
                    $products[] = $product;
                }
            }
            $this->setAllowProducts($products);
        }
        return $this->getData('allow_products');
    }

    /**
     * Returns additional values for js config, con be overridden by descendants
     *
     * @return array<string, bool>
     */
    protected function _getAdditionalConfig(): array
    {
        return [];
    }

    /**
     * Composes configuration for js
     */
    public function getJsonConfig(): string
    {
        $attributes = [];
        $options    = [];
        $helper     = $this->_getHelper();
        $store      = $helper->getCurrentStore();
        $taxHelper  = Mage::helper('tax');
        $currentProduct = $this->getProduct();

        $preconfiguredFlag = $currentProduct->hasPreconfiguredValues();
        if ($preconfiguredFlag) {
            $preconfiguredValues = $currentProduct->getPreconfiguredValues();
            $defaultValues       = [];
        }
        $productStock = [];
        foreach ($this->getAllowProducts() as $product) {
            $productId  = $product->getId();
            $productStock[$productId] = $product->getStockItem()->getIsInStock();
            foreach ($this->getAllowAttributes() as $attribute) {
                $productAttribute   = $attribute->getProductAttribute();
                $productAttributeId = $productAttribute->getId();
                $attributeValue     = $product->getData($productAttribute->getAttributeCode());
                $options[$productAttributeId] ??= [];

                $options[$productAttributeId][$attributeValue] ??= [];
                $options[$productAttributeId][$attributeValue][] = $productId;
            }
        }

        foreach ($this->getAllowAttributes() as $attribute) {
            $productAttribute = $attribute->getProductAttribute();
            $attributeId = $productAttribute->getId();
            $info = [
                'id'        => $productAttribute->getId(),
                'code'      => $productAttribute->getAttributeCode(),
                'label'     => $attribute->getLabel(),
                'options'   => [],
            ];

            $prices = $attribute->getPrices();
            if (is_array($prices)) {
                foreach ($prices as $value) {
                    if (!$this->_validateAttributeValue($attributeId, $value, $options)) {
                        continue;
                    }
                    $currentProduct->setConfigurablePrice(
                        (float) $helper->preparePrice($currentProduct, $value['pricing_value'] === null ? null : (float) $value['pricing_value'], $value['is_percent'] === null ? null : (bool) $value['is_percent']),
                    );
                    Mage::dispatchEvent(
                        'catalog_product_type_configurable_price',
                        ['product' => $currentProduct],
                    );
                    $configurablePrice = $currentProduct->getConfigurablePrice();

                    if (isset($options[$attributeId][$value['value_index']])) {
                        $productsIndexOptions = $options[$attributeId][$value['value_index']];
                        $productsIndex = [];
                        foreach ($productsIndexOptions as $productIndex) {
                            if ($productStock[$productIndex]) {
                                $productsIndex[] = $productIndex;
                            }
                        }
                    } else {
                        $productsIndex = [];
                    }

                    $info['options'][] = [
                        'id'        => $value['value_index'],
                        'label'     => $value['label'],
                        'price'     => $configurablePrice,
                        'oldPrice'  => $helper->prepareOldPrice($currentProduct, $value['pricing_value'] === null ? null : (float) $value['pricing_value'], $value['is_percent'] === null ? null : (bool) $value['is_percent']),
                        'products'  => $productsIndex,
                    ];
                }
            }

            if ($this->_validateAttributeInfo($info)) {
                $attributes[$attributeId] = $info;
            }

            // Add attribute default value (if set)
            if ($preconfiguredFlag) {
                $configValue = $preconfiguredValues->getData('super_attribute/' . $attributeId);
                if ($configValue) {
                    $defaultValues[$attributeId] = $configValue;
                }
            }
        }

        $taxCalculation = Mage::getSingleton('tax/calculation');
        if (!$taxCalculation->getCustomer() && Mage::registry('current_customer')) {
            $taxCalculation->setCustomer(Mage::registry('current_customer'));
        }

        $_request = $taxCalculation->getDefaultRateRequest();
        $_request->setProductClassId($currentProduct->getTaxClassId());
        $defaultTax = $taxCalculation->getRate($_request);

        $_request = $taxCalculation->getRateRequest();
        $_request->setProductClassId($currentProduct->getTaxClassId());
        $currentTax = $taxCalculation->getRate($_request);

        $taxConfig = [
            'includeTax'        => $taxHelper->priceIncludesTax(),
            'showIncludeTax'    => $taxHelper->displayPriceIncludingTax(),
            'showBothPrices'    => $taxHelper->displayBothPrices(),
            'defaultTax'        => $defaultTax,
            'currentTax'        => $currentTax,
            'inclTaxTitle'      => Mage::helper('catalog')->__('Incl. Tax'),
        ];

        $config = [
            'attributes'        => $attributes,
            'template'          => str_replace('%s', '#{price}', $store->getCurrentCurrency()->getOutputFormat()),
            'basePrice'         => $helper->registerJsPrice($helper->convertPrice($currentProduct->getFinalPrice())),
            'oldPrice'          => $helper->registerJsPrice($helper->convertPrice($currentProduct->getCrossedOutPrice() ?? $currentProduct->getFinalPrice())),
            'productId'         => $currentProduct->getId(),
            'chooseText'        => Mage::helper('catalog')->__('Choose an Option...'),
            'taxConfig'         => $taxConfig,
        ];

        /** @var Mage_Catalog_Model_Product_Type_Configurable_Price $priceModel */
        $priceModel = $currentProduct->getPriceModel();
        foreach ($priceModel->getVariantCrossedOutPrices($currentProduct, $this->getAllowProducts()) as $productId => $price) {
            $config['variantOldPrices'][$productId] = $price === null ? null : $helper->registerJsPrice($helper->convertPrice($price));
        }

        if ($preconfiguredFlag && !empty($defaultValues)) {
            $config['defaultValues'] = $defaultValues;
        }

        $config = array_merge($config, $this->_getAdditionalConfig());

        return Mage::helper('core')->jsonEncode($config);
    }

    /**
     * Validating of super product option value
     *
     * @param array{value_index: int, ...} $value
     * @param array<int, array<int, list<int>>> $options Product IDs by attribute ID and attribute value
     */
    protected function _validateAttributeValue(int|string $attributeId, array &$value, array &$options): bool
    {
        if (isset($options[$attributeId][$value['value_index']])) {
            return true;
        }

        return false;
    }

    /**
     * Validation of super product option
     *
     * @param array{id: int|string|null, code: string, label: string|null, options: list<array{id: int|string, label: string, price: float|null, oldPrice: string, products: list<int|string>}>} $info
     *     the config of one attribute for the storefront script. id is the attribute ID, an option id is the option
     *     ID, and products holds the IDs of the products that have the option. The JSON keeps the IDs in the form
     *     that the database gives, so the script sees no change.
     */
    protected function _validateAttributeInfo(array &$info): bool
    {
        if (count($info['options']) > 0) {
            return true;
        }
        return false;
    }

    /**
     * Render attribute using item renderer block
     */
    protected function renderAttributeBlock(Mage_Catalog_Model_Product_Type_Configurable_Attribute $attribute): ?string
    {
        $product = $this->getProduct();
        $jsonConfig = $this->getJsonConfig();
        foreach ($this->getChild('attr_renderers')->getSortedChildren() as $rendererName) {
            $renderer = $this->getChild('attr_renderers')->getChild($rendererName);
            if ($renderer instanceof Mage_Core_Block_Abstract
                && method_exists($renderer, 'shouldRender')
                && $renderer->shouldRender($attribute, $jsonConfig)
            ) {
                $renderer->setProduct($product);
                $renderer->setAttributeObj($attribute);
                return $renderer->toHtml();
            }
        }
        return null;
    }
}
