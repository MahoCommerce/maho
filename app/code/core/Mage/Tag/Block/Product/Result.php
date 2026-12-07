<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tag
 */

declare(strict_types=1);

class Mage_Tag_Block_Product_Result extends Mage_Catalog_Block_Product_Abstract
{
    protected ?Mage_Tag_Model_Resource_Product_Collection $_productCollection = null;

    /**
     * @return Mage_Tag_Model_Tag
     */
    public function getTag(): ?Mage_Tag_Model_Tag
    {
        return Mage::registry('current_tag');
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $title = $this->getHeaderText();
        $this->getLayout()->getBlock('head')->setTitle($title);
        $this->getLayout()->getBlock('root')->setHeaderTitle($title);
        return parent::_prepareLayout();
    }

    public function setListOrders(): void
    {
        $this->getChild('search_result_list')
            ->setAvailableOrders([
                'name' => Mage::helper('tag')->__('Name'),
                'price' => Mage::helper('tag')->__('Price')]);
    }

    public function setListModes(): void
    {
        $this->getChild('search_result_list')
            ->setModes([
                'grid' => Mage::helper('tag')->__('Grid'),
                'list' => Mage::helper('tag')->__('List')]);
    }

    /**
     * @throws Mage_Core_Model_Store_Exception
     */
    public function setListCollection(): void
    {
        $this->getChild('search_result_list')
           ->setCollection($this->_getProductCollection());
    }

    public function getProductListHtml(): string
    {
        return $this->getChildHtml('search_result_list');
    }

    /**
     * @throws Mage_Core_Model_Store_Exception
     */
    protected function _getProductCollection(): Mage_Tag_Model_Resource_Product_Collection
    {
        if (is_null($this->_productCollection)) {
            $tagModel = Mage::getModel('tag/tag');
            $this->_productCollection = $tagModel->getEntityCollection()
                ->addAttributeToSelect(Mage::getSingleton('catalog/config')->getProductAttributes())
                ->addTagFilter($this->getTag()->getId())
                ->addStoreFilter(Mage::app()->getStore()->getId())
                ->addAttributeToFilter('status', [
                    'in' => Mage::getSingleton('catalog/product_status')->getSaleableStatusIds(),
                ])
                ->addPriceData()
                ->addUrlRewrite()
                ->setVisibility(Mage_Catalog_Model_Product_Visibility::getVisibleInSiteIds())
                ->setActiveFilter();
        }

        return $this->_productCollection;
    }

    /**
     * @return int
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getResultCount(): ?int
    {
        if (!$this->getData('result_count')) {
            $size = $this->_getProductCollection()->getSize();
            $this->setResultCount($size);
        }
        $value = $this->getData('result_count');
        return $value === null ? null : (int) $value;
    }

    public function getHeaderText(): bool|string
    {
        if ($this->getTag()->getName()) {
            return Mage::helper('tag')->__("Products tagged with '%s'", $this->escapeHtml($this->getTag()->getName()));
        }
        return false;
    }

    public function getSubheaderText(): bool
    {
        return false;
    }

    public function getNoResultText(): string
    {
        return Mage::helper('tag')->__('No matches found.');
    }

    public function setResultCount(?int $value): static
    {
        return $this->setData('result_count', $value);
    }
}
