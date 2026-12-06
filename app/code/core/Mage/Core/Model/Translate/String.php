<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @method Mage_Core_Model_Resource_Translate_String _getResource()
 * @method Mage_Core_Model_Resource_Translate_String getResource()
 */

class Mage_Core_Model_Translate_String extends Mage_Core_Model_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('core/translate_string');
    }

    /**
     * @param string $string
     * @return $this
     */
    public function setString($string): static
    {
        $this->setData('string', $string);
        //$this->setData('string', strtolower($string));
        return $this;
    }

    /**
     * Retrieve string
     *
     * @return string
     */
    public function getString()
    {
        //return strtolower($this->getData('string'));
        return $this->getData('string');
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    public function getTranslate(): ?string
    {
        $value = $this->getData('translate');
        return $value === null ? null : (string) $value;
    }

    public function setTranslate(?string $value): static
    {
        return $this->setData('translate', $value);
    }

    /**
     * @return array<int, string|null>|null
     */
    public function getStoreTranslations(): ?array
    {
        return $this->getData('store_translations');
    }

    /**
     * @param array<int, string|null>|null $value
     */
    public function setStoreTranslations(?array $value): static
    {
        return $this->setData('store_translations', $value);
    }

    public function getLocale(): ?string
    {
        $value = $this->getData('locale');
        return $value === null ? null : (string) $value;
    }

    public function setLocale(?string $value): static
    {
        return $this->setData('locale', $value);
    }
}
