<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Block_Layer_View extends Mage_Core_Block_Template
{
    /**
     * State block name
     */
    protected ?string $_stateBlockName = null;

    /**
     * Category Block Name
     */
    protected ?string $_categoryBlockName = null;

    /**
     * Attribute Filter Block Name
     */
    protected ?string $_attributeFilterBlockName = null;

    /**
     * Price Filter Block Name
     */
    protected ?string $_priceFilterBlockName = null;

    /**
     * Decimal Filter Block Name
     */
    protected ?string $_decimalFilterBlockName = null;

    /**
     * Internal constructor
     */
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();

        $this->_initBlocks();
    }

    /**
     * Initialize blocks names
     */
    protected function _initBlocks(): void
    {
        $this->_stateBlockName              = 'catalog/layer_state';
        $this->_categoryBlockName           = 'catalog/layer_filter_category';
        $this->_attributeFilterBlockName    = 'catalog/layer_filter_attribute';
        $this->_priceFilterBlockName        = 'catalog/layer_filter_price';
        $this->_decimalFilterBlockName      = 'catalog/layer_filter_decimal';
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        $stateBlock = $this->getLayout()->createBlock($this->_stateBlockName)
            ->setLayer($this->getLayer());

        $categoryBlock = $this->_createFilterBlock($this->_categoryBlockName)
            ->setLayer($this->getLayer())
            ->init();

        $this->setChild('layer_state', $stateBlock);
        $this->setChild('category_filter', $categoryBlock);

        $filterableAttributes = $this->_getFilterableAttributes();
        foreach ($filterableAttributes as $attribute) {
            if ($attribute->getAttributeCode() == 'price') {
                $filterBlockName = $this->_priceFilterBlockName;
            } elseif ($attribute->getBackendType() == 'decimal') {
                $filterBlockName = $this->_decimalFilterBlockName;
            } else {
                $filterBlockName = $this->_attributeFilterBlockName;
            }

            $this->setChild(
                $attribute->getAttributeCode() . '_filter',
                $this->_createFilterBlock($filterBlockName)
                    ->setLayer($this->getLayer())
                    ->setAttributeModel($attribute)
                ->init(),
            );
        }

        $this->getLayer()->apply();

        return parent::_prepareLayout();
    }

    /**
     * @throws \RuntimeException
     */
    protected function _createFilterBlock(string $type): Mage_Catalog_Block_Layer_Filter_Abstract
    {
        $block = $this->getLayout()->createBlock($type);
        if (!$block instanceof Mage_Catalog_Block_Layer_Filter_Abstract) {
            throw new \RuntimeException("Block {$type} is not a layer filter block.");
        }
        return $block;
    }

    /**
     * Get layer object
     *
     * @return Mage_Catalog_Model_Layer
     */
    public function getLayer(): ?Mage_Catalog_Model_Layer
    {
        return Mage::getSingleton('catalog/layer');
    }

    /**
     * Get all fiterable attributes of current category
     *
     * @return array<int, Mage_Catalog_Model_Resource_Eav_Attribute>
     */
    protected function _getFilterableAttributes(): array
    {
        $attributes = $this->getData('_filterable_attributes');
        if (is_null($attributes)) {
            $attributes = $this->getLayer()->getFilterableAttributes();
            $this->setData('_filterable_attributes', $attributes);
        }

        return $attributes;
    }

    /**
     * Get layered navigation state html
     */
    public function getStateHtml(): string
    {
        return $this->getChildHtml('layer_state');
    }

    /**
     * Get all layer filters
     *
     * @return list<Mage_Catalog_Block_Layer_Filter_Abstract>
     */
    public function getFilters(): array
    {
        $filters = [];
        // Layout XML can replace or remove a child, so keep only the filter blocks
        $categoryFilter = $this->_getCategoryFilter();
        if ($categoryFilter instanceof Mage_Catalog_Block_Layer_Filter_Abstract) {
            $filters[] = $categoryFilter;
        }

        $filterableAttributes = $this->_getFilterableAttributes();
        foreach ($filterableAttributes as $attribute) {
            $filter = $this->getChild($attribute->getAttributeCode() . '_filter');
            if ($filter instanceof Mage_Catalog_Block_Layer_Filter_Abstract) {
                $filters[] = $filter;
            }
        }

        return $filters;
    }

    /**
     * Get category filter block
     *
     * @return Mage_Catalog_Block_Layer_Filter_Category|array<mixed>
     */
    protected function _getCategoryFilter(): array|false|Mage_Core_Block_Abstract|null
    {
        return $this->getChild('category_filter');
    }

    /**
     * Check availability display layer options
     */
    public function canShowOptions(): bool
    {
        // One more value would exceed the limit, and the request would get a 404.
        if ($this->getLayer()->isFilterLimitReached()) {
            return false;
        }

        return array_any($this->getFilters(), fn(\Maho\DataObject $filter): bool => $filter->getItemsCount() > 0);
    }

    /**
     * Check availability display layer block
     */
    public function canShowBlock(): bool
    {
        return $this->canShowOptions() || count($this->getLayer()->getState()->getFilters());
    }

    /**
     * Retrieve Price Filter block
     *
     * @return Mage_Catalog_Block_Layer_Filter_Price|array<mixed>
     */
    protected function _getPriceFilter(): array|false|Mage_Core_Block_Abstract|null
    {
        return $this->getChild('_price_filter');
    }

    /**
     * Get url for 'Clear All' link
     *
     * @return string
     */
    public function getClearUrl(): ?string
    {
        return $this->getChild('layer_state')->getClearUrl();
    }
}
