<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * @template TCollection of Mage_Catalog_Model_Resource_Product_Collection = Mage_Catalog_Model_Resource_Product_Collection
 */
class Mage_Catalog_Model_Layer extends \Maho\DataObject
{
    public const string XML_PATH_MAX_SELECTED_FILTERS = 'catalog/layered_navigation/max_selected_filters';

    /**
     * The product collections, by category ID
     *
     * @var array<int, TCollection>
     */
    protected array $_productCollections = [];

    /**
     * Key which can be used for load/save aggregation data
     *
     * @var string
     */
    protected $_stateKey = null;

    /**
     * Get data aggregation object
     *
     * @return Mage_CatalogIndex_Model_Aggregation
     */
    public function getAggregator()
    {
        return Mage::getSingleton('catalogindex/aggregation');
    }

    /**
     * Get layer state key
     *
     * @return string
     */
    public function getStateKey()
    {
        if ($this->_stateKey === null) {
            $this->_stateKey = 'STORE_' . Mage::app()->getStore()->getId()
                . '_CAT_' . $this->getCurrentCategory()->getId()
                . '_CUSTGROUP_' . Mage::helper('customer')->getCurrentGroupId();
        }

        return $this->_stateKey;
    }

    /**
     * Get default tags for current layer state
     *
     * @param list<string> $additionalTags
     * @return list<string>
     */
    public function getStateTags(array $additionalTags = []): array
    {
        $additionalTags = array_merge($additionalTags, [
            Mage_Catalog_Model_Category::CACHE_TAG . $this->getCurrentCategory()->getId(),
        ]);

        return $additionalTags;
    }

    /**
     * Retrieve current layer product collection
     *
     * @return Mage_Catalog_Model_Resource_Product_Collection
     */
    public function getProductCollection()
    {
        $categoryId = (int) $this->getCurrentCategory()->getId();
        if (isset($this->_productCollections[$categoryId])) {
            $collection = $this->_productCollections[$categoryId];
        } else {
            $collection = $this->getCurrentCategory()->getProductCollection();
            $this->prepareProductCollection($collection);
            $this->_productCollections[$categoryId] = $collection;
        }

        return $collection;
    }

    /**
     * Initialize product collection
     *
     * @param TCollection $collection
     * @return $this
     */
    public function prepareProductCollection($collection): static
    {
        $collection
            ->addAttributeToSelect(Mage::getSingleton('catalog/config')->getProductAttributes())
            ->addPriceData()
            ->addTaxPercents()
            ->setVisibility(Mage_Catalog_Model_Product_Visibility::getVisibleInCatalogIds())
            ->addUrlRewrite($this->getCurrentCategory()->getId());

        return $this;
    }

    /**
     * Apply layer
     * Method is colling after apply all filters, can be used
     * for prepare some index data before getting information
     * about existing intexes
     *
     * @return $this
     */
    public function apply(): static
    {
        $stateSuffix = '';
        foreach ($this->getState()->getFilters() as $filterItem) {
            $stateSuffix .= '_' . $filterItem->getFilter()->getRequestVar()
                . '_' . $filterItem->getValueString();
        }
        if (!empty($stateSuffix)) {
            $this->_stateKey = $this->getStateKey() . $stateSuffix;
        }

        return $this;
    }

    /**
     * Retrieve current category model
     * If no category found in registry, the root will be taken
     *
     * @return Mage_Catalog_Model_Category
     */
    public function getCurrentCategory()
    {
        $category = $this->getData('current_category');
        if (is_null($category)) {
            if ($category = Mage::registry('current_category')) {
                $this->setData('current_category', $category);
            } else {
                $category = Mage::getModel('catalog/category')->load($this->getCurrentStore()->getRootCategoryId());
                $this->setData('current_category', $category);
            }
        }

        return $category;
    }

    /**
     * Change current category object
     *
     * @param mixed $category
     * @return $this
     */
    public function setCurrentCategory($category): static
    {
        if (is_numeric($category)) {
            $category = Mage::getModel('catalog/category')->load($category);
        }
        if (!$category instanceof Mage_Catalog_Model_Category) {
            Mage::throwException(Mage::helper('catalog')->__('Category must be an instance of Mage_Catalog_Model_Category.'));
        }
        if (!$category->getId()) {
            Mage::throwException(Mage::helper('catalog')->__('Invalid category.'));
        }

        if ($category->getId() != $this->getCurrentCategory()->getId()) {
            $this->setData('current_category', $category);
        }

        return $this;
    }

    /**
     * Retrieve current store model
     *
     * @return Mage_Core_Model_Store
     */
    public function getCurrentStore()
    {
        return Mage::app()->getStore();
    }

