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
 * Bundle option renderer
 *
 * @package    Mage_Bundle
 */
class Mage_Bundle_Block_Catalog_Product_View_Type_Bundle_Option extends Mage_Bundle_Block_Catalog_Product_Price
{
    /**
     * The preconfigured selection of the option, see _getSelectedOptions()
     *
     * @var int|string|array<int|string>|null
     */
    protected int|string|array|null $_selectedOptions = null;

    /**
     * Show if option has a single selection
     *
     * @var bool|null
     */
    protected $_showSingle = null;

    /**
     * Check if option has a single selection
     *
     * @return bool
     */
    protected function _showSingle()
    {
        if (is_null($this->_showSingle)) {
            $option     = $this->getOption();
            $selections = $option->getSelections();

            $this->_showSingle = (count($selections) === 1 && $option->getRequired());
        }

        return $this->_showSingle;
    }

    /**
     * Return the default quantity of the option, and whether the customer can change it.
     *
     * @return array{float|int, bool|null}
     */
    protected function _getDefaultValues(): array
    {
        $option             = $this->getOption();
        $default            = $option->getDefaultSelection();
        $selections         = $option->getSelections();
        $selectedOptions    = $this->_getSelectedOptions();
        $inPreConfigured    = $this->getProduct()->hasPreconfiguredValues()
            && $this->getProduct()->getPreconfiguredValues()
                    ->getData('bundle_option_qty/' . $option->getId());

        if (empty($selectedOptions) && $default) {
            $_defaultQty = $default->getSelectionQty() * 1;
            $_canChangeQty = $default->getSelectionCanChangeQty();
        } elseif (!$inPreConfigured && $selectedOptions && is_numeric($selectedOptions)) {
            $selectedSelection = $option->getSelectionById($selectedOptions);
            if ($selectedSelection) {
                $_defaultQty = $selectedSelection->getSelectionQty() * 1;
                $_canChangeQty = $selectedSelection->getSelectionCanChangeQty();
            } else {
                $_defaultQty = $selections[0]->getSelectionQty() * 1;
                $_canChangeQty = $selections[0]->getSelectionCanChangeQty();
            }
        } elseif (!$this->_showSingle() || $inPreConfigured) {
            $_defaultQty = $this->_getSelectedQty();
            $_canChangeQty = (bool) $_defaultQty;
        } else {
            $_defaultQty = $selections[0]->getSelectionQty() * 1;
            $_canChangeQty = $selections[0]->getSelectionCanChangeQty();
        }

        return [$_defaultQty, $_canChangeQty];
    }

    /**
     * Return the selection ID or the selection IDs of the option in the preconfigured buy request, as the request
     * holds them. Return 'None' when the option is not required and has no selection, and an empty array when the
     * product has no preconfigured values.
     *
     * @return int|string|array<int|string>
     */
    protected function _getSelectedOptions(): int|string|array
    {
        if (is_null($this->_selectedOptions)) {
            $this->_selectedOptions = [];
            $option = $this->getOption();

            if ($this->getProduct()->hasPreconfiguredValues()) {
                $configValue = $this->getProduct()->getPreconfiguredValues()
                    ->getData('bundle_option/' . $option->getId());
                if ($configValue) {
                    $this->_selectedOptions = $configValue;
                } elseif (!$option->getRequired()) {
                    $this->_selectedOptions = 'None';
                }
            }
        }

        return $this->_selectedOptions;
    }

    /**
     * Define if selection is selected
     *
     * @param  Mage_Catalog_Model_Product $selection
     * @return bool
     */
    protected function _isSelected($selection)
    {
        $selectedOptions = $this->_getSelectedOptions();
        if (is_numeric($selectedOptions)) {
            return ($selection->getSelectionId() == $this->_getSelectedOptions());
        }
        if (is_array($selectedOptions) && !empty($selectedOptions)) {
            return in_array($selection->getSelectionId(), $this->_getSelectedOptions());
        }
        if ($selectedOptions === 'None') {
            return false;
        }
        return ($selection->getIsDefault() && $selection->isSaleable());
    }

    /**
     * Retrieve selected option qty
     *
     * @return int
     */
    protected function _getSelectedQty()
    {
        if ($this->getProduct()->hasPreconfiguredValues()) {
            $selectedQty = (float) $this->getProduct()->getPreconfiguredValues()
                ->getData('bundle_option_qty/' . $this->getOption()->getId());
            if ($selectedQty < 0) {
                $selectedQty = 0;
            }
        } else {
            $selectedQty = 0;
        }

        return $selectedQty;
    }

