<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * The data of one filter item:
 * - label: the text of the item
 * - value: the value of the request parameter that applies the item
 * - count: the number of products that the item matches
 * @phpstan-type FilterItemData array{label: string, value: string, count: int, is_selected?: bool, position?: int}
 */
abstract class Mage_Catalog_Model_Layer_Filter_Abstract extends \Maho\DataObject
{
    /**
     * Request variable name with filter value
     */
    protected ?string $_requestVar = null;

    /**
     * Array of filter items
     *
     * @var list<Mage_Catalog_Model_Layer_Filter_Item>|null
     */
    protected ?array $_items = null;

    /**
     * Set request variable name which is used for apply filter
     */
    public function setRequestVar(?string $varName): static
    {
        $this->_requestVar = $varName;
        return $this;
    }

    /**
     * Get request variable name which is used for apply filter
     */
    public function getRequestVar(): string
    {
        return $this->_requestVar;
    }

    /**
     * Get filter value for reset current filter state
     */
    public function getResetValue(): int|string|null
    {
        return null;
    }

    /**
     * Whether this filter accepts several simultaneous values.
     *
     * Single-value by default; multi-select attribute filters override this.
     */
    public function isMultipleSelect(): bool
    {
        return false;
    }

    /**
     * How several selected values combine: "or" or "and".
     */
    public function getOperation(): string
    {
        return 'or';
    }

    /**
     * Whether the selected values are excluded from the result.
     */
    public function isReverse(): bool
    {
        return false;
    }

    /**
     * How the filter values show: "list" or "checkbox".
     */
    public function getDisplayMode(): string
    {
        return 'list';
    }

    /**
     * Values currently applied for a multi-select filter, in the order selected.
     *
     * Empty for single-value filters.
     *
     * @return list<int|string>
     */
    public function getAppliedValues(): array
    {
        return [];
    }

    /**
     * Retrieve filter value for Clear All Items filter state
     */
    public function getCleanValue(): null
    {
        return null;
    }

    public function apply(Mage_Core_Controller_Request_Http $request, ?Mage_Catalog_Block_Layer_Filter_Abstract $filterBlock): static
    {
        return $this;
    }

    /**
     * Count the values that the request gives to this filter, 0 when the request has no value for it.
     * Return null when the request has a value that the links of this filter never produce.
     * This filter cannot check its values, so it counts any value as one.
     */
    public function countRequestValues(Mage_Core_Controller_Request_Http $request): ?int
    {
        $value = $request->getParam($this->getRequestVar());

        return $value === null || $value === '' ? 0 : 1;
    }

    /**
     * Get filter items count
     */
    public function getItemsCount(): int
    {
        return count($this->getItems());
    }

    /**
     * Get all filter items
     *
     * @return list<Mage_Catalog_Model_Layer_Filter_Item>
     */
    public function getItems(): ?array
    {
        if (is_null($this->_items)) {
            $this->_initItems();
        }
        return $this->_items;
    }

    /**
     * Get data array for building filter items
     *
     * @return list<FilterItemData>
     */
    protected function _getItemsData(): array
    {
        return [];
    }

    /**
     * Initialize filter items
     */
    protected function _initItems(): static
    {
        $data = $this->_getItemsData();
        $items = [];
        foreach ($data as $itemData) {
            $item = $this->_createItem(
                $itemData['label'],
                $itemData['value'],
                $itemData['count'],
            );
            if (isset($itemData['is_selected'])) {
                $item->setIsSelected($itemData['is_selected']);
            }
            $items[] = $item;
        }
        $this->_items = $items;
        return $this;
    }

    public function getLayer(): ?Mage_Catalog_Model_Layer
    {
        $layer = $this->_getData('layer');
        if (is_null($layer)) {
            $layer = Mage::getSingleton('catalog/layer');
            $this->setData('layer', $layer);
        }
        return $layer;
    }

    /**
     * Create filter item object
     *
     * @param   list<string>|string|int|float|null $value
     */
    protected function _createItem(?string $label, array|string|int|float|null $value, ?int $count = 0): Mage_Catalog_Model_Layer_Filter_Item
    {
        return Mage::getModel('catalog/layer_filter_item')
            ->setFilter($this)
            ->setLabel($label === null ? null : (string) $label)
            ->setValue($value === null || is_array($value) ? $value : (string) $value)
            ->setCount($count === null ? null : (int) $count);
    }

    /**
     * Get all product ids from from collection with applied filters
     *
     * @return list<int|string>
     */
    protected function _getFilterEntityIds(): array
    {
        return $this->getLayer()->getProductCollection()->getAllIdsCache();
    }

    /**
     * Get product collection select object with applied filters
     */
    protected function _getBaseCollectionSql(): Maho\Db\Select
    {
        return $this->getLayer()->getProductCollection()->getSelect();
    }

    /**
     * Set attribute model to filter
     */
    public function setAttributeModel(Mage_Eav_Model_Entity_Attribute $attribute): static
    {
        $this->setRequestVar($attribute->getAttributeCode());
        $this->setData('attribute_model', $attribute);
        return $this;
    }

    /**
     * Get attribute model associated with filter
     */
    public function getAttributeModel(): ?Mage_Catalog_Model_Resource_Eav_Attribute
    {
        $attribute = $this->getData('attribute_model');
        if (is_null($attribute)) {
            Mage::throwException(Mage::helper('catalog')->__('The attribute model is not defined'));
        }
        return $attribute;
    }

    /**
     * Get filter text label
     */
    public function getName(): ?string
    {
        return $this->getAttributeModel()->getStoreLabel();
    }

    /**
     * Retrieve current store id scope
     */
    public function getStoreId(): int
    {
        $storeId = $this->getData('store_id');
        return $storeId === null ? (int) Mage::app()->getStore()->getId() : (int) $storeId;
    }

    /**
     * Set store id scope
     */
    public function setStoreId(?int $storeId): static
    {
        return $this->setData('store_id', $storeId);
    }

    /**
     * Retrieve Website ID scope
     */
    public function getWebsiteId(): ?int
    {
        $websiteId = $this->_getData('website_id');
        $websiteId ??= Mage::app()->getStore()->getWebsiteId();
        return $websiteId;
    }

    /**
     * Set Website ID scope
     */
    public function setWebsiteId(int $websiteId): static
    {
        return $this->setData('website_id', $websiteId);
    }

    /**
     * Clear current element link text, for example 'Clear Price'
     */
    public function getClearLinkText(): false|string
    {
        return false;
    }
}
