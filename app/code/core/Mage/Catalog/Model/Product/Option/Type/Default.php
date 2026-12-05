<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * One custom option of a cart or order item, as the option list of the item shows it (label, value, option_id).
 * - value: the value to show
 * - option_value: the value that the item stores, which the option type formats again
 * @phpstan-type OptionInfo array{value: string|list<string>, option_value?: string, ...<array-key, string|int|bool|list<string>>}
 * The custom options of a product, by option title. A title is an int key when it is numeric.
 * - option_id: the ID of the option
 * - values: the IDs of the values of a select option, by value title
 * @phpstan-type ProductOptionMap array<int|string, array{option_id: int|string, values: array<int|string, int>}>
 *
 * @method array<int|string, mixed>|int|string|null getUserValue()
 * @method $this setUserValue(array<int|string, mixed>|int|string|null $value)
 */
class Mage_Catalog_Model_Product_Option_Type_Default extends \Maho\DataObject
{
    /**
     * Option Instance
     *
     * @var Mage_Catalog_Model_Product_Option
     */
    protected $_option;

    /**
     * Product Instance
     *
     * @var Mage_Catalog_Model_Product
     */
    protected $_product;

    /**
     * The map of getProductOptions(), by product ID
     *
     * @var array<int, ProductOptionMap>
     */
    protected array $_productOptions = [];

    /**
     * @var string|null
     */
    protected $_formattedOptionValue = null;

    /**
     * Option Instance setter
     *
     * @param Mage_Catalog_Model_Product_Option $option
     * @return $this
     */
    public function setOption($option)
    {
        $this->_option = $option;
        return $this;
    }

    /**
     * Option Instance getter
     *
     * @return Mage_Catalog_Model_Product_Option
     * @throws Mage_Core_Exception
     */
    public function getOption()
    {
        if ($this->_option instanceof Mage_Catalog_Model_Product_Option) {
            return $this->_option;
        }
        Mage::throwException(Mage::helper('catalog')->__('Wrong option instance type in options group.'));
    }

    /**
     * Product Instance setter
     *
     * @param Mage_Catalog_Model_Product $product
     * @return $this
     */
    public function setProduct($product)
    {
        $this->_product = $product;
        return $this;
    }

    /**
     * Product Instance getter
     *
     * @throws Mage_Core_Exception
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct()
    {
        if ($this->_product instanceof Mage_Catalog_Model_Product) {
            return $this->_product;
        }
        Mage::throwException(Mage::helper('catalog')->__('Wrong product instance type in options group.'));
    }

    /**
     * Getter for Configuration Item Option
     *
     * @return Mage_Catalog_Model_Product_Configuration_Item_Option_Interface
     */
    public function getConfigurationItemOption()
    {
        if ($this->_getData('configuration_item_option') instanceof Mage_Catalog_Model_Product_Configuration_Item_Option_Interface) {
            return $this->_getData('configuration_item_option');
        }

        // Back compatibility with quote specific keys to set configuration item options
        if ($this->_getData('quote_item_option') instanceof Mage_Sales_Model_Quote_Item_Option) {
            return $this->_getData('quote_item_option');
        }

        Mage::throwException(Mage::helper('catalog')->__('Wrong configuration item option instance in options group.'));
    }

    /**
     * Getter for Configuration Item
     *
     * @return Mage_Catalog_Model_Product_Configuration_Item_Interface
     */
    public function getConfigurationItem()
    {
        if ($this->_getData('configuration_item') instanceof Mage_Catalog_Model_Product_Configuration_Item_Interface) {
            return $this->_getData('configuration_item');
        }

        // Back compatibility with quote specific keys to set configuration item
        if ($this->_getData('quote_item') instanceof Mage_Sales_Model_Quote_Item) {
            return $this->_getData('quote_item');
        }

        Mage::throwException(Mage::helper('catalog')->__('Wrong configuration item instance in options group.'));
    }

    /**
     * Getter for Buy Request
     *
     * @return \Maho\DataObject
     */
    public function getRequest()
    {
        if ($this->_getData('request') instanceof \Maho\DataObject) {
            return $this->_getData('request');
        }
        Mage::throwException(Mage::helper('catalog')->__('Wrong BuyRequest instance in options group.'));
    }

    /**
     * Store Config value
     *
     * @param string $key Config value key
     * @return string
     */
    public function getConfigData($key)
    {
        return Mage::getStoreConfig('catalog/custom_options/' . $key);
    }

    /**
     * Validate user input for option. $values holds the options of the buy request, by option ID, as the client
     * sent them.
     *
     * @throws Mage_Core_Exception
     */
    public function validateUserValue(mixed $values): static
    {
        Mage::getSingleton('checkout/session')->setUseNotice(false);

        $this->setIsValid(false);

        $option = $this->getOption();
        if (!isset($values[$option->getId()]) && $option->getIsRequire() && !$this->getSkipCheckRequiredOption()) {
            Mage::throwException(Mage::helper('catalog')->__('Please specify the product required option "%s".', $option->getTitle()));
        } elseif (isset($values[$option->getId()])) {
            $this->setUserValue($values[$option->getId()]);
            $this->setIsValid();
        }
        return $this;
    }

