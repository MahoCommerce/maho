<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Bundle
 */

/**
 * The attributes of one bundle selection in an order item, which _prepareProduct() stores as JSON (older orders
 * hold a PHP serialized array) in the bundle_selection_attributes product option.
 * - price: the price of the selection in the currency of the store
 * - qty: the quantity of the selection in one bundle
 * - option_label: the title of the bundle option
 * - option_id: the ID of the bundle option
 * @phpstan-type SelectionAttributes array<string, string|int|float|null>
 */
class Mage_Bundle_Model_Product_Type extends Mage_Catalog_Model_Product_Type_Abstract
{
    /**
     * Product is composite
     *
     * @var bool
     */
    #[\Override]
    protected $_isComposite = true;

    /**
     * Cache key for Options Collection
     *
     * @var string
     */
    protected $_keyOptionsCollection        = '_cache_instance_options_collection';

    /**
     * Cache key for Selections Collection
     *
     * @var string
     */
    protected $_keySelectionsCollection     = '_cache_instance_selections_collection';

    /**
     * Cache key for used Selections
     *
     * @var string
     */
    protected $_keyUsedSelections           = '_cache_instance_used_selections';

    /**
     * Cache key for used selections ids
     *
     * @var string
     */
    protected $_keyUsedSelectionsIds        = '_cache_instance_used_selections_ids';

    /**
     * Cache key for used options
     *
     * @var string
     */
    protected $_keyUsedOptions              = '_cache_instance_used_options';

    /**
     * Cache key for used options ids
     *
     * @var string
     */
    protected $_keyUsedOptionsIds           = '_cache_instance_used_options_ids';

    /**
     * Product is configurable
     *
     * @var bool
     */
    #[\Override]
    protected $_canConfigure                = true;

    /**
     * Return relation info about used products
     *
     * @return \Maho\DataObject Object with information data
     */
    #[\Override]
    public function getRelationInfo()
    {
        $info = new \Maho\DataObject();
        $info->setTable('bundle/selection')
            ->setParentFieldName('parent_product_id')
            ->setChildFieldName('product_id');
        return $info;
    }

    /**
     * Retrieve Required children ids
     * Return grouped array, ex [
     *   group => [ids]
     * ]
     *
     * @param int $parentId
     * @param bool $required
     * @return array<int, array<int, int>>
     */
    #[\Override]
    public function getChildrenIds($parentId, $required = true): array
    {
        return Mage::getResourceSingleton('bundle/selection')
            ->getChildrenIds($parentId, $required);
    }

    /**
     * @param int|array<int|string> $childId the product ID, or a list of product IDs
     * @return list<int>
     */
    #[\Override]
    public function getParentIdsByChild(int|array $childId): array
    {
        return Mage::getResourceSingleton('bundle/selection')
            ->getParentIdsByChild($childId);
    }

    /**
     * Return product sku based on sku_type attribute
     *
     * @param Mage_Catalog_Model_Product $product
     * @return string
     */
    #[\Override]
    public function getSku($product = null)
    {
        $sku = parent::getSku($product);

        if ($this->getProduct($product)->getData('sku_type')) {
            return $sku;
        }
        $skuParts = [$sku];
        if ($this->getProduct($product)->hasCustomOptions()) {
            $customOption = $this->getProduct($product)->getCustomOption('bundle_selection_ids');
            $selectionIds = Mage::helper('core/string')->unserialize($customOption->getValue());
            if (!empty($selectionIds)) {
                $selections = $this->getSelectionsByIds($selectionIds, $product);
                foreach ($selections->getItems() as $selection) {
                    $skuParts[] = $selection->getSku();
                }
            }
        }
        return implode('-', $skuParts);
    }

    /**
     * Return product weight based on weight_type attribute
     *
     * @param Mage_Catalog_Model_Product $product
     * @return float
     */
    #[\Override]
    public function getWeight($product = null)
    {
        if ($this->getProduct($product)->getData('weight_type')) {
            return $this->getProduct($product)->getData('weight');
        }
        $weight = 0;
        if ($this->getProduct($product)->hasCustomOptions()) {
            $customOption = $this->getProduct($product)->getCustomOption('bundle_selection_ids');
            $selectionIds = Mage::helper('core/string')->unserialize($customOption->getValue());
            $selections = $this->getSelectionsByIds($selectionIds, $product);
            foreach ($selections->getItems() as $selection) {
                $qtyOption = $this->getProduct($product)
                    ->getCustomOption('selection_qty_' . $selection->getSelectionId());
                if ($qtyOption) {
                    $weight += $selection->getWeight() * $qtyOption->getValue();
                } else {
                    $weight += $selection->getWeight();
                }
            }
        }
        return $weight;
    }

