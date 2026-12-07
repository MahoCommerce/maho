<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Model_Product_Option_Type_Select extends Mage_Catalog_Model_Product_Option_Type_Default
{
    /**
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function validateUserValue(mixed $values): static
    {
        parent::validateUserValue($values);

        // MySQL reads '5x' and '5,5' as 5, so the lookup, the cart and the price must all use these int IDs
        $value = $this->getUserValue();
        if ($this->_isSingleSelection()) {
            if (is_array($value)) {
                $value = count($value) === 1 ? reset($value) : null;
            }
            $value = (int) $value ?: null;
        } else {
            $value = array_values(array_unique(array_filter(
                array_map(intval(...), is_array($value) ? $value : explode(',', (string) $value)),
                fn(int $id): bool => $id > 0,
            )));
        }
        $this->setUserValue($value);

        $option = $this->getOption();

        if (empty($value) && $option->getIsRequire() && !$this->getSkipCheckRequiredOption()) {
            $this->setIsValid(false);
            Mage::throwException(Mage::helper('catalog')->__('Please specify the product required option "%s".', $option->getTitle()));
        }
        if (!$this->_isSingleSelection()) {
            $valuesCollection = $option->getOptionValuesByOptionId($value, $this->getProduct()->getStoreId())
                ->load();
            $valueCount = empty($value) ? 0 : (is_countable($value) ? count($value) : 1);
            if ($valuesCollection->count() != $valueCount) {
                $this->setIsValid(false);
                Mage::throwException(Mage::helper('catalog')->__('Please specify the product required option "%s".', $option->getTitle()));
            }
        }
        return $this;
    }

    /**
     * Prepare option value for cart
     *
     * @return int|string|null Prepared option value
     */
    #[\Override]
    public function prepareForCart(): int|string|null
    {
        if ($this->getIsValid() && $this->getUserValue()) {
            return is_array($this->getUserValue()) ? implode(',', $this->getUserValue()) : $this->getUserValue();
        }
        return null;
    }

    /**
     * Return formatted option value for quote option
     *
     * @param string|null $optionValue Prepared for cart option value
     * @return string
     */
    #[\Override]
    public function getFormattedOptionValue($optionValue): ?string
    {
        $this->_formattedOptionValue ??= Mage::helper('core')->escapeHtml(
            $this->getEditableOptionValue($optionValue),
        );
        return $this->_formattedOptionValue;
    }

    /**
     * Return printable option value
     *
     * @param string|null $optionValue Prepared for cart option value
     */
    #[\Override]
    public function getPrintableOptionValue($optionValue): string
    {
        return $this->getFormattedOptionValue($optionValue);
    }

    /**
     * Return currently unavailable product configuration message
     */
    protected function _getWrongConfigurationMessage(): string
    {
        return Mage::helper('catalog')->__('Some of the selected item options are not currently available.');
    }

    /**
     * Return formatted option value ready to edit, ready to parse
     *
     * @param string|null $optionValue Prepared for cart option value
     * @return string
     */
    #[\Override]
    public function getEditableOptionValue($optionValue): ?string
    {
        $option = $this->getOption();
        $result = '';
        if (!$this->_isSingleSelection()) {
            foreach (explode(',', $optionValue) as $value) {
                if ($_result = $option->getValueById($value)) {
                    $result .= $_result->getTitle() . ', ';
                } else {
                    if ($this->getListener()) {
                        $this->getListener()
                                ->setHasError(true)
                                ->setMessage(
                                    $this->_getWrongConfigurationMessage(),
                                );
                        $result = '';
                        break;
                    }
                }
            }
            $result = Mage::helper('core/string')->substr($result, 0, -2);
        } else {
            if ($_result = $option->getValueById($optionValue)) {
                $result = $_result->getTitle();
            } else {
                if ($this->getListener()) {
                    $this->getListener()
                            ->setHasError(true)
                            ->setMessage(
                                $this->_getWrongConfigurationMessage(),
                            );
                }
            }
        }
        return $result;
    }

    /**
     * Parse user input value and return cart prepared value, i.e. "one, two" => "1,2"
     *
     * @param array<int|string, int> $productOptionValues
     */
    #[\Override]
    public function parseOptionValue(string $optionValue, array $productOptionValues): ?string
    {
        $_values = [];
        if (!$this->_isSingleSelection()) {
            foreach (explode(',', $optionValue) as $value) {
                $value = trim($value);
                if (array_key_exists($value, $productOptionValues)) {
                    $_values[] = $productOptionValues[$value];
                }
            }
        } elseif ($this->_isSingleSelection() && array_key_exists($optionValue, $productOptionValues)) {
            $_values[] = $productOptionValues[$optionValue];
        }
        if (count($_values)) {
            return implode(',', $_values);
        }
        return null;
    }

    /**
     * Prepare option value for info buy request
     *
     * @param string|null $optionValue
     * @return array<mixed>|string
     */
    #[\Override]
    public function prepareOptionValueForRequest($optionValue): array|string
    {
        if (!$this->_isSingleSelection()) {
            return explode(',', $optionValue);
        }
        return $optionValue;
    }

    /**
     * Return Price for selected option
     *
     * @param string|null $optionValue Prepared for cart option value
     * @param float $basePrice
     */
    #[\Override]
    public function getOptionPrice($optionValue, $basePrice): float
    {
        $option = $this->getOption();
        $result = 0;

        if (!$this->_isSingleSelection()) {
            foreach (explode(',', $optionValue) as $value) {
                if ($_result = $option->getValueById($value)) {
                    $result += $this->_getChargableOptionPrice(
                        $_result->getPrice(),
                        $_result->getPriceType() == 'percent',
                        $basePrice,
                    );
                } else {
                    if ($this->getListener()) {
                        $this->getListener()
                                ->setHasError(true)
                                ->setMessage(
                                    $this->_getWrongConfigurationMessage(),
                                );
                        break;
                    }
                }
            }
        } elseif ($this->_isSingleSelection()) {
            if ($_result = $option->getValueById($optionValue)) {
                $result = $this->_getChargableOptionPrice(
                    $_result->getPrice(),
                    $_result->getPriceType() == 'percent',
                    $basePrice,
                );
            } else {
                if ($this->getListener()) {
                    $this->getListener()
                            ->setHasError(true)
                            ->setMessage(
                                $this->_getWrongConfigurationMessage(),
                            );
                }
            }
        }

        return $result;
    }

    /**
     * Return SKU for selected option
     *
     * @param string|null $optionValue Prepared for cart option value
     * @param string $skuDelimiter Delimiter for Sku parts
     * @return string
     */
    #[\Override]
    public function getOptionSku($optionValue, $skuDelimiter): ?string
    {
        $option = $this->getOption();

        if (!$this->_isSingleSelection()) {
            $skus = [];
            foreach (explode(',', $optionValue) as $value) {
                if ($optionSku = $option->getValueById($value)) {
                    $skus[] = $optionSku->getSku();
                } else {
                    if ($this->getListener()) {
                        $this->getListener()
                                ->setHasError(true)
                                ->setMessage(
                                    $this->_getWrongConfigurationMessage(),
                                );
                        break;
                    }
                }
            }
            $result = implode($skuDelimiter, $skus);
        } else {
            if ($result = $option->getValueById($optionValue)) {
                return $result->getSku();
            }
            if ($this->getListener()) {
                $this->getListener()
                        ->setHasError(true)
                        ->setMessage(
                            $this->_getWrongConfigurationMessage(),
                        );
            }
            return '';
        }

        return $result;
    }

    /**
     * Check if option has single or multiple values selection
     */
    protected function _isSingleSelection(): bool
    {
        $_single = [
            Mage_Catalog_Model_Product_Option::OPTION_TYPE_DROP_DOWN,
            Mage_Catalog_Model_Product_Option::OPTION_TYPE_RADIO,
        ];
        return in_array($this->getOption()->getType(), $_single);
    }
}