    /**
     * Get product model
     *
     * @return Mage_Catalog_Model_Product
     */
    #[\Override]
    public function getProduct()
    {
        if (!$this->hasData('product')) {
            $this->setData('product', Mage::registry('current_product'));
        }
        return $this->getData('product');
    }

    /**
     * Returns the formatted string for the quantity chosen for the given selection
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getSelectionQtyTitlePrice(Mage_Catalog_Model_Product $selection, bool $includeContainer = true): string
    {
        $price = Mage::helper('bundle')->getPriceModel($this->getProduct())->getSelectionPreFinalPrice($this->getProduct(), $selection);
        $this->setFormatProduct($selection);
        $priceTitle = $selection->getSelectionQty() * 1 . ' x ' . $this->escapeHtml($selection->getName());

        $priceTitle .= ' &nbsp; ' . ($includeContainer ? '<span class="price-notice">' : '')
            . '+' . $this->formatPriceString($price, $includeContainer)
            . ($includeContainer ? '</span>' : '');

        return $priceTitle;
    }

    /**
     * Get price for selection product
     */
    public function getSelectionPrice(Mage_Catalog_Model_Product $selection): float
    {
        $store = $this->getProduct()->getStore();
        $price = Mage::helper('bundle')->getPriceModel($this->getProduct())->getSelectionPreFinalPrice($this->getProduct(), $selection);
        if (is_numeric($price)) {
            /** @var Mage_Core_Helper_Data $helper */
            $helper = $this->helper('core');
            $price = $helper::currencyByStore($price, $store, false);
        }
        return is_numeric($price) ? (float) $price : 0.0;
    }

    /**
     * Get title price for selection product
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getSelectionTitlePrice(Mage_Catalog_Model_Product $selection, bool $includeContainer = true): string
    {
        $price = Mage::helper('bundle')->getPriceModel($this->getProduct())->getSelectionPreFinalPrice($this->getProduct(), $selection, 1);
        $this->setFormatProduct($selection);
        $priceTitle = $this->escapeHtml($selection->getName());
        $priceTitle .= ' &nbsp; ' . ($includeContainer ? '<span class="price-notice">' : '')
            . '+' . $this->formatPriceString($price, $includeContainer)
            . ($includeContainer ? '</span>' : '');
        return $priceTitle;
    }

    /**
     * Set JS validation container for element
     *
     * @param string $elementId
     * @param string $containerId
     * @return string
     */
    public function setValidationContainer($elementId, $containerId)
    {
        return '<script>
            document.getElementById(\'' . $elementId . '\').advaiceContainer = \'' . $containerId . '\';
            document.getElementById(\'' . $elementId . '\').callbackFunction  = \'bundle.validationCallback\';
            </script>';
    }

    /**
     * Format price string
     *
     * @param float $price
     * @param bool $includeContainer
     * @return string
     * @throws Mage_Core_Model_Store_Exception
     */
    public function formatPriceString($price, $includeContainer = true)
    {
        $taxHelper  = Mage::helper('tax');
        /** @var Mage_Core_Helper_Data $coreHelper */
        $coreHelper = $this->helper('core');
        $currentProduct = $this->getProduct();
        if ($currentProduct->getPriceType() === Mage_Bundle_Model_Product_Price::PRICE_TYPE_DYNAMIC
                && $this->getFormatProduct()
        ) {
            $product = $this->getFormatProduct();
        } else {
            $product = $currentProduct;
        }

        $priceTax    = $taxHelper->getPrice($product, $price);
        $priceIncTax = $taxHelper->getPrice($product, $price, true);

        $formated = $coreHelper::currencyByStore($priceTax, $product->getStore(), true, $includeContainer);
        if ($taxHelper->displayBothPrices() && $priceTax != $priceIncTax) {
            $formated
                    .= ' (+'
                    . $coreHelper::currencyByStore($priceIncTax, $product->getStore(), true, $includeContainer)
                    . ' ' . $this->__('Incl. Tax') . ')';
        }

        return $formated;
    }

    public function getFormatProduct(): ?Mage_Catalog_Model_Product
    {
        return $this->getData('format_product');
    }

    public function setFormatProduct(?Mage_Catalog_Model_Product $value): static
    {
        return $this->setData('format_product', $value);
    }

    public function getOption(): ?Mage_Bundle_Model_Option
    {
        return $this->getData('option');
    }
}