    /**
     * Get collection of all filterable attributes for layer products set
     *
     * @return array<int, Mage_Catalog_Model_Resource_Eav_Attribute>
     */
    public function getFilterableAttributes(): array
    {
        $setIds = $this->_getSetIds();
        if (!$setIds) {
            return [];
        }

        $eavConfig = Mage::getSingleton('eav/config');
        /** @var Mage_Catalog_Model_Resource_Eav_Attribute[] $attributes */
        $attributes = [];
        foreach ($setIds as $setId) {
            $setAttributeIds = $eavConfig->getAttributeSetAttributeIds($setId);
            foreach ($setAttributeIds as $attributeId) {
                if (!isset($attributes[$attributeId])) {
                    $attribute = $eavConfig->getAttribute(Mage_Catalog_Model_Product::ENTITY, $attributeId);
                    if ($attribute instanceof Mage_Catalog_Model_Resource_Eav_Attribute
                        && $this->_filterFilterableAttributes($attribute)
                        && $attribute->getIsFilterable()
                    ) {
                        $attributes[$attributeId] = $attribute;
                    }
                }
            }
        }
        uasort($attributes, fn($a, $b) => $a->getPosition() - $b->getPosition());

        return $attributes;
    }

    /**
     * Prepare attribute for use in layered navigation
     *
     * @param   Mage_Eav_Model_Entity_Attribute $attribute
     * @return  Mage_Eav_Model_Entity_Attribute
     */
    protected function _prepareAttribute($attribute)
    {
        Mage::getResourceSingleton('catalog/product')->getAttribute($attribute);
        return $attribute;
    }

    /**
     * Add filters to attribute collection
     *
     * @param   Mage_Catalog_Model_Resource_Product_Attribute_Collection $collection
     * @return  Mage_Catalog_Model_Resource_Product_Attribute_Collection
     */
    protected function _prepareAttributeCollection($collection)
    {
        $collection->addIsFilterableFilter();
        return $collection;
    }

    /**
     * Filter which attributes are included in getFilterableAttributes
     */
    protected function _filterFilterableAttributes(Mage_Catalog_Model_Resource_Eav_Attribute $attribute): bool
    {
        return $attribute->getIsFilterable() > 0;
    }

    /**
     * Retrieve layer state object
     *
     * @return Mage_Catalog_Model_Layer_State
     */
    public function getState()
    {
        $state = $this->getData('state');
        if (is_null($state)) {
            \Maho\Profiler::start(__METHOD__);
            $state = Mage::getModel('catalog/layer_state');
            $this->setData('state', $state);
            \Maho\Profiler::stop(__METHOD__);
        }

        return $state;
    }

    /**
     * Check the filter values of the request before the filters apply them.
     * Return false for a value that no filter link produces, or for more values than the limit.
     */
    public function isValidRequest(Mage_Core_Controller_Request_Http $request): bool
    {
        $count = 0;
        foreach ($this->_getRequestFilters() as $filter) {
            $values = $filter->countRequestValues($request);
            if ($values === null) {
                return false;
            }
            $count += $values;
        }

        $limit = $this->getMaxSelectedFilters();

        return $limit === 0 || $count <= $limit;
    }

    /**
     * The highest number of filter options that one page can select, or 0 for no limit.
     */
    public function getMaxSelectedFilters(): int
    {
        return max(0, (int) Mage::getStoreConfig(self::XML_PATH_MAX_SELECTED_FILTERS));
    }

    public function isFilterLimitReached(): bool
    {
        $limit = $this->getMaxSelectedFilters();

        return $limit > 0 && count($this->getState()->getFilters()) >= $limit;
    }

    /**
     * @return Mage_Catalog_Model_Layer_Filter_Abstract[]
     */
    protected function _getRequestFilters(): array
    {
        $filters = [Mage::getModel('catalog/layer_filter_category')->setLayer($this)];
        foreach ($this->getFilterableAttributes() as $attribute) {
            /** @var Mage_Catalog_Model_Layer_Filter_Abstract $filter */
            $filter = Mage::getModel($this->_getFilterModelName($attribute));
            $filters[] = $filter->setLayer($this)->setAttributeModel($attribute);
        }

        return $filters;
    }

    /**
     * The filter model for an attribute, as Mage_Catalog_Block_Layer_View picks its filter block.
     */
    protected function _getFilterModelName(Mage_Catalog_Model_Resource_Eav_Attribute $attribute): string
    {
        if ($attribute->getAttributeCode() === 'price') {
            return 'catalog/layer_filter_price';
        }
        if ($attribute->getBackendType() === 'decimal') {
            return 'catalog/layer_filter_decimal';
        }

        return 'catalog/layer_filter_attribute';
    }

    /**
     * Get attribute sets identifiers of current product set
     *
     * @return list<int>
     */
    protected function _getSetIds(): array
    {
        $key = $this->getStateKey() . '_SET_IDS';
        $setIds = $this->getAggregator()->getCacheData($key);

        if ($setIds === null) {
            $setIds = $this->getProductCollection()->getSetIds();
            $this->getAggregator()->saveCacheData($setIds, $key, $this->getStateTags());
        }

        return array_map(intval(...), array_values($setIds));
    }

    public function setStore(?int $value): static
    {
        return $this->setData('store', $value);
    }

}
