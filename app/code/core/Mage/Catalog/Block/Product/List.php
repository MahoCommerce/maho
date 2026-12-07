<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * Product list
 *
 * @package    Mage_Catalog
 */
class Mage_Catalog_Block_Product_List extends Mage_Catalog_Block_Product_Abstract
{
    /**
     * Default toolbar block name
     */
    protected string $_defaultToolbarBlock = 'catalog/product_list_toolbar';

    /**
     * Product Collection
     */
    protected ?Mage_Catalog_Model_Resource_Product_Collection $_productCollection = null;

    /**
     * Retrieve loaded category collection
     *
     * @return Mage_Catalog_Model_Resource_Product_Collection
     */
    protected function _getProductCollection(): ?Mage_Catalog_Model_Resource_Product_Collection
    {
        if (is_null($this->_productCollection)) {
            $layer = $this->getLayer();
            /** @var Mage_Catalog_Model_Layer $layer */
            if ($this->getShowRootCategory()) {
                $this->setCategoryId(Mage::app()->getStore()->getRootCategoryId());
            }

            if (Mage::registry('product')) {
                /** @var Mage_Catalog_Model_Resource_Category_Collection $categories */
                $categories = Mage::registry('product')->getCategoryCollection()
                    ->setPage(1, 1)
                    ->load();
                if ($categories->count()) {
                    $this->setCategoryId($categories->getFirstItem()->getId());
                }
            }

            $origCategory = null;
            if ($this->getCategoryId()) {
                $category = Mage::getModel('catalog/category')->load($this->getCategoryId());
                if ($category->getId()) {
                    $origCategory = $layer->getCurrentCategory();
                    $layer->setCurrentCategory($category);
                    $this->addModelTags($category);
                }
            }
            $this->_productCollection = $layer->getProductCollection();

            $this->prepareSortableFieldsByCategory($layer->getCurrentCategory());
            if ($layer->getCurrentCategory()->getOutOfStockLast()) {
                $this->_productCollection->addOutOfStockLastSort();
            }

            if ($origCategory) {
                $layer->setCurrentCategory($origCategory);
            }
        }

        return $this->_productCollection;
    }

    /**
     * Get catalog layer model
     *
     * @return Mage_Catalog_Model_Layer
     */
    public function getLayer(): ?Mage_Catalog_Model_Layer
    {
        $layer = Mage::registry('current_layer');
        if ($layer) {
            return $layer;
        }
        return Mage::getSingleton('catalog/layer');
    }

    /**
     * @return \Maho\Data\Collection<Mage_Catalog_Model_Product>
     */
    public function getLoadedProductCollection(): \Maho\Data\Collection
    {
        return $this->_getProductCollection();
    }

    /**
     * Retrieve current view mode
     *
     * @return string
     */
    public function getMode(): ?string
    {
        return $this->getChild('toolbar')->getCurrentMode();
    }

    /**
     * Need use as _prepareLayout - but problem in declaring collection from
     * another block (was problem with search result)
     */
    #[\Override]
    protected function _beforeToHtml(): ?static
    {
        $toolbar = $this->getToolbarBlock();

        // called prepare sortable parameters
        $collection = $this->_getProductCollection();

        // use sortable parameters
        if ($orders = $this->getAvailableOrders()) {
            $toolbar->setAvailableOrders($orders);
        }
        if ($sort = $this->getSortBy()) {
            $toolbar->setDefaultOrder($sort);
        }
        if ($dir = $this->getDefaultDirection()) {
            $toolbar->setDefaultDirection($dir);
        }
        if ($modes = $this->getModes()) {
            $toolbar->setModes($modes);
        }

        // set collection to toolbar and apply sort
        $toolbar->setCollection($collection);

        $this->setChild('toolbar', $toolbar);
        Mage::dispatchEvent('catalog_block_product_list_collection', [
            'collection' => $this->_getProductCollection(),
        ]);

        $this->_getProductCollection()->load();

        return parent::_beforeToHtml();
    }

