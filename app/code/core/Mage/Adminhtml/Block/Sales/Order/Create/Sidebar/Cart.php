<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @extends Mage_Adminhtml_Block_Sales_Order_Create_Sidebar_Abstract<Mage_Sales_Model_Quote_Item>
 */
class Mage_Adminhtml_Block_Sales_Order_Create_Sidebar_Cart extends Mage_Adminhtml_Block_Sales_Order_Create_Sidebar_Abstract
{
    /**
     * Storage action on selected item
     */
    #[\Override]
    protected string $_sidebarStorageAction = 'add_cart_item';

    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setId('sales_order_create_sidebar_cart');
        $this->setDataId('cart');
    }

    public function getHeaderText(): string
    {
        return Mage::helper('sales')->__('Shopping Cart');
    }

    /**
     * @return array<Mage_Sales_Model_Quote_Item>
     */
    #[\Override]
    public function getItemCollection(): array
    {
        $collection = $this->getData('item_collection');
        if (is_null($collection)) {
            $collection = $this->getCreateOrderModel()->getCustomerCart()->getAllVisibleItems();
            $this->setData('item_collection', $collection);
        }
        return $collection;
    }

    #[\Override]
    public function canDisplayItemQty(): bool
    {
        return true;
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

    /**
     * Retrieve product identifier linked with item
     *
     * @param   Mage_Sales_Model_Quote_Item $item
     */
    #[\Override]
    public function getProductId(Maho\DataObject $item): ?int
    {
        $id = $item->getProduct()->getId();
        return $id === null ? null : (int) $id;
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $deleteAllConfirmString = Mage::helper('core')->jsQuoteEscape(
            Mage::helper('sales')->__('Are you sure you want to delete all items from shopping cart?'),
        );
        $button = $this->getLayout()->createBlock('adminhtml/widget_button')->setData([
            'label' => Mage::helper('sales')->__('Clear Shopping Cart'),
            'onclick' => 'order.clearShoppingCart(\'' . $deleteAllConfirmString . '\')',
            'style' => 'float: right;',
        ]);
        $this->setChild('empty_customer_cart_button', $button);

        return parent::_prepareLayout();
    }
}