    /**
     * Check is virtual product
     *
     * @param Mage_Catalog_Model_Product $product
     * @return bool
     */
    #[\Override]
    public function isVirtual($product = null)
    {
        if ($this->getProduct($product)->hasCustomOptions()) {
            $customOption = $this->getProduct($product)->getCustomOption('bundle_selection_ids');
            $selectionIds = Mage::helper('core/string')->unserialize($customOption->getValue());
            $selections = $this->getSelectionsByIds($selectionIds, $product);
            $virtualCount = 0;
            foreach ($selections->getItems() as $selection) {
                if ($selection->isVirtual()) {
                    $virtualCount++;
                }
            }
            if ($virtualCount == count($selections)) {
                return true;
            }
        }
        return false;
    }

    /**
     * A bundle with a dynamic price takes its price from its children, so it has no custom options.
     *
     * @param Mage_Catalog_Model_Product|null $product
     */
    #[\Override]
    public function allowsCustomOptions($product = null): bool
    {
        $priceType = $this->getProduct($product)->getPriceType();
        return $priceType === null || (int) $priceType !== Mage_Bundle_Model_Product_Price::PRICE_TYPE_DYNAMIC;
    }

    /**
     * Apply the rule of allowsCustomOptions() to the save of $product. A save that changes the price from fixed to
     * dynamic deletes the custom options of the product. Any other save keeps the stored custom options: from the
     * option list that it submits, it takes only the entries that delete an option.
     */
    protected function _refuseCustomOptions(Mage_Catalog_Model_Product $product): void
    {
        $priceTypeBefore = $product->getOrigData('price_type');
        if ($priceTypeBefore !== null && (int) $priceTypeBefore !== Mage_Bundle_Model_Product_Price::PRICE_TYPE_DYNAMIC) {
            $this->_deleteCustomOptions($product);
            return;
        }
        $options = $product->getProductOptions();
        if (is_array($options)) {
            $product->setProductOptions(array_values(array_filter(
                $options,
                static fn(mixed $option): bool => is_array($option) && ($option['is_delete'] ?? '') == '1',
            )));
        }
    }

    /**
     * Give $product an option list that deletes each custom option that it has.
     */
    protected function _deleteCustomOptions(Mage_Catalog_Model_Product $product): void
    {
        $options = [];
        if ($product->getId()) {
            foreach ($product->getProductOptionsCollection() as $option) {
                $options[] = ['option_id' => (string) $option->getId(), 'is_require' => '0', 'is_delete' => '1'];
            }
        }
        $product->setProductOptions($options);
        $product->setCanSaveCustomOptions(true);
    }

    /**
     * Before save type related data
     *
     * @param Mage_Catalog_Model_Product $product
     * @return $this
     */
    #[\Override]
    public function beforeSave($product = null)
    {
        parent::beforeSave($product);
        $product = $this->getProduct($product);

        // If bundle product has dynamic weight, than delete weight attribute
        if (!$product->getData('weight_type') && $product->hasData('weight')) {
            $product->setData('weight', false);
        }

        if ($product->getPriceType() == Mage_Bundle_Model_Product_Price::PRICE_TYPE_DYNAMIC) {
            $product->setData(
                'msrp_enabled',
                Mage_Catalog_Model_Product_Attribute_Source_Msrp_Type_Enabled::MSRP_ENABLE_NO,
            );
            $product->unsetData('msrp');
            $product->unsetData('msrp_display_actual_price_type');
        }

        if (!$this->allowsCustomOptions($product) && !$product->getOptionsReadonly()) {
            $this->_refuseCustomOptions($product);
        }

        $this->_validateBundleData($product);
        $product->canAffectOptions(false);

        if ($product->getCanSaveBundleSelections()) {
            $product->canAffectOptions(true);
            $selections = $product->getBundleSelectionsData();
            if ($selections) {
                $options = $product->getBundleOptionsData();
                if ($options) {
                    foreach ($options as $option) {
                        if (empty($option['delete']) || (int) $option['delete'] != 1) {
                            $product->setTypeHasOptions();
                            if ((int) $option['required'] == 1) {
                                $product->setTypeHasRequiredOptions();
                                break;
                            }
                        }
                    }
                }
            }
        }
        return $this;
    }

