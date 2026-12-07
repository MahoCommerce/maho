<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Wishlist
 */

declare(strict_types=1);

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Mage_Wishlist_Model_Item_Option>
 */
class Mage_Wishlist_Model_Resource_Item_Option_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Array of option ids grouped by item id
     *
     * @var array<int, list<int>>
     */
    protected array $_optionsByItem = [];

    /**
     * Array of option ids grouped by product id
     *
     * @var array<int, list<int>>
     */
    protected array $_optionsByProduct = [];

    /**
     * Define resource model for collection
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('wishlist/item_option');
    }

    /**
     * Fill array of options by item and product
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();

        foreach ($this as $option) {
            $optionId   = (int) $option->getId();
            $itemId     = $option->getWishlistItemId();
            $productId  = $option->getProductId();
            if (isset($this->_optionsByItem[$itemId])) {
                $this->_optionsByItem[$itemId][] = $optionId;
            } else {
                $this->_optionsByItem[$itemId] = [$optionId];
            }
            if (isset($this->_optionsByProduct[$productId])) {
                $this->_optionsByProduct[$productId][] = $optionId;
            } else {
                $this->_optionsByProduct[$productId] = [$optionId];
            }
        }

        return $this;
    }

    /**
     * Apply quote item(s) filter to collection
     *
     * @param list<int|string>|Mage_Wishlist_Model_Item $item
     */
    public function addItemFilter(array|Mage_Wishlist_Model_Item $item): static
    {
        if ($item instanceof Mage_Wishlist_Model_Item) {
            $this->addFieldToFilter('wishlist_item_id', $item->getId());
        } elseif ($item === []) {
            $this->_totalRecords = 0;
            $this->_setIsLoaded(true);
        } else {
            $this->addFieldToFilter('wishlist_item_id', ['in' => $item]);
        }

        return $this;
    }

    /**
     * Get array of all product ids
     *
     * @return list<int>
     */
    public function getProductIds(): array
    {
        $this->load();

        return array_keys($this->_optionsByProduct);
    }

    /**
     * Get all option for item
     *
     * @return list<Mage_Wishlist_Model_Item_Option>
     */
    public function getOptionsByItem(Mage_Wishlist_Model_Item $item): array
    {
        $itemId = $item->getId();

        $this->load();

        $options = [];
        if (isset($this->_optionsByItem[$itemId])) {
            foreach ($this->_optionsByItem[$itemId] as $optionId) {
                $options[] = $this->_items[$optionId];
            }
        }

        return $options;
    }

    /**
     * Get all option for item
     *
     * @return list<Mage_Wishlist_Model_Item_Option>
     */
    public function getOptionsByProduct(int|Mage_Catalog_Model_Product $product): array
    {
        if ($product instanceof Mage_Catalog_Model_Product) {
            $productId = $product->getId();
        } else {
            $productId = $product;
        }

        $this->load();

        $options = [];
        if (isset($this->_optionsByProduct[$productId])) {
            foreach ($this->_optionsByProduct[$productId] as $optionId) {
                $options[] = $this->_items[$optionId];
            }
        }

        return $options;
    }
}
