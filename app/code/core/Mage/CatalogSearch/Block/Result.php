<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

declare(strict_types=1);

/**
 * Product search result block
 *
 * @package    Mage_CatalogSearch
 * @module     Catalog
 */
class Mage_CatalogSearch_Block_Result extends Mage_Core_Block_Template
{
    /**
     * @var \Maho\Data\Collection<Mage_Catalog_Model_Product>|null
     */
    protected ?\Maho\Data\Collection $_productCollection = null;

    /**
     * Retrieve query model object
     */
    protected function _getQuery(): Mage_CatalogSearch_Model_Query
    {
        /** @var Mage_CatalogSearch_Helper_Data $helper */
        $helper = $this->helper('catalogsearch');
        return $helper->getQuery();
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        /** @var Mage_CatalogSearch_Helper_Data $helper */
        $helper = $this->helper('catalogsearch');

        // add Home breadcrumb
        /** @var Mage_Page_Block_Html_Breadcrumbs $breadcrumbs */
        $breadcrumbs = $this->getLayout()->getBlock('breadcrumbs');
        if ($breadcrumbs) {
            $title = $this->__("Search results for: '%s'", $helper->getQueryText());

            $breadcrumbs->addCrumb('home', [
                'label' => $this->__('Home'),
                'title' => $this->__('Go to Home Page'),
                'link'  => Mage::getBaseUrl(),
            ])->addCrumb('search', [
                'label' => $title,
                'title' => $title,
            ]);
        }

        // modify page title
        $title = $this->__("Search results for: '%s'", $helper->getEscapedQueryText());
        $this->getLayout()->getBlock('head')->setTitle($title);

        return parent::_prepareLayout();
    }

    /**
     * Retrieve additional blocks html
     */
    public function getAdditionalHtml(): string
    {
        return $this->getLayout()->getBlock('search_result_list')->getChildHtml('additional');
    }

    /**
     * Retrieve search list toolbar block
     *
     * @return Mage_Catalog_Block_Product_List|array<mixed>
     */
    public function getListBlock(): array|false|Mage_Core_Block_Abstract|null
    {
        return $this->getChild('search_result_list');
    }

    /**
     * Set search available list orders
     *
     * @return $this
     */
    public function setListOrders(): static
    {
        $category = Mage::getSingleton('catalog/layer')
            ->getCurrentCategory();
        /** @var Mage_Catalog_Model_Category $category */
        $availableOrders = $category->getAvailableSortByOptions();
        unset($availableOrders['position']);
        $availableOrders = array_merge([
            'relevance' => $this->__('Relevance'),
        ], $availableOrders);

        $this->getListBlock()
            ->setAvailableOrders($availableOrders)
            ->setDefaultDirection('desc')
            ->setSortBy('relevance');

        return $this;
    }

    /**
     * Set available view mode
     *
     * @return $this
     */
    public function setListModes(): static
    {
        $this->getListBlock()
            ->setModes([
                'grid' => $this->__('Grid'),
                'list' => $this->__('List')]);
        return $this;
    }

    /**
     * Set Search Result collection
     *
     * @return $this
     */
    public function setListCollection(): static
    {
        return $this;
    }

    /**
     * Retrieve Search result list HTML output
     */
    public function getProductListHtml(): string
    {
        return $this->getChildHtml('search_result_list');
    }

    /**
     * @return \Maho\Data\Collection<Mage_Catalog_Model_Product>
     */
    protected function _getProductCollection(): \Maho\Data\Collection
    {
        $this->_productCollection ??= $this->getListBlock()->getLoadedProductCollection();

        return $this->_productCollection;
    }

    /**
     * Retrieve search result count
     *
     * @return string
     */
    public function getResultCount(): ?string
    {
        if (!$this->getData('result_count')) {
            $size = $this->_getProductCollection()->getSize();
            $this->_getQuery()->setNumResults($size);
            $this->setResultCount($size);
        }
        return $this->getData('result_count');
    }

    /**
     * Retrieve No Result or Minimum query length Text
     *
     * @return string
     */
    public function getNoResultText(): ?string
    {
        if (Mage::helper('catalogsearch')->isMinQueryLength()) {
            return Mage::helper('catalogsearch')->__(
                'Minimum Search query length is %s',
                $this->_getQuery()->getMinQueryLength(),
            );
        }
        return $this->_getData('no_result_text');
    }

    /**
     * Retrieve Note messages
     *
     * @return list<string>
     */
    public function getNoteMessages(): array
    {
        return Mage::helper('catalogsearch')->getNoteMessages();
    }

    public function setResultCount(?int $value): static
    {
        return $this->setData('result_count', $value);
    }
}
