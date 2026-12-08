<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Backend_Serialized_Array extends Mage_Adminhtml_Model_System_Config_Backend_Serialized
{
    /**
     * Check object existence in incoming data and unset array element with '__empty' key
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        try {
            Mage::helper('core')->jsonEncode($this->getValue());
        } catch (Exception) {
            Mage::throwException(Mage::helper('adminhtml')->__('Serialized data is incorrect'));
        }

        $value = $this->getValue();
        if (is_array($value)) {
            unset($value['__empty']);
            $rows = [];
            foreach ($value as $rowKey => $row) {
                $rows[self::getUniqueSafeRowKey($rowKey, $rows)] = $row;
            }
            $value = $rows;
        }
        $this->setValue($value);
        return parent::_beforeSave();
    }

    /**
     * Return the row key if it holds only letters, digits, "_" and "-". Else return "_" and the MD5 hash of the key.
     *
     * The array field renderer uses the row key as an HTML id and in JavaScript.
     */
    public static function getSafeRowKey(int|string $rowKey): string
    {
        $rowKey = (string) $rowKey;
        if (preg_match('/^[A-Za-z0-9_-]+$/D', $rowKey) === 1) {
            return $rowKey;
        }
        return '_' . md5($rowKey);
    }

    /**
     * Return getSafeRowKey() of $rowKey. If $rows already has that key, hash the key again until $rows does not
     * have it. Two keys can give the same safe key: "_" and the MD5 hash of a key is itself a safe key.
     *
     * @param array<array-key, mixed> $rows
     */
    public static function getUniqueSafeRowKey(int|string $rowKey, array $rows): string
    {
        $safeKey = self::getSafeRowKey($rowKey);
        while (array_key_exists($safeKey, $rows)) {
            $safeKey = '_' . md5($safeKey);
        }
        return $safeKey;
    }
}
