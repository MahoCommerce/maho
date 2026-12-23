<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_FeedManager
 */

declare(strict_types=1);

class Maho_FeedManager_Model_Rule_Condition_Product extends Mage_Rule_Model_Condition_Product_Abstract
{
    /**
     * These special attributes are not product attributes, so they have no attribute values to load.
     */
    #[\Override]
    public function collectValidatedAttributes(Mage_Catalog_Model_Resource_Product_Collection $productCollection): static
    {
        switch ($this->getAttribute()) {
            case 'qty':
                // joinField() refuses the same alias twice, and a filter can hold more than one Quantity condition
                if (!$productCollection->hasFlag('feed_qty_joined')) {
                    $productCollection
                        ->joinField(
                            'qty',
                            'cataloginventory/stock_item',
                            'qty',
                            'product_id=entity_id',
                            ['stock_id' => Mage_CatalogInventory_Model_Stock::DEFAULT_STOCK_ID],
                            'left',
                        )
                        ->setFlag('feed_qty_joined', true);
                }
                return $this;
            case 'is_in_stock':
                return $this;
        }

        return parent::collectValidatedAttributes($productCollection);
    }

    /**
     * Validate product attribute value for condition
     */
    #[\Override]
    public function validate(\Maho\DataObject $object): bool
    {
        $attrCode = $this->getAttribute();

        if ($attrCode === 'category_ids') {
            return $this->validateAttribute($object->getCategoryIds());
        }

        if ($attrCode === 'attribute_set_id') {
            return $this->validateAttribute($object->getData($attrCode));
        }

        if ($attrCode === 'type_id') {
            return $this->validateAttribute($object->getData($attrCode));
        }

        // Handle stock attributes specially
        if ($attrCode === 'is_in_stock' || $attrCode === 'qty') {
            return $this->_validateStockAttribute($object);
        }

        $oldAttrValue = $object->hasData($attrCode) ? $object->getData($attrCode) : null;
        $object->setData($attrCode, $this->_getAttributeValue($object));
        $result = $this->_validateProduct($object);
        $this->_restoreOldAttrValue($object, $oldAttrValue);

        return (bool) $result;
    }

    /**
     * Validate stock-related attributes
     */
    protected function _validateStockAttribute(\Maho\DataObject $object): bool
    {
        $attrCode = $this->getAttribute();

        if ($attrCode === 'is_in_stock' && $object instanceof Mage_Catalog_Model_Product) {
            // Without a stock index row, the stock item decides
            $stockItem = $object->getData('is_salable') === null ? $this->_getLoadedStockItem($object) : null;
            return $this->validateAttribute((int) Mage::helper('cataloginventory')->isInStock($object, $stockItem));
        }

        if ($object->hasData($attrCode)) {
            $value = $object->getData($attrCode);
            return $this->validateAttribute($attrCode === 'qty' ? (float) $value : $value);
        }

        $stockItem = $this->_getLoadedStockItem($object);

        if ($attrCode === 'is_in_stock') {
            return $this->validateAttribute((int) $stockItem->getIsInStock());
        }

        if ($attrCode === 'qty') {
            return $this->validateAttribute((float) $stockItem->getQty());
        }

        return false;
    }

    /**
     * A product collection sets a stock item without an ID, which holds the stock status only.
     */
    protected function _getLoadedStockItem(\Maho\DataObject $object): Mage_CatalogInventory_Model_Stock_Item
    {
        $stockItem = $object->getStockItem();
        return $stockItem?->getId()
            ? $stockItem
            : Mage::getModel('cataloginventory/stock_item')->loadByProduct((int) $object->getId());
    }

    protected function _validateProduct(\Maho\DataObject $object): bool
    {
        return Mage_Rule_Model_Condition_Abstract::validate($object);
    }

    /**
     * Restore old attribute value
     */
    protected function _restoreOldAttrValue(\Maho\DataObject $object, mixed $oldAttrValue): void
    {
        $attrCode = $this->getAttribute();
        if (is_null($oldAttrValue)) {
            $object->unsetData($attrCode);
        } else {
            $object->setData($attrCode, $oldAttrValue);
        }
    }