    /**
     * Save type related data
     *
     * @param Mage_Catalog_Model_Product $product
     * @return $this
     */
    #[\Override]
    public function save($product = null)
    {
        parent::save($product);

        $product = $this->getProduct($product);
        /** @var Mage_Bundle_Model_Resource_Bundle $resource */
        $resource = Mage::getResourceModel('bundle/bundle');

        $options = $product->getBundleOptionsData();
        if ($options) {
            $product->setIsRelationsChanged();

            // An ID that is not an option or a selection of this bundle makes a new row, so a save never changes another product
            $ownOptionIds = array_map(intval(...), Mage::getResourceModel('bundle/option_collection')
                ->setProductIdFilter($product->getId())
                ->getAllIds());
            /** @var Mage_Bundle_Model_Resource_Selection $selectionResource */
            $selectionResource = Mage::getResourceSingleton('bundle/selection');
            $ownSelectionIds = $selectionResource->getSelectionIds((int) $product->getId());

            foreach ($options as $key => $option) {
                $optionId = (int) ($option['option_id'] ?? 0);
                if (in_array($optionId, $ownOptionIds, true)) {
                    $option['option_id'] = $optionId;
                } else {
                    unset($option['option_id']);
                }

                $optionModel = Mage::getModel('bundle/option')
                    ->setData($option)
                    ->setParentId($product->getId())
                    ->setStoreId($product->getStoreId());

                $optionModel->isDeleted((bool) $option['delete']);
                $optionModel->save();

                $options[$key]['option_id'] = $optionModel->getOptionId();
            }

            $usedProductIds      = [];
            $excludeSelectionIds = [];

            $selections = $product->getBundleSelectionsData();
            if ($selections) {
                foreach ($selections as $index => $group) {
                    foreach ($group as $selection) {
                        $selectionId = (int) ($selection['selection_id'] ?? 0);
                        if (in_array($selectionId, $ownSelectionIds, true)) {
                            $selection['selection_id'] = $selectionId;
                        } else {
                            unset($selection['selection_id']);
                        }

                        $selection['is_default'] ??= 0;

                        $selectionModel = Mage::getModel('bundle/selection')
                            ->setData($selection)
                            ->setOptionId($options[$index]['option_id'])
                            ->setParentProductId($product->getId())
                            ->setData('store_id', $product->getStoreId());

                        $selectionModel->isDeleted((bool) $selection['delete']);
                        $selectionModel->save();

                        $selection['selection_id'] = $selectionModel->getSelectionId();

                        if ($selectionModel->getSelectionId() && !$selectionModel->isDeleted()) {
                            $excludeSelectionIds[] = $selectionModel->getSelectionId();
                            $usedProductIds[] = $selectionModel->getProductId();
                        }
                    }
                }

                $resource->dropAllUnneededSelections($product->getId(), $excludeSelectionIds);
                $resource->saveProductRelations($product->getId(), array_unique($usedProductIds));
            }

            if ($product->getData('price_type') != $product->getOrigData('price_type')) {
                $resource->dropAllQuoteChildItems($product->getId());
            }
        }

        return $this;
    }

    /**
     * Check the options and the selections that the save writes: each option needs a title and a known type,
     * each selection a price of 0 or more and a quantity above 0 (or 0 in a drop-down or a radio option), and
     * each new selection a product of an allowed type.
     *
     * @throws Mage_Core_Exception_Input
     */
    protected function _validateBundleData(Mage_Catalog_Model_Product $product): void
    {
        $options = $product->getBundleOptionsData();
        if (!is_array($options)) {
            return;
        }
        $helper = Mage::helper('bundle');
        $types = array_column(Mage::getSingleton('bundle/source_option_type')->toOptionArray(), 'value');
        $errors = new Mage_Core_Exception_Input();
        foreach ($options as $option) {
            if (!empty($option['delete'])) {
                continue;
            }
            if (trim((string) ($option['title'] ?? '')) === '') {
                $errors->addError('title', $helper->__('title is required'));
            }
            if (!in_array($option['type'] ?? null, $types, true)) {
                $errors->addError('type', $helper->__('Invalid type: %s. Valid: %s', (string) ($option['type'] ?? ''), implode(', ', $types)));
            }
        }

        $newProductIds = [];
        $ownSelectionIds = null;
        foreach ((array) $product->getBundleSelectionsData() as $index => $group) {
            if (!empty($options[$index]['delete'])) {
                continue;
            }
            $multiple = in_array($options[$index]['type'] ?? null, ['checkbox', 'multi'], true);
            foreach ((array) $group as $selection) {
                if (!empty($selection['delete'])) {
                    continue;
                }
                $qty = (float) ($selection['selection_qty'] ?? 0);
                if ($qty < 0 || ($multiple && $qty <= 0)) {
                    $errors->addError('selections', $helper->__('Quantity must be greater than 0'));
                }
                if ((float) ($selection['selection_price_value'] ?? 0) < 0) {
                    $errors->addError('selections', $helper->__('Price must not be negative'));
                }
                // save() inserts a selection whose ID is not one of this bundle, so its product needs the same checks
                $selectionId = (int) ($selection['selection_id'] ?? 0);
                $ownSelectionIds ??= $selectionId ? Mage::getResourceSingleton('bundle/selection')->getSelectionIds((int) $product->getId()) : null;
                if (!$selectionId || !in_array($selectionId, $ownSelectionIds, true)) {
                    $newProductIds[] = (int) ($selection['product_id'] ?? 0);
                }
            }
        }
        $errors->throwIfErrors();
        $this->_validateChildProducts(array_values(array_unique($newProductIds)), Mage::helper('bundle')->getAllowedSelectionTypes(), 'selections');
    }

    /**
     * Retrieve bundle options items
     *
     * @return array<array-key, Mage_Bundle_Model_Option>
     */
    public function getOptions(?Mage_Catalog_Model_Product $product = null): array
    {
        return $this->getOptionsCollection($product)->getItems();
    }

