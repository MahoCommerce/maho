<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Block_Product_List_Upsell extends Mage_Catalog_Block_Product_Abstract
{
    /**
     * Default MAP renderer type
     *
     * @var string
     */
    #[\Override]
    protected $_mapRenderer = 'msrp_noform';

    protected int $_columnCount = 4;

    /**
     * @var array<Mage_Catalog_Model_Product>|null
     */
    protected ?array $_items = null;

    protected ?Mage_Catalog_Model_Resource_Product_Link_Product_Collection $_itemCollection = null;

    /**
     * @var array<string, int> the item limits by item type, such as upsell or bundle
     */
    protected array $_itemLimits = [];

    /**
     * @return $this
     */
    protected function _prepareData(): static
    {
        $product = Mage::registry('product');
        /** @var Mage_Catalog_Model_Product $product */
        /** @var Mage_Catalog_Service_Product_Link $service */
        $service = Mage::getService('catalog/product_link');
        $this->_itemCollection = $service->getVisibleLinkCollection($product, Mage_Catalog_Service_Product_Link::TYPE_UP_SELL, (int) Mage::app()->getStore()->getId())
            ->setPositionOrder();
        if ($this->isModuleEnabled('Mage_Checkout', 'catalog')) {
            Mage::getResourceSingleton('checkout/cart')->addExcludeProductFilter(
                $this->_itemCollection,
                Mage::getSingleton('checkout/session')->getQuoteId(),
            );

            $this->_addProductAttributesAndPrices($this->_itemCollection);
        }

        if ($this->getItemLimit('upsell') > 0) {
            $this->_itemCollection->setPageSize($this->getItemLimit('upsell'));
        }

        $this->_itemCollection->load();

        /**
         * Updating collection with desired items
         */
        Mage::dispatchEvent('catalog_product_upsell', [
            'product'       => $product,
            'collection'    => $this->_itemCollection,
            'limit'         => $this->getItemLimits(),
        ]);

        foreach ($this->_itemCollection as $product) {
            $product->setDoNotUseCategoryId(true);
        }

        return $this;
    }

    /**
     * @return $this
     */
    #[\Override]
    protected function _beforeToHtml(): static
    {
        $this->_prepareData();
        return parent::_beforeToHtml();
    }

    /**
     * @return Mage_Catalog_Model_Resource_Product_Link_Product_Collection
     */
    public function getItemCollection(): ?\Mage_Catalog_Model_Resource_Product_Link_Product_Collection
    {
        return $this->_itemCollection;
    }

    /**
     * @return Mage_Catalog_Model_Product[]
     */
    public function getItems(): ?array
    {
        if (is_null($this->_items) && $this->getItemCollection()) {
            $this->_items = $this->getItemCollection()->getItems();
        }
        return $this->_items;
    }

    public function getRowCount(): float
    {
        return ceil(count($this->getItemCollection()->getItems()) / $this->getColumnCount());
    }

    /**
     * @return $this
     */
    public function setColumnCount(int|string $columns): static
    {
        if ((int) $columns > 0) {
            $this->_columnCount = (int) $columns;
        }
        return $this;
    }

    #[\Override]
    public function getColumnCount(): int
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
     * Set how many items we need to show in upsell block
     * Notice: this parameter will be also applied
     *
     * @param string $type
     * @param int $limit
     * @return $this
     */
    public function setItemLimit($type, $limit): static
    {
        if ((int) $limit > 0) {
            $this->_itemLimits[$type] = (int) $limit;
        }
        return $this;
    }

    /**
     * Return the limit of $type items that the block shows, or 0 for no limit
     */
    public function getItemLimit(string $type): int
    {
        return $this->_itemLimits[$type] ?? 0;
    }

    /**
     * @return array<string, int>
     */
    public function getItemLimits(): array
    {
        return $this->_itemLimits;
    }

    /**
     * Get tags array for saving cache
     *
     * @return list<string>
     */
    #[\Override]
    public function getCacheTags(): array
    {
        return array_merge(parent::getCacheTags(), $this->getItemsTags($this->getItems()));
    }
}