    protected function _getAttributeValue(\Maho\DataObject $object): mixed
    {
        $attrCode = $this->getAttribute();
        $storeId = $object->getStoreId();
        $defaultStoreId = Mage_Core_Model_App::ADMIN_STORE_ID;
        $productValues = $this->_entityAttributeValues[$object->getId()] ?? [];
        $defaultValue = $productValues[$defaultStoreId] ?? $object->getData($attrCode);
        $value = $productValues[$storeId] ?? $defaultValue;

        $value = $this->_prepareDatetimeValue($value, $object);
        $value = $this->_prepareMultiselectValue($value, $object);

        return $value;
    }

    /**
     * Prepare datetime attribute value
     */
    protected function _prepareDatetimeValue(mixed $value, \Maho\DataObject $object): mixed
    {
        $attribute = $object->getResource()->getAttribute($this->getAttribute());
        if ($attribute && $attribute->getBackendType() === 'datetime') {
            if (!$value) {
                return null;
            }
            // A date condition holds 'Y-m-d' text, so compare the day of the product as text too
            $value = $this->getInputType() === 'date' ? substr((string) $value, 0, 10) : strtotime($value);
        }
        return $value;
    }

    /**
     * Prepare multiselect attribute value
     */
    protected function _prepareMultiselectValue(mixed $value, \Maho\DataObject $object): mixed
    {
        $attribute = $object->getResource()->getAttribute($this->getAttribute());
        if ($attribute && $attribute->getFrontendInput() === 'multiselect') {
            $value = strlen((string) $value) ? explode(',', (string) $value) : [];
        }
        return $value;
    }

    /**
     * Load attribute options with additional feed-specific attributes
     */
    #[\Override]
    public function loadAttributeOptions(): static
    {
        $productAttributes = Mage::getResourceModel('catalog/product_attribute_collection')
            ->addVisibleFilter()
            ->setOrder('frontend_label', 'ASC');

        $attributes = [];

        // Add category_ids as special attribute
        $attributes['category_ids'] = Mage::helper('feedmanager')->__('Category');

        // Add product type
        $attributes['type_id'] = Mage::helper('feedmanager')->__('Product Type');

        // Add attribute set
        $attributes['attribute_set_id'] = Mage::helper('feedmanager')->__('Attribute Set');

        // Add stock attributes
        $attributes['is_in_stock'] = Mage::helper('feedmanager')->__('Stock Availability');
        $attributes['qty'] = Mage::helper('feedmanager')->__('Quantity');

        foreach ($productAttributes as $attribute) {
            $label = $attribute->getFrontendLabel();
            if ($label) {
                $attributes[$attribute->getAttributeCode()] = $label;
            }
        }

        asort($attributes);
        $this->setAttributeOption($attributes);

        return $this;
    }

    /**
     * Add is_empty / is_not_empty operators for matching null / missing / blank EAV values.
     *
     * @return array<string, string>
     */
    #[\Override]
    public function getDefaultOperatorOptions(): array
    {
        if ($this->_defaultOperatorOptions === null) {
            $this->_defaultOperatorOptions = parent::getDefaultOperatorOptions();
            $this->_defaultOperatorOptions['is_empty'] = static::$translate
                ? Mage::helper('rule')->__('is empty')
                : 'is empty';
            $this->_defaultOperatorOptions['is_not_empty'] = static::$translate
                ? Mage::helper('rule')->__('is not empty')
                : 'is not empty';
        }
        return $this->_defaultOperatorOptions;
    }

    /**
     * Expose is_empty / is_not_empty on every input type — parent map otherwise hides them on select/boolean.
     */
    #[\Override]
    public function loadOperatorOptions(): static
    {
        parent::loadOperatorOptions();
        $map = $this->getOperatorByInputType();
        if (is_array($map)) {
            foreach ($map as $type => $operators) {
                if (!in_array('is_empty', $operators, true)) {
                    $map[$type][] = 'is_empty';
                    $map[$type][] = 'is_not_empty';
                }
            }
            $this->setOperatorByInputType($map);
        }
        return $this;
    }

