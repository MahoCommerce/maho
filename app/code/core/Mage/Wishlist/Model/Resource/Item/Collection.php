<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Wishlist
 */

declare(strict_types=1);

/**
 * Wishlist item collection
 *
 * @package    Mage_Wishlist
 *
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Mage_Wishlist_Model_Item>
 */
class Mage_Wishlist_Model_Resource_Item_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Collection wishlist instance
     */
    protected ?Mage_Wishlist_Model_Wishlist $wishlist = null;

    /**
     * Product Visibility Filter to product collection flag
     */
    protected bool $_productVisible = false;

    /**
     * Product Salable Filter to product collection flag
     */
    protected bool $_productSalable = false;

    /**
     * If product out of stock, its item will be removed after load
     */
    protected bool $_productInStock = false;

    /**
     * Product Ids array
     *
     * @var list<int>
     */
    protected array $_productIds = [];

    /**
     * Store Ids array
     *
     * @var list<int>
     */
    protected array $_storeIds = [];

    /**
     * Add days in wishlist filter of product collection
     */
    protected bool $_addDaysInWishlist = false;

    /**
     * Sum of items collection qty
     *
     * @var int|null
     */
    protected float|int|null $_itemsQty = null;

    /**
     * Whether product name attribute value table is joined in select
     */
    protected bool $_isProductNameJoined = false;

    /**
     * Customer website ID
     */
    protected ?int $_websiteId = null;

    /**
     * Customer group ID
     */
    protected ?int $_customerGroupId = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('wishlist/item');
        $this->addFilterToMap('store_id', 'main_table.store_id');
    }

    /**
     * After load processing
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();

        // Assign products
        $this->_assignOptions();
        $this->_assignProducts();
        $this->resetItemsDataChanged();

        $this->getPageSize();
        $this->calculateDaysInWishlist();

        return $this;
    }

    /**
     * Add options to items
     */
    protected function _assignOptions(): static
    {
        $itemIds = array_keys($this->_items);
        /** @var Mage_Wishlist_Model_Resource_Item_Option_Collection $optionCollection */
        $optionCollection = Mage::getModel('wishlist/item_option')->getCollection();
        $optionCollection->addItemFilter($itemIds);

        /** @var Mage_Wishlist_Model_Item $item */
        foreach ($this as $item) {
            $item->setOptions($optionCollection->getOptionsByItem($item));
        }
        $productIds = $optionCollection->getProductIds();
        $this->_productIds = array_merge($this->_productIds, $productIds);

        return $this;
    }

    /**
     * Add products to items and item options
     */
    protected function _assignProducts(): static
    {
        \Maho\Profiler::start('WISHLIST:' . __METHOD__);

        $productIds = [];
        foreach ($this as $item) {
            $productIds[] = (int) $item->getProductId();
        }
        $this->_productIds = array_merge($this->_productIds, $productIds);

        $productCollection = Mage::getModel('catalog/product')->getCollection();
        if ($this->getStoreId() !== null) {
            $productCollection->setStoreId($this->getStoreId());
        }
        $productCollection
            ->addIdFilter($this->_productIds)
            ->addAttributeToSelect(Mage::getSingleton('wishlist/config')->getProductAttributes())
            ->addOptionsToResult()
            ->addPriceData($this->_customerGroupId, $this->_websiteId)
            ->addStoreFilter()
            ->addUrlRewrite()
            ->addTaxPercents();

        if ($this->_productVisible) {
            $productCollection->setVisibility(Mage_Catalog_Model_Product_Visibility::getVisibleInSiteIds());
        }
        if ($this->_productSalable) {
            $productCollection = Mage::helper('adminhtml/sales')->applySalableProductTypesFilter($productCollection);
        }

        Mage::dispatchEvent('wishlist_item_collection_products_after_load', [
            'product_collection' => $productCollection,
        ]);

        $checkInStock = $this->_productInStock && !Mage::helper('cataloginventory')->isShowOutOfStock();

        foreach ($this as $item) {
            /** @var Mage_Catalog_Model_Product $product */
            $product = $productCollection->getItemById($item->getProductId());
            if ($product) {
                if ($checkInStock && !$product->isInStock()) {
                    $this->removeItemByKey($item->getId());
                } else {
                    $product->setCustomOptions([]);
                    $item->setProduct($product);
                    $item->setProductName($product->getName());
                    $item->setName($product->getName());
                    $item->setPrice($product->getPrice());
                }
            } else {
                $item->isDeleted(true);
            }
        }

        \Maho\Profiler::stop('WISHLIST:' . __METHOD__);

        return $this;
    }

    /**
     * Return the store of the wishlist, or null when the collection has no wishlist.
     */
    public function getStoreId(): ?int
    {
        return $this->wishlist?->getStoreId();
    }

    /**
     * Set Wishlist object to Collection
     */
    public function setWishlist(Mage_Wishlist_Model_Wishlist $wishlist): static
    {
        $this->wishlist = $wishlist;
        $wishlistId     = $wishlist->getId();
        if ($wishlistId) {
            $this->addFieldToFilter('wishlist_id', $wishlist->getId());
        } else {
            $this->_totalRecords = 0;
            $this->_setIsLoaded(true);
        }
        return $this;
    }

    /**
     * Add filtration by customer id
     */
    public function addCustomerIdFilter(int $customerId): static
    {
        $this->getSelect()
            ->join(
                ['wishlist' => $this->getTable('wishlist/wishlist')],
                'main_table.wishlist_id = wishlist.wishlist_id',
                [],
            )
            ->where('wishlist.customer_id = ?', (int) $customerId);
        return $this;
    }

    /**
     * Add filter by shared stores
     *
     * @param int|list<int> $storeIds
     */
    public function addStoreFilter(int|array $storeIds): static
    {
        if (!is_array($storeIds)) {
            $storeIds = [$storeIds];
        }
        $this->_storeIds = $storeIds;
        $this->addFieldToFilter('store_id', ['in' => $this->_storeIds]);

        return $this;
    }

    /**
     * Add items store data to collection
     */
    public function addStoreData(): static
    {
        $storeTable = Mage::getSingleton('core/resource')->getTableName('core/store');
        $this->getSelect()->join(['store' => $storeTable], 'main_table.store_id=store.store_id', [
            'store_name' => 'name',
            'item_store_id' => 'store_id',
        ]);
        return $this;
    }

    public function resetSortOrder(): static
    {
        $this->getSelect()->reset(Maho\Db\Select::ORDER);
        return $this;
    }

    /**
     * Set product Visibility Filter to product collection flag
     */
    public function setVisibilityFilter(bool $flag = true): static
    {
        $this->_productVisible = (bool) $flag;
        return $this;
    }

    /**
     * Set Salable Filter.
     * This filter apply Salable Product Types Filter to product collection.
     */
    public function setSalableFilter(bool $flag = true): static
    {
        $this->_productSalable = (bool) $flag;
        return $this;
    }

    /**
     * Set In Stock Filter.
     * This filter remove items with no salable product.
     */
    public function setInStockFilter(bool $flag = true): static
    {
        $this->_productInStock = (bool) $flag;
        return $this;
    }

    /**
     * Set add days in wishlist
     */
    public function setDaysInWishlist(bool $flag): self
    {
        $this->_addDaysInWishlist = $flag;
        return $this;
    }

    protected function calculateDaysInWishlist(): static
    {
        if ($this->_addDaysInWishlist !== true) {
            return $this;
        }

        foreach ($this->getItems() as $item) {
            $addedAt = new DateTimeImmutable($item->getAddedAt());
            $now = new DateTimeImmutable('now');
            $item->setDaysInWishlist($now->diff($addedAt)->format('%a'));
        }

        return $this;
    }

    /**
     * Adds filter on days in wishlist
     *
     * $constraints may contain 'from' and 'to' indexes with number of days to look for items
     *
     * @param array{from?: string, to?: string} $constraints
     */
    public function addDaysFilter(array $constraints): static
    {
        $filter = [];

        if (isset($constraints['from'])) {
            $filter['to'] = new DateTime('-' . ((int) $constraints['from'] - 1) . ' days');
        }

        if (isset($constraints['to'])) {
            $filter['from'] = new DateTime('-' . (int) $constraints['to'] . ' days');
        }

        if ($filter) {
            $filter['datetime'] = true;
            $this->addFieldToFilter('added_at', $filter);
        }

        return $this;
    }

    /**
     * Joins product name attribute value to use it in WHERE and ORDER clauses
     */
    protected function _joinProductNameTable(): static
    {
        if (!$this->_isProductNameJoined) {
            $entityTypeId = Mage::getResourceModel('catalog/config')
                    ->getEntityTypeId();
            $attribute = Mage::getModel('catalog/entity_attribute')
                ->loadByCode($entityTypeId, 'name');

            $storeId = Mage::app()->getStore()->getId();

            $this->getSelect()
                ->join(
                    ['product_name_table' => $attribute->getBackendTable()],
                    'product_name_table.entity_id=main_table.product_id'
                        . ' AND product_name_table.store_id=' . $storeId
                        . ' AND product_name_table.attribute_id=' . $attribute->getId()
                        . ' AND product_name_table.entity_type_id=' . $entityTypeId,
                    [],
                );

            $this->_isProductNameJoined = true;
        }
        return $this;
    }

    public function addProductNameFilter(?string $productName): static
    {
        $this->_joinProductNameTable();
        $this->getSelect()
            ->where('INSTR(product_name_table.value, ?)', $productName);

        return $this;
    }

    /**
     * Sets ordering by product name
     */
    public function setOrderByProductName(?string $dir): static
    {
        $this->_joinProductNameTable();
        $this->getSelect()->order('product_name_table.value ' . $dir);
        return $this;
    }

    /**
     * Get sum of items collection qty
     */
    public function getItemsQty(): int
    {
        if (is_null($this->_itemsQty)) {
            $this->_itemsQty = 0;
            foreach ($this as $wishlistItem) {
                $this->_itemsQty += $wishlistItem->getQty() ?: 1;
            }
        }

        return (int) $this->_itemsQty;
    }

    /**
     * Setter for $_websiteId
     */
    public function setWebsiteId(?int $websiteId): static
    {
        $this->_websiteId = $websiteId;
        return $this;
    }

    /**
     * Setter for $_customerGroupId
     */
    public function setCustomerGroupId(int $customerGroupId): static
    {
        $this->_customerGroupId = $customerGroupId;
        return $this;
    }
}
