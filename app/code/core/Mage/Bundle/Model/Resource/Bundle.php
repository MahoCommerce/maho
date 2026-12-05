<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Bundle_Model_Resource_Bundle extends Mage_CatalogIndex_Model_Resource_Data_Abstract
{
    /**
     * Preparing select for getting selection's raw data by product id
     * also can be specified extra parameter for limit which columns should be selected
     *
     * @param list<string> $columns the columns of the selection table to read
     */
    protected function _getSelect(?int $productId, array $columns = []): Maho\Db\Select
    {
        return $this->_getReadAdapter()->select()
            ->from(['bundle_option' => $this->getTable('bundle/option')], ['type', 'option_id'])
            ->where('bundle_option.parent_id = ?', $productId)
            ->where('bundle_option.required = 1')
            ->joinLeft(
                [
                    'bundle_selection' => $this->getTable('bundle/selection')],
                'bundle_selection.option_id = bundle_option.option_id',
                $columns,
            );
    }

    /**
     * Retrieve selection data for specified product id
     *
     * @return list<array<string, DbValue>> the selection rows of the required options of the product, each with the type and the ID of its option
     */
    public function getSelectionsData(?int $productId): array
    {
        return $this->_getReadAdapter()->fetchAll($this->_getSelect(
            $productId,
            ['*'],
        ));
    }

    /**
     * Removing all quote items for specified product
     *
     * @param int $productId
     */
    public function dropAllQuoteChildItems($productId): void
    {
        $quoteItemIds = $this->_getReadAdapter()->fetchCol(
            $this->_getReadAdapter()->select()
            ->from($this->getTable('sales/quote_item'), ['item_id'])
            ->where('product_id = :product_id'),
            ['product_id' => $productId],
        );

        if ($quoteItemIds) {
            $this->_getWriteAdapter()->delete(
                $this->getTable('sales/quote_item'),
                ['parent_item_id IN(?)' => $quoteItemIds],
            );
        }
    }

    /**
     * Removes specified selections by ids for specified product id
     *
     * @param list<int> $ids the IDs of the selections to keep. An empty list deletes all the selections of the product.
     */
    public function dropAllUnneededSelections(int $productId, array $ids): void
    {
        $where = [
            'parent_product_id = ?' => $productId,
        ];
        if (!empty($ids)) {
            $where['selection_id NOT IN (?) '] = $ids;
        }
        $this->_getWriteAdapter()
            ->delete($this->getTable('bundle/selection'), $where);
    }

    /**
     * Save product relations
     *
     * @param array<int> $childIds the product IDs of the selections
     */
    public function saveProductRelations(int $parentId, array $childIds): static
    {
        Mage::getResourceSingleton('catalog/product_relation')
            ->processRelations($parentId, $childIds);

        return $this;
    }
}
