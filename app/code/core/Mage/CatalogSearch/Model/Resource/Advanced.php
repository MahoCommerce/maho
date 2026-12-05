<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

/**
 * @phpstan-import-type SearchValue from Mage_CatalogSearch_Model_Advanced
 * The condition that the advanced search applies to an attribute: a value, a range with the keys from and to,
 * the option IDs of a multiselect (in_set) or of a select (in), or a text to search (like)
 * @phpstan-type SearchCondition string|array<int|string, string>|array{in_set: array<int|string, string>}|array{in: array<int|string, string>}|array{like: string}
 */
class Mage_CatalogSearch_Model_Resource_Advanced extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product', 'entity_id');
    }

    /**
     * Prepare response object and dispatch prepare price event
     * Return response object
     *
     * @param Maho\Db\Select $select
     * @return \Maho\DataObject
     */
    protected function _dispatchPreparePriceEvent($select)
    {
        // prepare response object for event
        $response = new \Maho\DataObject();
        $response->setAdditionalCalculations([]);

        // prepare event arguments
        $eventArgs = [
            'select'          => $select,
            'table'           => 'price_index',
            'store_id'        => Mage::app()->getStore()->getId(),
            'response_object' => $response,
        ];

        Mage::dispatchEvent('catalog_prepare_price_select', $eventArgs);

        return $response;
    }

    /**
     * Prepare search condition for attribute
     *
     * @param SearchValue $value
     * @return SearchCondition|false
     */
    public function prepareCondition(
        Mage_Catalog_Model_Resource_Eav_Attribute $attribute,
        string|array $value,
        Mage_Catalog_Model_Resource_Product_Collection $collection,
    ): array|string|false {
        $condition = false;

        if (is_array($value)) {
            if (!empty($value['from']) || !empty($value['to'])) { // range
                $condition = $value;
            } elseif (in_array($attribute->getBackendType(), ['varchar', 'text'])) { // multiselect
                $condition = ['in_set' => $value];
            } elseif (!isset($value['from']) && !isset($value['to'])) { // select
                $condition = ['in' => $value];
            }
        } else {
            if ((string) $value !== '') {
                if (in_array($attribute->getBackendType(), ['varchar', 'text', 'static'])) {
                    $condition = ['like' => '%' . $value . '%']; // text search
                } else {
                    $condition = $value;
                }
            }
        }

        return $condition;
    }

    /**
     * Add filter by attribute rated price
     *
     * @param array{from: string, to: string, ...<int|string, string>} $value
     */
    public function addRatedPriceFilter(
        Mage_Catalog_Model_Resource_Product_Collection $collection,
        Mage_Catalog_Model_Resource_Eav_Attribute $attribute,
        array $value,
        int|float $rate = 1,
    ): bool {
        $from = $value['from'];
        $to = $value['to'];
        if ($from === '' && $to === '') {
            return false;
        }

        $collection->addPriceData();
        $select     = $collection->getSelect();
        $response = $this->_dispatchPreparePriceEvent($select);
        $additional = implode('', $response->getAdditionalCalculations());
        $price = sprintf('price_index.min_price %s * %s', $additional, $rate);

        if ($from !== '') {
            $select->where($price . ' >= ?', $from);
        }
        if ($to !== '') {
            $select->where($price . ' <= ?', $to);
        }

        return true;
    }

    /**
     * Add filter by indexable attribute
     *
     * @param SearchValue $value
     */
    public function addIndexableAttributeModifiedFilter(
        Mage_Catalog_Model_Resource_Product_Collection $collection,
        Mage_Catalog_Model_Resource_Eav_Attribute $attribute,
        string|array $value,
    ): bool {
        if ($attribute->getIndexType() == 'decimal') {
            $table = $this->getTable('catalog/product_index_eav_decimal');
        } else {
            $table = $this->getTable('catalog/product_index_eav');
        }

        if (is_array($value)) {
            if (isset($value['from']) && isset($value['to'])) {
                if (empty($value['from']) && empty($value['to'])) {
                    return false;
                }
            }
        }

        $indexSelect = $this->_getReadAdapter()->select()
            ->from($table, ['entity_id'])
            ->where('attribute_id = ?', (int) $attribute->getAttributeId())
            ->where('store_id = ?', (int) Mage::app()->getStore()->getId());

        if (is_array($value) && (isset($value['from']) || isset($value['to']))) {
            if (isset($value['from']) && !empty($value['from'])) {
                $indexSelect->where('value >= ?', $value['from']);
            }
            if (isset($value['to']) && !empty($value['to'])) {
                $indexSelect->where('value <= ?', $value['to']);
            }
        } else {
            $indexSelect->where('value IN(?)', $value);
        }

        $collection->getSelect()->where("e.entity_id IN ({$indexSelect})");

        return true;
    }
}
