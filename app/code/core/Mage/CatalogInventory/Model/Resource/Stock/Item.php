<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogInventory
 */

/**
 * @extends Mage_Core_Model_Resource_Db_Abstract<Mage_CatalogInventory_Model_Stock_Item>
 * @phpstan-import-type InsertRow from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_CatalogInventory_Model_Resource_Stock_Item extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('cataloginventory/stock_item', 'item_id');
    }

    /**
     * Loading stock item data by product
     */
    public function loadByProductId(Mage_CatalogInventory_Model_Stock_Item $item, ?int $productId): static
    {
        if ($productId !== null) {
            $select = $this->_getLoadSelect('product_id', $productId, $item)
                ->where('stock_id = :stock_id');
            $data = $this->_getReadAdapter()->fetchRow($select, [':stock_id' => $item->getStockId()]);
            if ($data) {
                $item->setData($data);
            }
        }
        $this->_afterLoad($item);
        return $this;
    }

    /**
     * Retrieve select object and join it to product entity table to get type ids
     *
     * @param Mage_CatalogInventory_Model_Stock_Item $object
     */
    #[\Override]
    protected function _getLoadSelect(string $field, int|string $value, Mage_Core_Model_Abstract $object): \Maho\Db\Select
    {
        return parent::_getLoadSelect($field, $value, $object)
            ->join(
                ['p' => $this->getTable('catalog/product')],
                'product_id=p.entity_id',
                ['type_id'],
            );
    }

    /**
     * Add join for catalog in stock field to product collection
     *
     * @param Mage_Catalog_Model_Resource_Product_Collection $productCollection
     * @return $this
     */
    public function addCatalogInventoryToProductCollection($productCollection): static
    {
        $adapter = $this->_getReadAdapter();
        $isManageStock = (string) Mage::getStoreConfigAsInt(Mage_CatalogInventory_Model_Stock_Item::XML_PATH_MANAGE_STOCK);
        $stockExpr = $adapter->getCheckSql('cisi.use_config_manage_stock = 1', $isManageStock, 'cisi.manage_stock');
        $stockExpr = $adapter->getCheckSql("({$stockExpr} = 1)", 'cisi.is_in_stock', '1');

        $productCollection->joinTable(
            ['cisi' => 'cataloginventory/stock_item'],
            'product_id=entity_id',
            [
                'is_saleable' => new Maho\Db\Expr($stockExpr),
                'inventory_in_stock' => 'is_in_stock',
            ],
            null,
            'left',
        );
        return $this;
    }

    /**
     * Use qty correction for qty column update
     *
     * @param Mage_CatalogInventory_Model_Stock_Item $object
     * @return InsertRow
     */
    #[\Override]
    protected function _prepareDataForSave(Mage_Core_Model_Abstract $object): array
    {
        $data = parent::_prepareDataForSave($object);
        if (!$object->isObjectNew() && $object->getQtyCorrection()) {
            $qty = abs($object->getQtyCorrection());
            if ($object->getQtyCorrection() < 0) {
                $data['qty'] = new Maho\Db\Expr('qty-' . $qty);
            } else {
                $data['qty'] = new Maho\Db\Expr('qty+' . $object->getQtyCorrection());
            }
        }
        return $data;
    }
}