    /**
     * Retrieve bundle options ids
     *
     * @return list<int>
     */
    public function getOptionsIds(?Mage_Catalog_Model_Product $product = null): array
    {
        return array_map(intval(...), $this->getOptionsCollection($product)->getAllIds());
    }

    /**
     * Retrieve bundle option collection
     *
     * @param Mage_Catalog_Model_Product $product
     * @return Mage_Bundle_Model_Resource_Option_Collection
     */
    public function getOptionsCollection($product = null)
    {
        if (!$this->getProduct($product)->hasData($this->_keyOptionsCollection)) {
            $optionsCollection = Mage::getModel('bundle/option')->getResourceCollection()
                ->setProductIdFilter($this->getProduct($product)->getId())
                ->setPositionOrder();

            $storeId = $this->getStoreFilter($product);
            if ($storeId instanceof Mage_Core_Model_Store) {
                $storeId = $storeId->getId();
            }

            $optionsCollection->joinValues($storeId);
            $this->getProduct($product)->setData($this->_keyOptionsCollection, $optionsCollection);
        }
        return $this->getProduct($product)->getData($this->_keyOptionsCollection);
    }

    /**
     * Retrieve bundle selections collection based on used options
     *
     * @param array<int> $optionIds the bundle option IDs
     */
    public function getSelectionsCollection(array $optionIds, ?Mage_Catalog_Model_Product $product = null): Mage_Bundle_Model_Resource_Selection_Collection
    {
        $key = $this->_keySelectionsCollection . implode('_', $optionIds);
        if (!$this->getProduct($product)->hasData($key)) {
            $storeId = $this->getProduct($product)->getStoreId();
            $selectionsCollection = Mage::getResourceModel('bundle/selection_collection')
                ->addAttributeToSelect(Mage::getSingleton('catalog/config')->getProductAttributes())
                ->addAttributeToSelect('tax_class_id') //used for calculation item taxes in Bundle with Dynamic Price
                ->setFlag('require_stock_items', true)
                ->setFlag('product_children', true)
                ->setPositionOrder()
                ->addStoreFilter($this->getStoreFilter($product))
                ->setStoreId($storeId)
                ->addFilterByRequiredOptions()
                ->setOptionIdsFilter($optionIds);

            if (!Mage::helper('catalog')->isPriceGlobal() && $storeId) {
                $websiteId = Mage::app()->getStore($storeId)->getWebsiteId();
                $selectionsCollection->joinPrices($websiteId);
            }

            $this->getProduct($product)->setData($key, $selectionsCollection);
        }
        return $this->getProduct($product)->getData($key);
    }

    /**
     * Method is needed for specific actions to change given quote options values
     * according current product type logic
     * Example: the cataloginventory validation of decimal qty can change qty to int,
     * so need to change quote item qty option value too.
     *
     * @param array<int, Mage_Sales_Model_Quote_Item_Option> $options
     */
    #[\Override]
    public function updateQtyOption(array $options, \Maho\DataObject $option, float $value, ?Mage_Catalog_Model_Product $product = null): static
    {
        $optionProduct      = $option->getProduct();
        $optionUpdateFlag   = $option->getHasQtyOptionUpdate();

        $selections = $this->getSelectionsCollection($this->getOptionsIds($product), $product);

        foreach ($selections as $selection) {
            if ($selection->getProductId() == $optionProduct->getId()) {
                foreach ($options as &$option) {
                    if ($option->getCode() == 'selection_qty_' . $selection->getSelectionId()) {
                        if ($optionUpdateFlag) {
                            $option->setValue((string) (int) $option->getValue());
                        } else {
                            $option->setValue((string) $value);
                        }
                    }
                }
            }
        }

        return $this;
    }

    /**
     * Prepare Quote Item Quantity
     *
     * @param mixed $qty
     * @param Mage_Catalog_Model_Product|null $product
     * @return float
     */
    #[\Override]
    public function prepareQuoteItemQty($qty, $product = null)
    {
        return (int) $qty;
    }

    /**
     * Checking if we can sale this bundle
     *
     * @param Mage_Catalog_Model_Product $product
     */
    #[\Override]
    public function isSalable($product = null): bool
    {
        $salable = parent::isSalable($product);
        if (!is_null($salable)) {
            return $salable;
        }

        $optionCollection = $this->getOptionsCollection($product);

        if (!count($optionCollection->getItems())) {
            return false;
        }

        $requiredOptionIds = [];

        foreach ($optionCollection->getItems() as $option) {
            if ($option->getRequired()) {
                $requiredOptionIds[$option->getId()] = 0;
            }
        }

        $selectionCollection = $this->getSelectionsCollection($this->getOptionsIds($product), $product);

        if (!count($selectionCollection->getItems())) {
            return false;
        }
        $salableSelectionCount = 0;
        foreach ($selectionCollection as $selection) {
            if ($selection->isSalable()) {
                $requiredOptionIds[$selection->getOptionId()] = 1;
                $salableSelectionCount++;
            }
        }

        return (array_sum($requiredOptionIds) == count($requiredOptionIds) && $salableSelectionCount);
    }