    /**
     * Check skip required option validation
     *
     * @return bool
     */
    public function getSkipCheckRequiredOption()
    {
        return $this->getProduct()->getSkipCheckRequiredOption()
            || $this->getProcessMode() == Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_LITE;
    }

    /**
     * Prepare option value for cart
     *
     * @throws Mage_Core_Exception
     * @return mixed Prepared option value
     */
    public function prepareForCart()
    {
        if ($this->getIsValid()) {
            return $this->getUserValue();
        }
        Mage::throwException(Mage::helper('catalog')->__('Option validation failed to add product to cart.'));
    }

    /**
     * Flag to indicate that custom option has own customized output (blocks, native html etc.)
     *
     * @return bool
     */
    public function isCustomizedView()
    {
        return false;
    }

    /**
     * Return formatted option value for quote option
     *
     * @param string $optionValue Prepared for cart option value
     * @return string
     */
    public function getFormattedOptionValue($optionValue)
    {
        return $optionValue;
    }

    /**
     * Return option html
     *
     * @param OptionInfo $optionInfo
     * @return string|list<string>
     */
    public function getCustomizedView(array $optionInfo): string|array
    {
        return $optionInfo['value'];
    }

    /**
     * Return printable option value
     *
     * @param string $optionValue Prepared for cart option value
     * @return string
     */
    public function getPrintableOptionValue($optionValue)
    {
        return $optionValue;
    }

    /**
     * Return formatted option value ready to edit, ready to parse
     * (ex: Admin re-order, see Mage_Adminhtml_Model_Sales_Order_Create)
     *
     * @param string $optionValue Prepared for cart option value
     * @return string
     */
    public function getEditableOptionValue($optionValue)
    {
        return $optionValue;
    }

    /**
     * Parse user input value and return cart prepared value, i.e. "one, two" => "1,2"
     *
     * @param array<int|string, int> $productOptionValues The value IDs of the product option, by value title
     */
    public function parseOptionValue(string $optionValue, array $productOptionValues): ?string
    {
        return $optionValue;
    }

    /**
     * Prepare option value for info buy request
     *
     * @param string $optionValue
     * @return mixed
     */
    public function prepareOptionValueForRequest($optionValue)
    {
        return $optionValue;
    }

    /**
     * Return Price for selected option
     *
     * @param string $optionValue Prepared for cart option value
     * @param float $basePrice For percent price type
     * @return float
     */
    public function getOptionPrice($optionValue, $basePrice)
    {
        $option = $this->getOption();

        return $this->_getChargableOptionPrice(
            $option->getPrice(),
            $option->getPriceType() == 'percent',
            $basePrice,
        );
    }

    /**
     * Return SKU for selected option
     *
     * @param string $optionValue Prepared for cart option value
     * @param string $skuDelimiter Delimiter for Sku parts
     * @return string
     */
    public function getOptionSku($optionValue, $skuDelimiter)
    {
        return $this->getOption()->getSku();
    }

    /**
     * Return the option ID and the value IDs of each custom option of the product, by option title. The value IDs
     * are by value title.
     *
     * @return ProductOptionMap
     */
    public function getProductOptions(): array
    {
        $productId = (int) $this->getProduct()->getId();
        if (!isset($this->_productOptions[$productId])) {
            foreach ($this->getProduct()->getOptions() as $option) {
                $optionValues = [];
                if ($option->getGroupByType() == Mage_Catalog_Model_Product_Option::OPTION_GROUP_SELECT) {
                    foreach ($option->getValues() as $value) {
                        $optionValues[$value->getTitle()] = (int) $value->getId();
                    }
                }
                $this->_productOptions[$productId][$option->getTitle()] = [
                    'option_id' => $option->getId(),
                    'values' => $optionValues,
                ];
            }
        }
        return $this->_productOptions[$productId] ?? [];
    }

    /**
     * Return final chargable price for option
     *
     * @param float $price Price of option
     * @param bool $isPercent Price type - percent or fixed
     * @param float $basePrice For percent price type
     * @return float
     */
    protected function _getChargableOptionPrice($price, $isPercent, $basePrice)
    {
        if ($isPercent) {
            return ($basePrice * $price / 100);
        }
        return $price;
    }

    public function setConfigurationItemOption(?Mage_Catalog_Model_Product_Configuration_Item_Option_Interface $value): static
    {
        return $this->setData('configuration_item_option', $value);
    }

    public function getIsValid(): ?bool
    {
        $value = $this->getData('is_valid');
        return $value === null ? null : (bool) $value;
    }

    public function setIsValid(?bool $value = true): static
    {
        return $this->setData('is_valid', $value);
    }

    public function getProcessMode(): ?string
    {
        $value = $this->getData('process_mode');
        return $value === null ? null : (string) $value;
    }

    public function setProcessMode(?string $value): static
    {
        return $this->setData('process_mode', $value);
    }

    public function setQuoteItem(?Mage_Sales_Model_Quote_Item $value): static
    {
        return $this->setData('quote_item', $value);
    }

    public function setRequest(?\Maho\DataObject $value): static
    {
        return $this->setData('request', $value);
    }

}