    /**
     * Treat null, empty string, and empty array as "empty". Numeric 0 is
     * NOT considered empty because for many attributes (price, qty, sort
     * order) zero is a legitimate value the merchant may want to match
     * with `equals 0` rather than `is empty`.
     */
    #[\Override]
    public function validateAttribute(mixed $validatedValue): bool
    {
        $operator = $this->getOperatorForValidate();

        if ($operator === 'is_empty' || $operator === 'is_not_empty') {
            $isEmpty = $validatedValue === null
                || $validatedValue === ''
                || (is_array($validatedValue) && count($validatedValue) === 0);
            return $operator === 'is_empty' ? $isEmpty : !$isEmpty;
        }

        return parent::validateAttribute($validatedValue);
    }

    /**
     * Get input type for attribute
     */
    #[\Override]
    public function getInputType(): string
    {
        switch ($this->getAttribute()) {
            case 'category_ids':
                return 'multiselect';
            case 'type_id':
            case 'attribute_set_id':
            case 'is_in_stock':
                return 'select';
            case 'qty':
                return 'numeric';
        }

        $attribute = $this->getAttributeObject();
        if ($attribute) {
            switch ($attribute->getFrontendInput()) {
                case 'select':
                case 'boolean':
                    return 'select';
                case 'multiselect':
                    return 'multiselect';
                case 'date':
                    return 'date';
                case 'price':
                case 'weight':
                    return 'numeric';
            }
        }

        return 'string';
    }

    #[\Override]
    public function getValueElementType(): string
    {
        switch ($this->getAttribute()) {
            case 'category_ids':
                return 'multiselect';
            case 'type_id':
            case 'attribute_set_id':
            case 'is_in_stock':
                return 'select';
        }

        $attribute = $this->getAttributeObject();
        if ($attribute) {
            switch ($attribute->getFrontendInput()) {
                case 'select':
                case 'boolean':
                    return 'select';
                case 'multiselect':
                    return 'multiselect';
                case 'date':
                    return 'date';
            }
        }

        return 'text';
    }

    /**
     * @return list<array{value: int|string, label: string}>
     */
    #[\Override]
    public function getValueSelectOptions(): array
    {
        if (!$this->hasData('value_select_options')) {
            $options = match ($this->getAttribute()) {
                'category_ids' => $this->_getCategoryOptions(),
                'type_id' => $this->_getProductTypeOptions(),
                'attribute_set_id' => $this->_getAttributeSetOptions(),
                'is_in_stock' => [
                    ['value' => 1, 'label' => Mage::helper('feedmanager')->__('In Stock')],
                    ['value' => 0, 'label' => Mage::helper('feedmanager')->__('Out of Stock')],
                ],
                default => parent::getValueSelectOptions(),
            };
            $this->setData('value_select_options', $options);
        }
        return $this->getData('value_select_options') ?? [];
    }

    /**
     * @return list<array{value: int|string, label: string}>
     */
    protected function _getCategoryOptions(): array
    {
        $options = [];
        $collection = Mage::getModel('catalog/category')
            ->getCollection()
            ->addAttributeToSelect('name')
            ->addAttributeToSort('path', 'asc')
            ->addIsActiveFilter();

        foreach ($collection as $category) {
            if ($category->getId() == 1) {
                continue;
            }
            $level = $category->getLevel();
            $prefix = str_repeat('— ', max(0, $level - 1));
            $options[] = [
                'value' => $category->getId(),
                'label' => $prefix . $category->getName(),
            ];
        }

        return $options;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    protected function _getProductTypeOptions(): array
    {
        $options = [];
        foreach (Mage::getSingleton('catalog/product_type')->getOptionArray() as $value => $label) {
            $options[] = ['value' => $value, 'label' => $label];
        }
        return $options;
    }

    /**
     * @return list<array{value: int|string, label: string}>
     */
    protected function _getAttributeSetOptions(): array
    {
        $entityTypeId = Mage::getModel('eav/entity')
            ->setType(Mage_Catalog_Model_Product::ENTITY)
            ->getTypeId();

        $options = [];
        $collection = Mage::getResourceModel('eav/entity_attribute_set_collection')
            ->setEntityTypeFilter($entityTypeId);

        foreach ($collection as $attributeSet) {
            $options[] = [
                'value' => $attributeSet->getId(),
                'label' => $attributeSet->getAttributeSetName(),
            ];
        }

        return $options;
    }

    /**
     * Get explicit apply for category_ids
     */
    #[\Override]
    public function getExplicitApply(): bool
    {
        return $this->getAttribute() === 'category_ids';
    }
}
