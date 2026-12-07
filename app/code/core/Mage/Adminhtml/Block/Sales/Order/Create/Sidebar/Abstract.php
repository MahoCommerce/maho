<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @template TItem of \Maho\DataObject = \Maho\DataObject
 */
class Mage_Adminhtml_Block_Sales_Order_Create_Sidebar_Abstract extends Mage_Adminhtml_Block_Sales_Order_Create_Abstract
{
    /**
     * Default Storage action on selected item
     */
    protected string $_sidebarStorageAction = 'add';

    /**
     * Return name of sidebar storage action
     */
    public function getSidebarStorageAction(): string
    {
        return $this->_sidebarStorageAction;
    }

    public function canDisplay(): bool
    {
        return (bool) $this->getCustomerId();
    }

    public function canDisplayItemQty(): bool
    {
        return false;
    }

    /**
     * Retrieve availability removing items in block
     */
    public function canRemoveItems(): bool
    {
        return true;
    }

    /**
     * Retrieve identifier of block item
     *
     * @param TItem $item
     */
    public function getIdentifierId(\Maho\DataObject $item): ?int
    {
        return $item->getProductId();
    }

    /**
     * Retrieve item identifier of block item
     *
     * @param   TItem $item
     */
    public function getItemId(Maho\DataObject $item): ?int
    {
        $id = $item->getId();
        return $id === null ? null : (int) $id;
    }

    /**
     * Retrieve product identifier linked with item
     *
     * @param   TItem $item
     */
    public function getProductId(Maho\DataObject $item): ?int
    {
        $id = $item->getId();
        return $id === null ? null : (int) $id;
    }

    /**
     * Retrieve item count
     *
     * @return int
     */
    public function getItemCount(): ?int
    {
        $count = $this->getData('item_count');
        if (is_null($count)) {
            $count = count($this->getItems());
            $this->setData('item_count', $count);
        }
        return $count;
    }

    /**
     * Retrieve all items
     *
     * @return array<array-key, \Maho\DataObject>
     */
    public function getItems(): array
    {
        $items = [];
        $collection = $this->getItemCollection();
        if ($collection) {
            $productTypes = Mage::getConfig()->getNode('adminhtml/sales/order/create/available_product_types')->asArray();
            if (is_array($collection)) {
                $items = $collection;
            } else {
                $items = $collection->getItems();
            }

            /*
             * Filtering items by allowed product type
             */
            foreach ($items as $key => $item) {
                if ($item instanceof Mage_Catalog_Model_Product) {
                    $type = $item->getTypeId();
                } elseif ($item instanceof Mage_Sales_Model_Order_Item) {
                    $type = $item->getProductType();
                } elseif ($item instanceof Mage_Sales_Model_Quote_Item) {
                    $type = $item->getProductType();
                } else {
                    $type = '';
                    // Maybe some item, that can give us product via getProduct()
                    if (($item instanceof \Maho\DataObject) || method_exists($item, 'getProduct')) {
                        $product = $item->getProduct();
                        if ($product && ($product instanceof Mage_Catalog_Model_Product)) {
                            $type = $product->getTypeId();
                        }
                    }
                }
                if (!isset($productTypes[$type])) {
                    unset($items[$key]);
                }
            }
        }

        return $items;
    }

    /**
     * Retrieve item collection
     *
     * @return \Maho\Data\Collection<TItem>|array<TItem>|false
     */
    public function getItemCollection(): \Maho\Data\Collection|array|false
    {
        return false;
    }

    public function canDisplayPrice(): bool
    {
        return true;
    }
}
