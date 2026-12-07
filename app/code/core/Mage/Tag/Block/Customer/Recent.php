<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tag
 */

class Mage_Tag_Block_Customer_Recent extends Mage_Core_Block_Template
{
    protected ?Mage_Tag_Model_Resource_Product_Collection $_collection = null;

    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();

        $this->_collection = Mage::getModel('tag/tag')->getEntityCollection()
            ->addStoreFilter(Mage::app()->getStore()->getId())
            ->addCustomerFilter(Mage::getSingleton('customer/session')->getCustomerId())
            ->addAttributeToSelect(Mage::getSingleton('catalog/config')->getProductAttributes())
            ->setDescOrder()
            ->setPageSize(5)
            ->setActiveFilter()
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::getVisibleInSiteIds())
            ->load()
            ->addProductTags();
    }

    public function count(): int
    {
        return $this->_collection->getSize();
    }

    /**
     * @return Mage_Tag_Model_Resource_Product_Collection
     */
    protected function _getCollection(): ?Mage_Tag_Model_Resource_Product_Collection
    {
        return $this->_collection;
    }

    public function getCollection(): Mage_Tag_Model_Resource_Product_Collection
    {
        return $this->_getCollection();
    }

    public function dateFormat(string $date): string
    {
        return $this->formatDate($date, Mage_Core_Model_Locale::FORMAT_TYPE_SHORT);
    }

    public function getAllTagsUrl(): string
    {
        return Mage::getUrl('tag/customer');
    }

    #[\Override]
    protected function _toHtml(): string
    {
        if ($this->_collection->getSize() > 0) {
            return parent::_toHtml();
        }
        return '';
    }
}