    /**
     * Prepare product and its configuration to be added to some products list.
     * Perform standard preparation process and then prepare of bundle selections options.
     *
     * @return list<Mage_Catalog_Model_Product>|string The products to add, or an error message
     */
    #[\Override]
    protected function _prepareProduct(\Maho\DataObject $buyRequest, ?Mage_Catalog_Model_Product $product, string $processMode): array|string
    {
        $result = parent::_prepareProduct($buyRequest, $product, $processMode);

        if (is_string($result)) {
            return $result;
        }

        $selections = [];
        $product = $this->getProduct($product);
        $isStrictProcessMode = $this->_isStrictProcessMode($processMode);

        $skipSaleableCheck = Mage::helper('catalog/product')->getSkipSaleableCheck();
        $_appendAllSelections = (bool) $product->getSkipCheckRequiredOption() || $skipSaleableCheck;

        $options = $buyRequest->getBundleOption();
        if (is_array($options)) {
            // Keep only values that are non-zero when cast to int
            $options = array_filter($options, fn(mixed $o) => (int) $o !== 0);
            $qtys = $buyRequest->getBundleOptionQty();
            foreach ($options as $_optionId => $_selections) {
                if (empty($_selections)) {
                    unset($options[$_optionId]);
                }
            }
            $optionIds = array_keys($options);

            if (empty($optionIds) && $isStrictProcessMode) {
                return Mage::helper('bundle')->__('Please select options for product.');
            }

            $product->getTypeInstance(true)->setStoreFilter($product->getStoreId(), $product);
            $optionsCollection = $this->getOptionsCollection($product);
            $selectionIds = [];

            foreach ($options as $selectionId) {
                if (!is_array($selectionId)) {
                    if ($selectionId != '') {
                        $selectionIds[] = (int) $selectionId;
                    }
                } else {
                    foreach ($selectionId as $id) {
                        if ($id != '') {
                            $selectionIds[] = (int) $id;
                        }
                    }
                }
            }
            // If product has not been configured yet then $selections array should be empty
            if (!empty($selectionIds)) {
                $selections = $this->getSelectionsByIds($selectionIds, $product);

                if ($this->hasManySelectionsInSingleChoiceOption(
                    array_map(fn(Mage_Catalog_Model_Product $selection) => $selection->getOptionId(), array_values($selections->getItems())),
                    $optionsCollection,
                )) {
                    return $this->getSpecifyOptionMessage();
                }

                // Check if added selections are still on sale
                foreach ($selections->getItems() as $selection) {
                    if (!$selection->isSalable() && !$skipSaleableCheck) {
                        $selectedOption = $optionsCollection->getItemById($selection->getOptionId());
                        if (is_array($options[$selectedOption->getId()] ?? null) && count($options[$selectedOption->getId()]) > 1) {
                            $moreSelections = true;
                        } else {
                            $moreSelections = false;
                        }
                        if ($selectedOption->getRequired()
                            && (!$selectedOption->isMultiSelection() || !$moreSelections)
                        ) {
                            return Mage::helper('bundle')->__('Selected required options are not available.');
                        }
                    }
                }

                $optionsCollection->appendSelections($selections, false, $_appendAllSelections);

                $selections = $selections->getItems();
            } else {
                $selections = [];
            }

            // The request can post a selection under any option, so the options come from the loaded selections
            $selectedOptionIds = array_values(array_unique(array_map(fn(Mage_Catalog_Model_Product $selection) => (int) $selection->getOptionId(), $selections)));
            if (!$this->getProduct($product)->getSkipCheckRequiredOption() && $isStrictProcessMode) {
                foreach ($optionsCollection->getItems() as $option) {
                    if ($option->getRequired() && !in_array((int) $option->getId(), $selectedOptionIds, true)) {
                        return Mage::helper('bundle')->__('Required options are not selected.');
                    }
                }
            }
            if ($selectedOptionIds !== []) {
                $optionIds = $selectedOptionIds;
            }
        } else {
            $product->setOptionsValidationFail();
            $product->getTypeInstance(true)->setStoreFilter($product->getStoreId(), $product);

            /** @var Mage_Bundle_Model_Product_Type $productType */
            $productType = $product->getTypeInstance(true);

            $optionCollection = $productType->getOptionsCollection($product);

            $optionIds = $productType->getOptionsIds($product);

            $selectionCollection = $productType->getSelectionsCollection(
                $optionIds,
                $product,
            );

            $options = $optionCollection->appendSelections($selectionCollection, false, $_appendAllSelections);

            foreach ($options as $option) {
                $optionSelections = $option->getSelections() ?? [];
                if ($option->getRequired() && count($optionSelections) == 1) {
                    $selections = array_merge($selections, $optionSelections);
                } else {
                    $selections = [];
                    break;
                }
            }
        }
        if (count($selections) > 0 || !$isStrictProcessMode) {
            $uniqueKey = [$product->getId()];
            $selectionIds = [];

            // Shuffle selection array by option position
            usort($selections, $this->shakeSelections(...));

            foreach ($selections as $selection) {
                if ($selection->getSelectionCanChangeQty() && isset($qtys[$selection->getOptionId()])) {
                    $qty = (float) $qtys[$selection->getOptionId()] > 0 ? $qtys[$selection->getOptionId()] : 1;
                } else {
                    $qty = (float) $selection->getSelectionQty() ? $selection->getSelectionQty() : 1;
                }
                $qty = (float) $qty;

                $product->addCustomOption('selection_qty_' . $selection->getSelectionId(), (string) $qty, $selection);
                $selection->addCustomOption('selection_id', (string) $selection->getSelectionId());
                $product->addCustomOption('product_qty_' . $selection->getId(), (string) $qty, $selection);

                /*
                 * Create extra attributes that will be converted to product options in order item
                 * for selection (not for all bundle)
                 */
                $price = Mage::helper('bundle')->getPriceModel($product)->getSelectionFinalTotalPrice($product, $selection, 0, $qty);
                $attributes = [
                    'price'         => Mage::app()->getStore()->convertPrice($price),
                    'qty'           => $qty,
                    'option_label'  => $selection->getOption()->getTitle(),
                    'option_id'     => $selection->getOption()->getId(),
                ];

                $_result = $selection->getTypeInstance(true)->prepareForCart($buyRequest, $selection);
                if (is_string($_result)) {
                    return $_result;
                }

                if (!isset($_result[0])) {
                    return Mage::helper('checkout')->__('Cannot add item to the shopping cart.');
                }

                $result[] = $_result[0]->setParentProductId($product->getId())
                    ->addCustomOption('bundle_option_ids', Mage::helper('core')->jsonEncode(array_map(\intval(...), $optionIds)))
                    ->addCustomOption('bundle_selection_attributes', Mage::helper('core')->jsonEncode($attributes));

                if ($isStrictProcessMode) {
                    $_result[0]->setCartQty($qty);
                }

                $selectionIds[] = $_result[0]->getSelectionId();
                $uniqueKey[] = $_result[0]->getSelectionId();
                $uniqueKey[] = $qty;
            }

            // "unique" key for bundle selection and add it to selections and bundle for selections
            $uniqueKey = implode('_', $uniqueKey);
            foreach ($result as $item) {
                $item->addCustomOption('bundle_identity', $uniqueKey);
            }
            $product->addCustomOption('bundle_option_ids', Mage::helper('core')->jsonEncode(array_map(\intval(...), $optionIds)));
            $product->addCustomOption('bundle_selection_ids', Mage::helper('core')->jsonEncode($selectionIds));

            return $result;
        }

        return $this->getSpecifyOptionMessage();
    }

