<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Backend_Encrypted extends Mage_Core_Model_Config_Data
{
    /**
     * Decrypt value after loading
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        $value = (string) $this->getValue();
        if (!empty($value) && ($decrypted = Mage::helper('core')->decrypt($value))) {
            $this->setValue($decrypted);
        }
        return $this;
    }

    /**
     * Encrypt value before saving
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        $value = (string) $this->getValue();
        // don't change value, if an obscured value came
        if (preg_match('/^\*+$/', $this->getValue())) {
            $value = (string) parent::getOldValue();
        }
        if ($value !== '') {
            $this->setValue(Mage::helper('core')->encryptIdempotent($value));
        }
        return $this;
    }

    /**
     * Get & decrypt old value from configuration
     */
    #[\Override]
    public function getOldValue(): string
    {
        $value = (string) parent::getOldValue();
        return $value === '' ? '' : Mage::helper('core')->decrypt($value);
    }
}
