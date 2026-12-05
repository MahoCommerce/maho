<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

class Mage_Bundle_Model_Resource_Selection extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('bundle/selection', 'selection_id');
    }

    /**
     * Retrieve Price From index
     *
     * @param int $productId
     * @param float $qty
     * @param int $storeId
     * @param int $groupId
     * @return mixed
     */
    public function getPriceFromIndex($productId, $qty, $storeId, $groupId)
    {
        $adapter = $this->_getReadAdapter();
        $select = clone $adapter->select();
        $select->reset();

        $attrPriceId = Mage::getSingleton('eav/entity_attribute')
            ->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'price');
        $attrTierPriceId = Mage::getSingleton('eav/entity_attribute')
            ->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'tier_price');

        $websiteId = Mage::app()->getStore($storeId)->getWebsiteId();

        $select->from(['price_index' => $this->getTable('catalogindex/price')], ['price' => 'SUM(value)'])
            ->where('entity_id = :product_id')
            ->where('website_id = :website_id')
            ->where('customer_group_id = :customer_group')
            ->where('attribute_id = :price_attribute OR attribute_id = :tier_price_attribute')
            ->where('qty <= :qty')
            ->group('entity_id');

        $bind = [
            'product_id' => $productId,
            'website_id' => $websiteId,
            'customer_group' => $groupId,
            'price_attribute' => $attrPriceId,
            'tier_price_attribute' => $attrTierPriceId,
            'qty'   => $qty,
        ];

        $price = $adapter->fetchCol($select, $bind);
        if (!empty($price)) {
            return array_shift($price);
        }
        return 0;
    }

    /**
     * Return the IDs of the child products of the bundle $parentId in groups: [group => [productId => productId]].
     * Each option is one group. When $required is true, return only the groups of the required options. When no
     * option is required, return all the children in one group.
     *
     * @return array<int, array<int, int>>
     */
    public function getChildrenIds(?int $parentId, bool $required = true): array
    {
        $childrenIds = [];
        $notRequired = [];
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from(
                ['tbl_selection' => $this->getMainTable()],
                ['product_id', 'parent_product_id', 'option_id'],
            )
            ->join(
                ['e' => $this->getTable('catalog/product')],
                'e.entity_id = tbl_selection.product_id AND e.required_options=0',
                [],
            )
            ->join(
                ['tbl_option' => $this->getTable('bundle/option')],
                'tbl_option.option_id = tbl_selection.option_id',
                ['required'],
            )
            ->where('tbl_selection.parent_product_id = :parent_id');
        foreach ($adapter->fetchAll($select, ['parent_id' => $parentId]) as $row) {
            $productId = (int) $row['product_id'];
            if ($row['required']) {
                $childrenIds[(int) $row['option_id']][$productId] = $productId;
            } else {
                $notRequired[(int) $row['option_id']][$productId] = $productId;
            }
        }

        if (!$required) {
            $childrenIds = array_merge($childrenIds, $notRequired);
        } else {
            if (!$childrenIds) {
                foreach ($notRequired as $groupedChildrenIds) {
                    foreach ($groupedChildrenIds as $childId) {
                        $childrenIds[0][$childId] = $childId;
                    }
                }
            }
            if (!$childrenIds) {
                $childrenIds = [[]];
            }
        }

        return $childrenIds;
    }

    /**
     * Return the IDs of the bundles that have a selection of the product $childId.
     *
     * @param int|string|array<int|string> $childId the product ID, or a list of product IDs
     * @return list<int>
     */
    public function getParentIdsByChild(int|string|array $childId): array
    {
        $adapter = $this->_getReadAdapter();
        $select  = $adapter->select()
            ->distinct(true)
            ->from($this->getMainTable(), 'parent_product_id')
            ->where('product_id IN(?)', $childId);

        return array_map(intval(...), $adapter->fetchCol($select));
    }

    /**
     * @return list<int> the IDs of the selections of the bundle $parentId
     */
    public function getSelectionIds(int $parentId): array
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getMainTable(), 'selection_id')
            ->where('parent_product_id = ?', $parentId);

        return array_map(intval(...), $adapter->fetchCol($select));
    }

    /**
     * Save bundle item price per website
     *
     * @param Mage_Bundle_Model_Selection $item
     */
    public function saveSelectionPrice($item): void
    {
        $write = $this->_getWriteAdapter();
        if ($item->getDefaultPriceScope()) {
            $write->delete(
                $this->getTable('bundle/selection_price'),
                [
                    'selection_id = ?' => $item->getSelectionId(),
                    'website_id = ?'   => $item->getWebsiteId(),
                ],
            );
        } else {
            $values = [
                'selection_id' => $item->getSelectionId(),
                'website_id'   => $item->getWebsiteId(),
                'selection_price_type' => $item->getSelectionPriceType(),
                'selection_price_value' => $item->getSelectionPriceValue(),
            ];
            $write->insertOnDuplicate(
                $this->getTable('bundle/selection_price'),
                $values,
                ['selection_price_type', 'selection_price_value'],
            );
        }
    }
}
