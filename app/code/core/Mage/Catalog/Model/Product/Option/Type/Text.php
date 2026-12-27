<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

class Mage_Catalog_Model_Product_Option_Type_Text extends Mage_Catalog_Model_Product_Option_Type_Default
{
    public function getUserValue(): string
    {
        return (string) $this->getDataByKey('user_value');
    }

    /**
     * @param array<int|string, mixed> $values
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function validateUserValue(array $values): static
    {
        parent::validateUserValue($values);

        $option = $this->getOption();
        $value = trim($this->getUserValue());

        // Check requires option to have some value
        if (strlen($value) === 0 && $option->getIsRequire() && !$this->getSkipCheckRequiredOption()) {
            $this->setIsValid(false);
            Mage::throwException(Mage::helper('catalog')->__('Please specify the product required option "%s".', $option->getTitle()));
        }

        // Check maximal length limit
        $maxCharacters = $option->getMaxCharacters();
        if ($maxCharacters > 0 && Mage::helper('core/string')->strlen($value) > $maxCharacters) {
            $this->setIsValid(false);
            Mage::throwException(Mage::helper('catalog')->__('The text is too long'));
        }

        $this->setUserValue($value);
        return $this;
    }

    /**
     * Prepare option value for cart
     *
     * @return string|null Prepared option value
     */
    #[\Override]
    public function prepareForCart(): ?string
    {
        if ($this->getIsValid() && $this->getUserValue() !== '') {
            return $this->getUserValue();
        }
        return null;
    }

    /**
     * Return formatted option value for quote option
     *
     * @param string|null $value Prepared for cart option value
     */
    #[\Override]
    public function getFormattedOptionValue(?string $value): ?string
    {
        return Mage::helper('core')->escapeHtml($value);
    }
}