    /**
     * Retrieve message for specify option(s)
     *
     * @return string
     */
    #[\Override]
    public function getSpecifyOptionMessage()
    {
        return Mage::helper('bundle')->__('Please specify product option(s).');
    }

    /**
     * Return true when a radio or drop-down option of $optionsCollection has more than one selection.
     * $selectionOptionIds holds the option ID of each selection.
     *
     * @param list<int|string> $selectionOptionIds
     */
    protected function hasManySelectionsInSingleChoiceOption(array $selectionOptionIds, Mage_Bundle_Model_Resource_Option_Collection $optionsCollection): bool
    {
        return array_any(array_count_values($selectionOptionIds), fn($count, $optionId) => $count > 1 && !$optionsCollection->getItemById($optionId)?->isMultiSelection());
    }

    /**
     * Retrieve bundle selections collection based on ids
     *
     * @param array<int> $selectionIds
     */
    public function getSelectionsByIds(array $selectionIds, ?Mage_Catalog_Model_Product $product = null): Mage_Bundle_Model_Resource_Selection_Collection
    {
        sort($selectionIds);

        $usedSelections     = $this->getProduct($product)->getData($this->_keyUsedSelections);
        $usedSelectionsIds  = $this->getProduct($product)->getData($this->_keyUsedSelectionsIds);

        if (!$usedSelections || $usedSelectionsIds != $selectionIds) {
            $storeId = $this->getProduct($product)->getStoreId();
            $usedSelections = Mage::getResourceModel('bundle/selection_collection')
                ->addAttributeToSelect('*')
                ->setFlag('require_stock_items', true)
                ->setFlag('product_children', true)
                ->addStoreFilter($this->getStoreFilter($product))
                ->setStoreId($storeId)
                ->setPositionOrder()
                ->addFilterByRequiredOptions()
                ->setSelectionIdsFilter($selectionIds);
            $usedSelections->getSelect()->where('selection.parent_product_id = ?', (int) $this->getProduct($product)->getId());

            if (!Mage::helper('catalog')->isPriceGlobal() && $storeId) {
                $websiteId = Mage::app()->getStore($storeId)->getWebsiteId();
                $usedSelections->joinPrices($websiteId);
            }
            $this->getProduct($product)->setData($this->_keyUsedSelections, $usedSelections);
            $this->getProduct($product)->setData($this->_keyUsedSelectionsIds, $selectionIds);
        }
        return $usedSelections;
    }

