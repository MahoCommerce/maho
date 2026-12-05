<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

class Mage_Bundle_Block_Catalog_Product_List_Partof extends Mage_Catalog_Block_Product_Abstract
{
    protected int $_columnCount = 4;
    /** @var array<array-key, Mage_Catalog_Model_Product>|null */
    protected ?array $_items = null;
    protected ?Mage_Catalog_Model_Resource_Product_Collection $_itemCollection = null;
    protected ?Mage_Catalog_Model_Product $_product = null;

    /**
     * @return $this
     */
    protected function _prepareData()
    {
        $collection = Mage::getModel('catalog/product')->getResourceCollection()
            ->addAttributeToSelect(Mage::getSingleton('catalog/config')->getProductAttributes())
            ->addAttributeToSort('position', 'asc')
            ->addStoreFilter()
            ->addAttributeToFilter('status', [
                'in' => Mage::getSingleton('catalog/product_status')->getSaleableStatusIds(),
            ])
            ->addPriceData()
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::getVisibleInCatalogIds());

        $bundleSelect = $collection->getConnection()->select()
            ->from(['bo' => $collection->getTable('bundle/option')], 'bo.parent_id')
            ->join(['bs' => $collection->getTable('bundle/selection')], 'bs.option_id = bo.option_id', [])
            ->where('bs.product_id = ?', (int) $this->getProduct()->getId());
        $collection->getSelect()->where('e.entity_id IN (?)', new Maho\Db\Expr((string) $bundleSelect));

        if ($cartProductIds = Mage::getSingleton('checkout/cart')->getProductIds()) {
            $collection->addIdFilter($cartProductIds, true);
        }

        $collection->load();
        $this->_itemCollection = $collection;

        return $this;
    }

    /**
     * @return $this
     */
    #[\Override]
    protected function _beforeToHtml()
    {
        $this->_prepareData();
        return parent::_beforeToHtml();
    }

    /**
     * @return mixed
     */
    public function getItemCollection()
    {
        return $this->_itemCollection;
    }

    /**
     * @return array<array-key, Mage_Catalog_Model_Product>
     */
    public function getItems(): array
    {
        $this->_items ??= $this->getItemCollection()->getItems();
        return $this->_items;
    }

    /**
     * @return float
     */
    public function getRowCount()
    {
        return ceil($this->getItemCollection()->getSize() / $this->getColumnCount());
    }

    public function setColumnCount(int|string $columns): static
    {
        if ((int) $columns > 0) {
            $this->_columnCount = (int) $columns;
        }
        return $this;
    }

    /**
     * @return int
     */
    #[\Override]
    public function getColumnCount()
    {
        return $this->_columnCount;
    }

    public function resetItemsIterator(): void
    {
        $this->getItems();
        reset($this->_items);
    }

    /**
     * @return mixed
     */
    public function getIterableItem()
    {
        $item = current($this->_items);
        next($this->_items);
        return $item;
    }

    /**
     * Get current product from registry
     *
     * @return Mage_Catalog_Model_Product
     */
    #[\Override]
    public function getProduct()
    {
        if (!$this->_product) {
            $this->_product = Mage::registry('product');
        }
        return $this->_product;
    }
}
