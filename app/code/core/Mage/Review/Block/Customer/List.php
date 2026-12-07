<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

class Mage_Review_Block_Customer_List extends Mage_Customer_Block_Account_Dashboard
{
    /**
     * Product reviews collection
     */
    protected ?Mage_Review_Model_Resource_Review_Product_Collection $_collection = null;

    /**
     * Initializes collection
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_collection = Mage::getModel('review/review')->getProductCollection();
        $this->_collection
            ->addStoreFilter(Mage::app()->getStore()->getId())
            ->addCustomerFilter((int) Mage::getSingleton('customer/session')->getCustomerId())
            ->setDateOrder();
    }

    /**
     * Gets collection items count
     */
    public function count(): int
    {
        return $this->_collection->getSize();
    }

    /**
     * Get html code for toolbar
     */
    public function getToolbarHtml(): string
    {
        return $this->getChildHtml('toolbar');
    }

    /**
     * Initializes toolbar
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        $toolbar = $this->getLayout()->createBlock('page/html_pager', 'customer_review_list.toolbar')
            ->setCollection($this->getCollection());

        $this->setChild('toolbar', $toolbar);
        return parent::_prepareLayout();
    }

    /**
     * Get collection
     *
     * @return Mage_Review_Model_Resource_Review_Product_Collection
     */
    protected function _getCollection(): ?Mage_Review_Model_Resource_Review_Product_Collection
    {
        return $this->_collection;
    }

    /**
     * Get collection
     */
    public function getCollection(): Mage_Review_Model_Resource_Review_Product_Collection
    {
        return $this->_getCollection();
    }

    /**
     * Get review link
     */
    public function getReviewLink(): string
    {
        return Mage::getUrl('review/customer/view/');
    }

    /**
     * Get product link
     */
    public function getProductLink(): string
    {
        return Mage::getUrl('catalog/product/view/');
    }

    /**
     * Format date in short format
     */
    public function dateFormat(DateTime|string|null $date): string
    {
        return $this->formatDate($date, Mage_Core_Model_Locale::FORMAT_TYPE_SHORT);
    }

    /**
     * @return $this
     */
    #[\Override]
    protected function _beforeToHtml(): static
    {
        $this->_getCollection()
            ->load()
            ->addReviewSummary();
        return parent::_beforeToHtml();
    }
}