    /**
     * Retrieve bundle options collection based on ids
     *
     * @param array<int> $optionIds
     */
    public function getOptionsByIds(array $optionIds, ?Mage_Catalog_Model_Product $product = null): Mage_Bundle_Model_Resource_Option_Collection
    {
        sort($optionIds);

        $usedOptions     = $this->getProduct($product)->getData($this->_keyUsedOptions);
        $usedOptionsIds  = $this->getProduct($product)->getData($this->_keyUsedOptionsIds);

        if (!$usedOptions || $usedOptionsIds != $optionIds) {
            $usedOptions = Mage::getModel('bundle/option')->getResourceCollection()
                ->setProductIdFilter($this->getProduct($product)->getId())
                ->setPositionOrder()
                ->joinValues(Mage::app()->getStore()->getId())
                ->setIdFilter($optionIds);
            $this->getProduct($product)->setData($this->_keyUsedOptions, $usedOptions);
            $this->getProduct($product)->setData($this->_keyUsedOptionsIds, $optionIds);
        }
        return $usedOptions;
    }

    /**
     * Prepare additional options/information for order item which will be
     * created from this product
     *
     * @return array<string, mixed>
     */
    #[\Override]
    public function getOrderOptions(?Mage_Catalog_Model_Product $product = null): array
    {
        $optionArr = parent::getOrderOptions($product);

        $bundleOptions = [];

        $product = $this->getProduct($product);

        if ($product->hasCustomOptions()) {
            $customOption = $product->getCustomOption('bundle_option_ids');
            $optionIds = Mage::helper('core/string')->unserialize($customOption->getValue());
            $options = $this->getOptionsByIds($optionIds, $product);
            $customOption = $product->getCustomOption('bundle_selection_ids');
            $selectionIds = Mage::helper('core/string')->unserialize($customOption->getValue());
            $selections = $this->getSelectionsByIds($selectionIds, $product);
            foreach ($selections->getItems() as $selection) {
                if ($selection->isSalable()) {
                    $selectionQty = $product->getCustomOption('selection_qty_' . $selection->getSelectionId());
                    if ($selectionQty) {
                        $price = Mage::helper('bundle')->getPriceModel($product)->getSelectionFinalTotalPrice(
                            $product,
                            $selection,
                            0,
                            $selectionQty->getValue(),
                        );

                        $option = $options->getItemById($selection->getOptionId());
                        $bundleOptions[$option->getId()] ??= [
                            'option_id' => $option->getId(),
                            'label' => $option->getTitle(),
                            'value' => [],
                        ];

                        $bundleOptions[$option->getId()]['value'][] = [
                            'title' => $selection->getName(),
                            'qty'   => $selectionQty->getValue(),
                            'price' => Mage::app()->getStore()->convertPrice($price),
                        ];
                    }
                }
            }
        }

        $optionArr['bundle_options'] = $bundleOptions;

        /**
         * Product Prices calculations save
         */
        if ($product->getPriceType()) {
            $optionArr['product_calculations'] = self::CALCULATE_PARENT;
        } else {
            $optionArr['product_calculations'] = self::CALCULATE_CHILD;
        }

        $optionArr['shipment_type'] = $product->getShipmentType();

        return $optionArr;
    }

    /**
     * Sort selections method for usort function
     * Sort selections by option position, selection position and selection id
     *
     * @param  Mage_Catalog_Model_Product $a
     * @param  Mage_Catalog_Model_Product $b
     * @return int
     */
    public function shakeSelections($a, $b)
    {
        $aPosition = [
            $a->getOption()->getPosition(),
            $a->getOptionId(),
            $a->getPosition(),
            $a->getSelectionId(),
        ];
        $bPosition = [
            $b->getOption()->getPosition(),
            $b->getOptionId(),
            $b->getPosition(),
            $b->getSelectionId(),
        ];
        return $aPosition <=> $bPosition;
    }

    /**
     * Return true if product has options
     *
     * @param Mage_Catalog_Model_Product $product
     * @return bool
     */
    #[\Override]
    public function hasOptions($product = null)
    {
        $product    = $this->getProduct($product);
        $this->setStoreFilter($product->getStoreId(), $product);
        $collection = $this->getSelectionsCollection($this->getOptionsIds($product), $product);

        if (count($collection) > 0 || $product->getOptions()) {
            return true;
        }

        return false;
    }

    /**
     * Allow for updates of chidren qty's
     *
     * @param Mage_Catalog_Model_Product|null $product
     * @return true
     */
    #[\Override]
    public function getForceChildItemQtyChanges($product = null)
    {
        return true;
    }