    /**
     * Retrieve Toolbar block
     *
     * @return Mage_Catalog_Block_Product_List_Toolbar|Mage_Core_Block_Abstract
     */
    public function getToolbarBlock(): false|Mage_Core_Block_Abstract
    {
        if ($blockName = $this->getToolbarBlockName()) {
            if ($block = $this->getLayout()->getBlock($blockName)) {
                return $block;
            }
        }
        $block = $this->getLayout()->createBlock($this->_defaultToolbarBlock, microtime());
        return $block;
    }

    /**
     * Retrieve additional blocks html
     */
    public function getAdditionalHtml(): string
    {
        return $this->getChildHtml('additional');
    }

    /**
     * Retrieve list toolbar HTML
     */
    public function getToolbarHtml(): string
    {
        return $this->getChildHtml('toolbar');
    }

    /**
     * @return $this
     */
    public function setCollection(Mage_Catalog_Model_Resource_Product_Collection $collection): static
    {
        $this->_productCollection = $collection;
        return $this;
    }

    /**
     * @param string|array<string> $code
     * @throws Mage_Core_Exception
     */
    public function addAttribute(string|array $code): static
    {
        $this->_getProductCollection()->addAttributeToSelect($code);
        return $this;
    }

    public function getPriceBlockTemplate(): ?string
    {
        $value = $this->getData('price_block_template');
        return $value === null ? null : (string) $value;
    }

    /**
     * Retrieve Catalog Config object
     */
    protected function _getConfig(): Mage_Catalog_Model_Config
    {
        return Mage::getSingleton('catalog/config');
    }

    /**
     * Prepare Sort By fields from Category Data
     *
     * @return $this
     */
    public function prepareSortableFieldsByCategory(Mage_Catalog_Model_Category $category): static
    {
        if (!$this->getAvailableOrders()) {
            $this->setAvailableOrders($category->getAvailableSortByOptions());
        }
        $availableOrders = $this->getAvailableOrders();
        if (!$this->getSortBy()) {
            if ($categorySortBy = $category->getDefaultSortBy()) {
                if (!$availableOrders) {
                    $availableOrders = $this->_getConfig()->getAttributeUsedForSortByArray();
                }
                if (isset($availableOrders[$categorySortBy])) {
                    $this->setSortBy($categorySortBy);
                }
            }
        }

        return $this;
    }

    /**
     * Retrieve block cache tags based on product collection
     *
     * @return list<string>
     */
    #[\Override]
    public function getCacheTags(): array
    {
        return array_merge(
            parent::getCacheTags(),
            $this->getItemsTags($this->_getProductCollection()),
        );
    }

    /**
     * @return array<string, string>|null
     */
    public function getAvailableOrders(): ?array
    {
        return $this->getData('available_orders');
    }

    /**
     * @param array<string, string>|null $value
     */
    public function setAvailableOrders(?array $value): static
    {
        return $this->setData('available_orders', $value);
    }

    public function getCategoryId(): ?int
    {
        $value = $this->getData('category_id');
        return $value === null ? null : (int) $value;
    }

    public function setCategoryId(?int $value): static
    {
        return $this->setData('category_id', $value);
    }

    public function getDefaultDirection(): ?string
    {
        $value = $this->getData('default_direction');
        return $value === null ? null : (string) $value;
    }

    public function setDefaultDirection(?string $value): static
    {
        return $this->setData('default_direction', $value);
    }

    /**
     * @return array<string, string>|null
     */
    public function getModes(): ?array
    {
        return $this->getData('modes');
    }

    /**
     * @param array<string, string>|null $value
     */
    public function setModes(?array $value): static
    {
        return $this->setData('modes', $value);
    }

    public function getToolbarBlockName(): ?string
    {
        $value = $this->getData('toolbar_block_name');
        return $value === null ? null : (string) $value;
    }

    public function getSortBy(): ?string
    {
        $value = $this->getData('sort_by');
        return $value === null ? null : (string) $value;
    }

    public function setSortBy(?string $value): static
    {
        return $this->setData('sort_by', $value);
    }

    public function getShowRootCategory(): ?bool
    {
        $value = $this->getData('show_root_category');
        return $value === null ? null : (bool) $value;
    }
}
