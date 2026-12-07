<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

declare(strict_types=1);

/**
 * Advanced search result
 *
 * @package    Mage_CatalogSearch
 *
 * @phpstan-import-type SearchCriteria from Mage_CatalogSearch_Model_Advanced
 */
class Mage_CatalogSearch_Block_Advanced_Result extends Mage_Core_Block_Template
{
    #[\Override]
    protected function _prepareLayout(): static
    {
        /** @var Mage_Page_Block_Html_Breadcrumbs $breadcrumbs */
        $breadcrumbs = $this->getLayout()->getBlock('breadcrumbs');
        if ($breadcrumbs) {
            $breadcrumbs->addCrumb('home', [
                'label' => Mage::helper('catalogsearch')->__('Home'),
                'title' => Mage::helper('catalogsearch')->__('Go to Home Page'),
                'link' => Mage::getBaseUrl(),
            ])->addCrumb('search', [
                'label' => Mage::helper('catalogsearch')->__('Catalog Advanced Search'),
                'link' => $this->getUrl('*/*/'),
            ])->addCrumb('search_result', [
                'label' => Mage::helper('catalogsearch')->__('Results'),
            ]);
        }
        return parent::_prepareLayout();
    }

    public function setListOrders(): void
    {
        $category = Mage::getSingleton('catalog/layer')
            ->getCurrentCategory();
        /** @var Mage_Catalog_Model_Category $category */

        $availableOrders = $category->getAvailableSortByOptions();
        unset($availableOrders['position']);
        $availableOrders = array_merge([
            'relevance' => $this->__('Relevance'),
        ], $availableOrders);
        $this->getChild('search_result_list')
            ->setAvailableOrders($availableOrders)
            ->setSortBy('relevance');
    }

    public function setListModes(): void
    {
        $this->getChild('search_result_list')
            ->setModes([
                'grid' => Mage::helper('catalogsearch')->__('Grid'),
                'list' => Mage::helper('catalogsearch')->__('List')]);
    }

    public function setListCollection(): void
    {
        $this->getChild('search_result_list')
           ->setCollection($this->_getProductCollection());
    }

    /**
     * @return Mage_CatalogSearch_Model_Resource_Advanced_Collection
     */
    protected function _getProductCollection(): ?Mage_CatalogSearch_Model_Resource_Advanced_Collection
    {
        return $this->getSearchModel()->getProductCollection();
    }

    public function getSearchModel(): Mage_CatalogSearch_Model_Advanced|Mage_Core_Model_Abstract
    {
        return Mage::getSingleton('catalogsearch/advanced');
    }

    /**
     * @return int
     */
    public function getResultCount(): ?int
    {
        if (!$this->getData('result_count')) {
            $size = $this->getSearchModel()->getProductCollection()->getSize();
            $this->setResultCount($size);
        }
        $value = $this->getData('result_count');
        return $value === null ? null : (int) $value;
    }

    public function getProductListHtml(): string
    {
        return $this->getChildHtml('search_result_list');
    }

    /**
     * @throws Exception
     */
    public function getFormUrl(): string
    {
        return Mage::getModel('core/url')
            ->setQueryParams($this->getRequest()->getQuery())
            ->getUrl('*/*/', ['_escape' => true]);
    }

    /**
     * @return array{left: list<SearchCriteria>, right: list<SearchCriteria>}
     */
    public function getSearchCriterias(): array
    {
        $searchCriterias = $this->getSearchModel()->getSearchCriterias();
        $middle = (int) ceil(count($searchCriterias) / 2);
        $left = array_slice($searchCriterias, 0, $middle);
        $right = array_slice($searchCriterias, $middle);

        return ['left' => $left, 'right' => $right];
    }

    public function setResultCount(?int $value): static
    {
        return $this->setData('result_count', $value);
    }
}
