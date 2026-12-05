<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogInventory
 */

/**
 * @phpstan-type QtyRow array{customer_group_id: int|string, min_sale_qty: scalar|null}
 */
class Mage_CatalogInventory_Helper_Minsaleqty extends Mage_Core_Helper_Abstract
{
    #[\Override]
    protected $_moduleName = 'Mage_CatalogInventory';

    /**
     * Retrieve fixed qty value
     *
     * @param mixed $qty
     * @return float|null
     */
    protected function _fixQty($qty)
    {
        return (empty($qty) ? null : (float) $qty);
    }

    /**
     * Generate a storable representation of a value
     *
     * @param mixed $value
     * @return string
     */
    protected function _serializeValue($value)
    {
        if (is_numeric($value)) {
            $data = (float) $value;
            return (string) $data;
        }
        if (is_array($value)) {
            $data = [];
            foreach ($value as $groupId => $qty) {
                if (!array_key_exists($groupId, $data)) {
                    $data[$groupId] = $this->_fixQty($qty);
                }
            }
            if (count($data) == 1 && array_key_exists(Mage_Customer_Model_Group::CUST_GROUP_ALL, $data)) {
                return (string) $data[Mage_Customer_Model_Group::CUST_GROUP_ALL];
            }
            return Mage::helper('core')->jsonEncode($data);
        }
        return '';
    }

    /**
     * Create a value from a storable representation
     *
     * @return array<int|string, scalar|null>
     */
    protected function _unserializeValue(string|false|null $value): array
    {
        if (is_numeric($value)) {
            return [
                Mage_Customer_Model_Group::CUST_GROUP_ALL => $this->_fixQty($value),
            ];
        }
        if (!is_string($value) || $value === '') {
            return [];
        }
        try {
            $result = Mage::helper('core/unserializeArray')->unserialize($value);
        } catch (Exception) {
            return [];
        }
        if (!is_array($result)) {
            return [];
        }
        if ($this->_isEncodedArrayFieldValue($result)) {
            return $this->_decodeArrayFieldValue($result);
        }
        return array_filter($result, fn($qty) => $qty === null || is_scalar($qty));
    }

    /**
     * Check whether value is in form retrieved by _encodeArrayFieldValue()
     *
     * @param mixed $value
     * @return bool
     */
    protected function _isEncodedArrayFieldValue($value)
    {
        if (!is_array($value)) {
            return false;
        }
        unset($value['__empty']);
        return array_all($value, fn($row) => is_array($row)
            && array_key_exists('customer_group_id', $row) && (is_int($row['customer_group_id']) || is_string($row['customer_group_id']))
            && array_key_exists('min_sale_qty', $row) && ($row['min_sale_qty'] === null || is_scalar($row['min_sale_qty'])));
    }

    /**
     * Encode value to be used in Mage_Adminhtml_Block_System_Config_Form_Field_Array_Abstract
     *
     * @param array<int|string, scalar|null> $value
     * @return array<string, array{customer_group_id: int|string, min_sale_qty: ?float}>
     */
    protected function _encodeArrayFieldValue(array $value): array
    {
        $result = [];
        foreach ($value as $groupId => $qty) {
            $_id = Mage::helper('core')->uniqHash('_');
            $result[$_id] = [
                'customer_group_id' => $groupId,
                'min_sale_qty' => $this->_fixQty($qty),
            ];
        }
        return $result;
    }

    /**
     * Decode value from used in Mage_Adminhtml_Block_System_Config_Form_Field_Array_Abstract
     *
     * @param array<array-key, QtyRow|string> $value rows that _isEncodedArrayFieldValue() accepts
     * @return array<int|string, ?float>
     */
    protected function _decodeArrayFieldValue(array $value): array
    {
        $result = [];
        unset($value['__empty']);
        foreach ($value as $row) {
            if (is_array($row)) {
                $result[$row['customer_group_id']] = $this->_fixQty($row['min_sale_qty']);
            }
        }
        return $result;
    }

    /**
     * Retrieve min_sale_qty value from config
     *
     * @param int $customerGroupId
     * @param mixed $store
     * @return float|null
     */
    public function getConfigValue($customerGroupId, $store = null)
    {
        $value = Mage::getStoreConfig(Mage_CatalogInventory_Model_Stock_Item::XML_PATH_MIN_SALE_QTY, $store);
        $value = $this->_unserializeValue($value);
        $groupId = array_key_exists($customerGroupId, $value) ? $customerGroupId : Mage_Customer_Model_Group::CUST_GROUP_ALL;
        return $this->_fixQty($value[$groupId] ?? null);
    }

    /**
     * Make value readable by Mage_Adminhtml_Block_System_Config_Form_Field_Array_Abstract
     *
     * @return array<string, array{customer_group_id: int|string, min_sale_qty: ?float}>
     */
    public function makeArrayFieldValue(\Maho\Simplexml\Element|string|false|null $value): array
    {
        if ($value instanceof \Maho\Simplexml\Element) {
            $value = (string) $value;
        }
        return $this->_encodeArrayFieldValue($this->_unserializeValue($value));
    }

    /**
     * Make value ready for store
     *
     * @param mixed $value
     * @return string
     */
    public function makeStorableArrayFieldValue($value)
    {
        if ($this->_isEncodedArrayFieldValue($value)) {
            $value = $this->_decodeArrayFieldValue($value);
        }
        $value = $this->_serializeValue($value);
        return $value;
    }
}