    /**
     * Retrieve additional searchable data from type instance
     * Using based on product id and store_id data
     *
     * @param Mage_Catalog_Model_Product $product
     * @return list<string>
     */
    #[\Override]
    public function getSearchableData($product = null): array
    {
        $searchData = parent::getSearchableData($product);
        $product = $this->getProduct($product);

        $optionSearchData = Mage::getSingleton('bundle/option')
            ->getSearchableData($product->getId(), $product->getStoreId());
        if ($optionSearchData) {
            $searchData = array_merge($searchData, $optionSearchData);
        }

        return $searchData;
    }

    /**
     * Check if product can be bought
     *
     * @param Mage_Catalog_Model_Product $product
     * @return $this
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function checkProductBuyState($product = null)
    {
        parent::checkProductBuyState($product);
        $product            = $this->getProduct($product);
        $productOptionIds   = $this->getOptionsIds($product);
        $productSelections  = $this->getSelectionsCollection($productOptionIds, $product);
        $selectionIds       = $product->getCustomOption('bundle_selection_ids');
        $selectionIds       = (array) Mage::helper('core/string')->unserialize($selectionIds->getValue());
        $buyRequest         = $product->getCustomOption('info_buyRequest');
        $buyRequest         = new \Maho\DataObject(
            Mage::helper('core/string')->unserialize($buyRequest->getValue()),
        );
        $bundleOption       = $buyRequest->getBundleOption();

        if (empty($bundleOption) && empty($selectionIds)) {
            Mage::throwException($this->getSpecifyOptionMessage());
        }

        $skipSaleableCheck = Mage::helper('catalog/product')->getSkipSaleableCheck();
        $selectionOptionIds = [];
        foreach ($selectionIds as $selectionId) {
            $selection = $productSelections->getItemById($selectionId);
            if (!$selection || (!$selection->isSalable() && !$skipSaleableCheck)) {
                Mage::throwException(
                    Mage::helper('bundle')->__('Selected required options are not available.'),
                );
            }
            $selectionOptionIds[] = (int) $selection->getOptionId();
        }

        // The item can come from a cart that is older than the checks of _prepareProduct(), so check its selections again
        $product->getTypeInstance(true)->setStoreFilter($product->getStoreId(), $product);
        $optionsCollection = $this->getOptionsCollection($product);
        if ($this->hasManySelectionsInSingleChoiceOption($selectionOptionIds, $optionsCollection)) {
            Mage::throwException($this->getSpecifyOptionMessage());
        }
        foreach ($optionsCollection->getItems() as $option) {
            if ($option->getRequired() && !in_array((int) $option->getId(), $selectionOptionIds, true)) {
                Mage::throwException(
                    Mage::helper('bundle')->__('Required options are not selected.'),
                );
            }
        }

        return $this;
    }

    /**
     * Retrieve products divided into groups required to purchase
     * At least one product in each group has to be purchased
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return list<list<Mage_Catalog_Model_Product>>
     */
    #[\Override]
    public function getProductsToPurchaseByReqGroups($product = null): array
    {
        $product = $this->getProduct($product);
        $groups = [];
        $allProducts = [];
        $hasRequiredOptions = false;
        foreach ($this->getOptions($product) as $option) {
            $groupProducts = [];
            foreach ($this->getSelectionsCollection([(int) $option->getId()], $product) as $childProduct) {
                $groupProducts[] = $childProduct;
                $allProducts[] = $childProduct;
            }
            if ($option->getRequired()) {
                $groups[] = $groupProducts;
                $hasRequiredOptions = true;
            }
        }
        if (!$hasRequiredOptions) {
            $groups = [$allProducts];
        }
        return $groups;
    }

    /**
     * Prepare selected options for bundle product
     *
     * @param  Mage_Catalog_Model_Product $product
     * @param \Maho\DataObject $buyRequest
     * @return array{bundle_option: array<int, mixed>, bundle_option_qty: array<int, mixed>} the selections and the quantities of the buy request by option ID
     */
    #[\Override]
    public function processBuyRequest($product, $buyRequest): array
    {
        $option     = $buyRequest->getBundleOption();
        $optionQty  = $buyRequest->getBundleOptionQty();

        // Keep only values that are non-zero when cast to int/float
        $option     = (is_array($option)) ? array_filter($option, fn(mixed $o) => (int) $o !== 0) : [];
        $optionQty  = (is_array($optionQty)) ? array_filter($optionQty, fn(mixed $o) => (float) $o !== 0.0) : [];

        return [
            'bundle_option'     => $option,
            'bundle_option_qty' => $optionQty,
        ];
    }

    /**
     * Check if product can be configured
     *
     * @param Mage_Catalog_Model_Product $product
     * @return bool
     */
    #[\Override]
    public function canConfigure($product = null)
    {
        return $product instanceof Mage_Catalog_Model_Product
            && $product->isAvailable()
            && parent::canConfigure();
    }

    /**
     * Check if Minimum Advertise Price is enabled at least in one option
     *
     * @param Mage_Catalog_Model_Product $product
     * @param int $visibility
     * @return bool|null
     */
    #[\Override]
    public function isMapEnabledInOptions($product, $visibility = null)
    {
        return null;
    }
}
