<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @extends Mage_Adminhtml_Block_Sales_Order_Create_Sidebar_Abstract<Mage_Wishlist_Model_Item>
 */
class Mage_Adminhtml_Block_Sales_Order_Create_Sidebar_Wishlist extends Mage_Adminhtml_Block_Sales_Order_Create_Sidebar_Abstract
{
    /**
     * Storage action on selected item
     */
    #[\Override]
    protected string $_sidebarStorageAction = 'add_wishlist_item';

    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setId('sales_order_create_sidebar_wishlist');
        $this->setDataId('wishlist');
    }

    public function getHeaderText(): string
    {
        return Mage::helper('sales')->__('Wishlist');
    }

    /**
     * @return \Maho\Data\Collection<Mage_Wishlist_Model_Item>|false
     */
    #[\Override]
    public function getItemCollection(): \Maho\Data\Collection|false
    {
        $collection = $this->getData('item_collection');
        if (is_null($collection)) {
            $collection = $this->getCreateOrderModel()->getCustomerWishlist(true);
            if ($collection) {
                $collection = $collection->getItemsCollection()->load();
            }
            $this->setData('item_collection', $collection);
        }
        return $collection;
    }

    /**
     * @return array<array-key, \Maho\DataObject>
     */
    #[\Override]
    public function getItems(): array
    {
        $items = parent::getItems();
        foreach ($items as $item) {
            $product = $item->getProduct();
            $item->setName($product->getName());
            $item->setPrice($product->getFinalPrice(1));
            $item->setTypeId($product->getTypeId());
        }
        return $items;
    }

    /**
     * Retrieve product identifier linked with item
     *
     * @param   Mage_Wishlist_Model_Item $item
     */
    #[\Override]
    public function getProductId(Maho\DataObject $item): ?int
    {
        $id = $item->getProduct()->getId();
        return $id === null ? null : (int) $id;
    }

    /**
     * Retrieve identifier of block item
     */
    #[\Override]
    public function getIdentifierId(\Maho\DataObject $item): ?int
    {
        $id = $item->getId();
        return $id === null ? null : (int) $id;
    }

    #[\Override]
    public function canDisplay(): bool
    {
        if (!Mage::helper('wishlist')->isAllow()) {
            return false;
        }
        return parent::canDisplay();
    }

    /**
     * Retrieve possibility to display quantity column in grid of wishlist block
     */
    #[\Override]
    public function canDisplayItemQty(): bool
    {
        return true;
    }
}
