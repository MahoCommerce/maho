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
 * @extends Mage_Adminhtml_Block_Sales_Order_Create_Sidebar_Abstract<Mage_Catalog_Model_Product>
 */
class Mage_Adminhtml_Block_Sales_Order_Create_Sidebar_Pcompared extends Mage_Adminhtml_Block_Sales_Order_Create_Sidebar_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setId('sales_order_create_sidebar_pcompared');
        $this->setDataId('pcompared');
    }

    public function getHeaderText(): string
    {
        return Mage::helper('sales')->__('Recently Compared Products');
    }

    /**
     * @return \Maho\Data\Collection<Mage_Catalog_Model_Product>
     */
    #[\Override]
    public function getItemCollection(): \Maho\Data\Collection
    {
        $productCollection = $this->getData('item_collection');
        if (is_null($productCollection)) {
            // get products to skip
            $skipProducts = [];
            if ($collection = $this->getCreateOrderModel()->getCustomerCompareList()) {
                $collection = $collection->getItemCollection()
                    ->useProductItem()
                    ->setStoreId($this->getStoreId())
                    ->setCustomerId((int) $this->getCustomerId())
                    ->load();
                foreach ($collection as $item) {
                    $skipProducts[] = $item->getProductId();
                }
            }

            // prepare products collection and apply visitors log to it
            $productCollection = Mage::getModel('catalog/product')->getCollection()
                ->setStoreId($this->getQuote()->getStoreId())
                ->addStoreFilter($this->getQuote()->getStoreId())
                ->addAttributeToSelect('name')
                ->addAttributeToSelect('price')
                ->addAttributeToSelect('image');
            Mage::getResourceSingleton('reports/event')->applyLogToCollection(
                $productCollection,
                Mage_Reports_Model_Event::EVENT_PRODUCT_COMPARE,
                $this->getCustomerId(),
                0,
                $skipProducts,
            );

            $productCollection->load();
            $this->setData('item_collection', $productCollection);
        }
        return $productCollection;
    }

    /**
     * Retrieve availability removing items in block
     */
    #[\Override]
    public function canRemoveItems(): bool
    {
        return false;
    }

    /**
     * Get product Id
     *
     * @param Mage_Catalog_Model_Product $item
     */
    #[\Override]
    public function getIdentifierId(\Maho\DataObject $item): ?int
    {
        $id = $item->getId();
        return $id === null ? null : (int) $id;
    }

    /**
     * Retrieve product identifier of block item
     */
    #[\Override]
    public function getProductId(Maho\DataObject $item): ?int
    {
        $id = $item->getId();
        return $id === null ? null : (int) $id;
    }
}
