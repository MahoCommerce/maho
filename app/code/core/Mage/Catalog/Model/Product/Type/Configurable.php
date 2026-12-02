<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * Configurable product type implementation
 *
 * This type builds in product attributes and existing simple products
 */
class Mage_Catalog_Model_Product_Type_Configurable extends Mage_Catalog_Model_Product_Type_Abstract
{
    public const string TYPE_CODE = 'configurable';

    /**
     * Cache key for Used Product Attribute Ids
     *
     * @var string
     */
    protected $_usedProductAttributeIds = '_cache_instance_used_product_attribute_ids';

    /**
     * Cache key for Used Product Attributes
     *
     * @var string
     */
    protected $_usedProductAttributes   = '_cache_instance_used_product_attributes';

    /**
     * Cache key for Used Attributes
     *
     * @var string
     */
    protected $_usedAttributes          = '_cache_instance_used_attributes';

    /**
     * Cache key for configurable attributes
     *
     * @var string
     */
    protected $_configurableAttributes  = '_cache_instance_configurable_attributes';

    /**
     * Cache key for Used product ids
     *
     * @var string
     */
    protected $_usedProductIds          = '_cache_instance_product_ids';

    /**
     * Cache key for used products
     *
     * @var string
     */
    protected $_usedProducts            = '_cache_instance_products';

    /**
     * Product is composite
     *
     * @var bool
     */
    #[\Override]
    protected $_isComposite             = true;

    /**
     * Product is configurable
     *
     * @var bool
     */
    #[\Override]
    protected $_canConfigure            = true;

    /**
     * Product attributes to include on the children of configurable products
     */
    public const string XML_PATH_PRODUCT_CONFIGURABLE_CHILD_ATTRIBUTES = 'frontend/product/configurable/child/attributes';

    /**
     * Return relation info about used products
     *
     * @return \Maho\DataObject Object with information data
     */
    #[\Override]
    public function getRelationInfo()
    {
        $info = new \Maho\DataObject();
        $info->setTable('catalog/product_super_link')
            ->setParentFieldName('parent_id')
            ->setChildFieldName('product_id');
        return $info;
    }

    /**
     * Retrieve Required children ids
     * Return grouped array, ex [
     *   group => [ids]
     * ]
     *
     * @param  int $parentId
     * @param  bool $required
     * @return array
     */
    #[\Override]
    public function getChildrenIds($parentId, $required = true)
    {
        return Mage::getResourceSingleton('catalog/product_type_configurable')
            ->getChildrenIds($parentId, $required);
    }

    /**
     * Retrieve parent ids array by required child
     *
     * @param  int|array $childId
     * @return array
     */
    #[\Override]
    public function getParentIdsByChild($childId)
    {
        return Mage::getResourceSingleton('catalog/product_type_configurable')
            ->getParentIdsByChild($childId);
    }

    /**
     * Retrieve product type attributes
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return array
     */
    #[\Override]
    public function getEditableAttributes($product = null)
    {
        if (!$this->getProduct($product)->hasData($this->cacheKeyEditableAttributes)) {
            $editableAttributes = parent::getEditableAttributes($product);
            foreach ($editableAttributes as $index => $attribute) {
                if ($this->getUsedProductAttributeIds($product)
                    && in_array($attribute->getAttributeId(), $this->getUsedProductAttributeIds($product))
                ) {
                    unset($editableAttributes[$index]);
                }
            }
            $this->getProduct($product)->setData($this->cacheKeyEditableAttributes, $editableAttributes);
        }
        return $this->getProduct($product)->getData($this->cacheKeyEditableAttributes);
    }

    /**
     * Checkin attribute availability for create superproduct
     *
     * @return  bool
     */
    public function canUseAttribute(Mage_Eav_Model_Entity_Attribute $attribute)
    {
        return $attribute->getIsGlobal() == Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_GLOBAL
            && $attribute->getIsVisible()
            && $attribute->getIsConfigurable()
            && $attribute->usesSource()
            && $attribute->getIsUserDefined();
    }

    /**
     * Declare attribute identifiers used for assign subproducts
     *
     * @param   array $ids
     * @param   Mage_Catalog_Model_Product $product
     * @return  Mage_Catalog_Model_Product_Type_Configurable
     */
    public function setUsedProductAttributeIds($ids, $product = null)
    {
        $usedProductAttributes  = [];
        $configurableAttributes = [];

        foreach ($ids as $attributeId) {
            $usedProductAttributes[]  = $this->getAttributeById($attributeId);
            $configurableAttributes[] = Mage::getModel('catalog/product_type_configurable_attribute')
                ->setProductAttribute($this->getAttributeById($attributeId));
        }
        $this->getProduct($product)->setData($this->_usedProductAttributes, $usedProductAttributes);
        $this->getProduct($product)->setData($this->_usedProductAttributeIds, $ids);
        $this->getProduct($product)->setData($this->_configurableAttributes, $configurableAttributes);

        return $this;
    }

    /**
     * Retrieve identifiers of used product attributes
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return array
     */
    public function getUsedProductAttributeIds($product = null)
    {
        if (!$this->getProduct($product)->hasData($this->_usedProductAttributeIds)) {
            $usedProductAttributeIds = [];
            foreach ($this->getUsedProductAttributes($product) as $attribute) {
                $usedProductAttributeIds[] = $attribute->getId();
            }
            $this->getProduct($product)->setData($this->_usedProductAttributeIds, $usedProductAttributeIds);
        }
        return $this->getProduct($product)->getData($this->_usedProductAttributeIds);
    }

    /**
     * Retrieve used product attributes
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return Mage_Catalog_Model_Resource_Eav_Attribute[]
     */
    public function getUsedProductAttributes($product = null)
    {
        if (!$this->getProduct($product)->hasData($this->_usedProductAttributes)) {
            $usedProductAttributes = [];
            $usedAttributes        = [];
            foreach ($this->getConfigurableAttributes($product) as $attribute) {
                if (!is_null($attribute->getProductAttribute())) {
                    $id = $attribute->getProductAttribute()->getId();
                    $usedProductAttributes[$id] = $attribute->getProductAttribute();
                    $usedAttributes[$id]        = $attribute;
                }
            }
            $this->getProduct($product)->setData($this->_usedAttributes, $usedAttributes);
            $this->getProduct($product)->setData($this->_usedProductAttributes, $usedProductAttributes);
        }
        return $this->getProduct($product)->getData($this->_usedProductAttributes);
    }

    /**
     * Retrieve configurable attributes data
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return Mage_Catalog_Model_Product_Type_Configurable_Attribute[]
     */
    public function getConfigurableAttributes($product = null)
    {
        \Maho\Profiler::start('CONFIGURABLE:' . __METHOD__);
        if (!$this->getProduct($product)->hasData($this->_configurableAttributes)) {
            $configurableAttributes = $this->getConfigurableAttributeCollection($product)
                ->orderByPosition()
                ->load();
            $this->getProduct($product)->setData($this->_configurableAttributes, $configurableAttributes);
        }
        \Maho\Profiler::stop('CONFIGURABLE:' . __METHOD__);
        return $this->getProduct($product)->getData($this->_configurableAttributes);
    }

    /**
     * Retrieve Configurable Attributes as array
     *
     * @param Mage_Catalog_Model_Product $product
     * @return array
     */
    public function getConfigurableAttributesAsArray($product = null)
    {
        $res = [];
        foreach ($this->getConfigurableAttributes($product) as $attribute) {
            $productAttribute = $attribute->getProductAttribute();
            if (!$productAttribute) {
                continue;
            }
            $res[] = [
                'id'             => $attribute->getId(),
                'label'          => $attribute->getLabel(),
                'use_default'    => $attribute->getUseDefault(),
                'position'       => $attribute->getPosition(),
                'values'         => $attribute->getPrices() ?: [],
                'attribute_id'   => $productAttribute->getId(),
                'attribute_code' => $productAttribute->getAttributeCode(),
                'frontend_label' => $productAttribute->getFrontend()->getLabel(),
                'store_label'    => $productAttribute->getStoreLabel(),
            ];
        }
        return $res;
    }

    /**
     * Retrieve configurable attribute collection
     *
     * @param Mage_Catalog_Model_Product $product
     * @return Mage_Catalog_Model_Resource_Product_Type_Configurable_Attribute_Collection
     */
    public function getConfigurableAttributeCollection($product = null)
    {
        return Mage::getResourceModel('catalog/product_type_configurable_attribute_collection')
            ->setProductFilter($this->getProduct($product));
    }

    /**
     * Retrieve subproducts identifiers
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return array
     */
    public function getUsedProductIds($product = null)
    {
        if (!$this->getProduct($product)->hasData($this->_usedProductIds)) {
            $usedProductIds = [];
            foreach ($this->getUsedProducts(null, $product) as $usedProduct) {
                $usedProductIds[] = $usedProduct->getId();
            }
            $this->getProduct($product)->setData($this->_usedProductIds, $usedProductIds);
        }
        return $this->getProduct($product)->getData($this->_usedProductIds);
    }

    /**
     * Retrieve array of "subproducts"
     *
     * @param  array|null $requiredAttributeIds
     * @param  Mage_Catalog_Model_Product $product
     * @return Mage_Catalog_Model_Product[]
     */
    public function getUsedProducts($requiredAttributeIds = null, $product = null)
    {
        \Maho\Profiler::start('CONFIGURABLE:' . __METHOD__);
        if (!$this->getProduct($product)->hasData($this->_usedProducts)) {
            if (is_null($requiredAttributeIds)
                && is_null($this->getProduct($product)->getData($this->_configurableAttributes))
            ) {
                // If used products load before attributes, we will load attributes.
                $this->getConfigurableAttributes($product);
                // After attributes loading products loaded too.
                \Maho\Profiler::stop('CONFIGURABLE:' . __METHOD__);
                return $this->getProduct($product)->getData($this->_usedProducts);
            }

            $usedProducts = [];
            $collection = $this->getUsedProductCollection($product)
                ->addFilterByRequiredOptions();

            // Provides a mechanism for attaching additional attributes to the children of configurable products
            // Will primarily have affect on the configurable product view page
            $childAttributes = Mage::getConfig()->getNode(self::XML_PATH_PRODUCT_CONFIGURABLE_CHILD_ATTRIBUTES);

            if ($childAttributes) {
                $childAttributes = $childAttributes->asArray();
                $childAttributes = array_keys($childAttributes);

                $collection->addAttributeToSelect($childAttributes);
            }

            if (is_array($requiredAttributeIds)) {
                foreach ($requiredAttributeIds as $attributeId) {
                    $attribute = $this->getAttributeById($attributeId, $product);
                    if (!is_null($attribute)) {
                        $collection->addAttributeToFilter($attribute->getAttributeCode(), ['notnull' => 1]);
                    }
                }
            }

            foreach ($collection as $item) {
                $usedProducts[] = $item;
            }

            $this->getProduct($product)->setData($this->_usedProducts, $usedProducts);
        }
        \Maho\Profiler::stop('CONFIGURABLE:' . __METHOD__);
        return $this->getProduct($product)->getData($this->_usedProducts);
    }

    /**
     * Retrieve related products collection
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return Mage_Catalog_Model_Resource_Product_Type_Configurable_Product_Collection
     */
    public function getUsedProductCollection($product = null)
    {
        $collection = Mage::getResourceModel('catalog/product_type_configurable_product_collection')
            ->setFlag('require_stock_items', true)
            ->setFlag('product_children', true)
            ->setProductFilter($this->getProduct($product));
        if (!is_null($this->getStoreFilter($product))) {
            $collection->addStoreFilter($this->getStoreFilter($product));
        }

        return $collection;
    }

    /**
     * Check what the save adds: each new super attribute must be in the attribute set of the product and pass
     * canUseAttribute(), and each new child must exist and have an allowed type.
     *
     * @throws Mage_Core_Exception_Input
     */
    protected function _validateNewAttributesAndChildren(Mage_Catalog_Model_Product $product): void
    {
        $errors = new Mage_Core_Exception_Input();
        if ($product->getCanSaveConfigurableAttributes()) {
            foreach ((array) $product->getConfigurableAttributesData() as $attributeData) {
                if (!empty($attributeData['id']) || !isset($attributeData['attribute_id'])) {
                    continue;
                }
                $attribute = $this->getAttributeById($attributeData['attribute_id'], $product);
                if (!$attribute) {
                    $errors->addError('super_attributes', Mage::helper('catalog')->__(
                        'Attribute %s is not in the attribute set of the product.',
                        $attributeData['attribute_id'],
                    ));
                } elseif (!$attribute instanceof Mage_Eav_Model_Entity_Attribute || !$this->canUseAttribute($attribute)) {
                    $errors->addError('super_attributes', Mage::helper('catalog')->__(
                        'Attribute "%s" cannot be used for a configurable product: it must have the global scope, a list of options and "Use To Create Configurable Product".',
                        $attribute->getAttributeCode(),
                    ));
                }
            }
        }
        $errors->throwIfErrors();

        $data = $product->getConfigurableProductsData();
        if (is_array($data)) {
            $existing = $product->getId() ? ($this->getChildrenIds($product->getId(), false)[0] ?? []) : [];
            $this->_validateChildProducts(
                array_values(array_diff(array_map(intval(...), array_keys($data)), array_map(intval(...), $existing))),
                array_keys((array) Mage::getConfig()->getNode(Mage_Catalog_Helper_Product_Configuration::XML_PATH_CONFIGURABLE_ALLOWED_TYPES)?->asArray()),
                'child_product_ids',
                (int) $product->getAttributeSetId(),
            );
        }
    }

    /**
     * Before save process
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return $this
     */
    #[\Override]
    public function beforeSave($product = null)
    {
        parent::beforeSave($product);
        $this->_validateNewAttributesAndChildren($this->getProduct($product));

        $this->getProduct($product)->canAffectOptions(false);

        if ($this->getProduct($product)->getCanSaveConfigurableAttributes()) {
            $this->getProduct($product)->canAffectOptions(true);
            $data = $this->getProduct($product)->getConfigurableAttributesData();
            if (!empty($data)) {
                foreach ($data as $attribute) {
                    if (!empty($attribute['values'])) {
                        $this->getProduct($product)->setTypeHasOptions();
                        $this->getProduct($product)->setTypeHasRequiredOptions();
                        break;
                    }
                }
            }
        }
        foreach ($this->getConfigurableAttributes($product) as $attribute) {
            if ($attribute->getProductAttribute()) {
                $this->getProduct($product)->setData($attribute->getProductAttribute()->getAttributeCode());
            }
        }

        return $this;
    }

    /**
     * Save configurable product depended data
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return $this
     */
    #[\Override]
    public function save($product = null)
    {
        parent::save($product);

        /**
         * Save Attributes Information
         */
        if ($data = $this->getProduct($product)->getConfigurableAttributesData()) {
            foreach ($data as $attributeData) {
                $id = $attributeData['id'] ?? null;
                Mage::getModel('catalog/product_type_configurable_attribute')
                   ->setData($attributeData)
                   ->setId($id)
                   ->setStoreId($this->getProduct($product)->getStoreId())
                   ->setProductId($this->getProduct($product)->getId())
                   ->save();
            }
        }

        /**
         * Save product relations
         */
        $data = $this->getProduct($product)->getConfigurableProductsData();
        if (is_array($data)) {
            $productIds = array_keys($data);
            Mage::getResourceModel('catalog/product_type_configurable')
                ->saveProducts($this->getProduct($product), $productIds);
        }
        return $this;
    }

    /**
     * Check is product available for sale
     *
     * @param Mage_Catalog_Model_Product $product
     * @return bool
     */
    #[\Override]
    public function isSalable($product = null)
    {
        $salable = parent::isSalable($product);

        if ($salable !== false) {
            $salable = false;
            if (!is_null($product)) {
                $this->setStoreFilter($product->getStoreId(), $product);
            }
            foreach ($this->getUsedProducts(null, $product) as $child) {
                if ($child->isSalable()) {
                    $salable = true;
                    break;
                }
            }
        }

        return $salable;
    }

    /**
     * Check whether the product is available for sale
     * is alias to isSalable for compatibility
     *
     * @param Mage_Catalog_Model_Product $product
     * @return bool
     */
    public function getIsSalable($product = null)
    {
        return $this->isSalable($product);
    }

    /**
     * Retrieve used product by attribute values
     *  $attrbutesInfo = [
     *      $attributeId => $attributeValue
     *  ]
     *
     * @param  array $attributesInfo
     * @param  Mage_Catalog_Model_Product $product
     * @return Mage_Catalog_Model_Product|null
     */
    public function getProductByAttributes($attributesInfo, $product = null)
    {
        if (is_array($attributesInfo) && !empty($attributesInfo)) {
            foreach ($attributesInfo as $attributeId => $attributeValue) {
                $attributeValue = $this->_normalizeOptionId($attributeValue);
                if ($attributeValue === null) {
                    return null;
                }
                $attributesInfo[$attributeId] = $attributeValue;
            }

            $productCollection = $this->getUsedProductCollection($product)->addAttributeToSelect('name');
            foreach ($attributesInfo as $attributeId => $attributeValue) {
                $productCollection->addAttributeToFilter($attributeId, $attributeValue);
            }
            /** @var Mage_Catalog_Model_Product $productObject */
            $productObject = $productCollection->getFirstItem();
            if ($productObject->getId()) {
                return $productObject;
            }

            foreach ($this->getUsedProducts(null, $product) as $productObject) {
                $checkRes = true;
                foreach ($attributesInfo as $attributeId => $attributeValue) {
                    $code = $this->getAttributeById($attributeId, $product)->getAttributeCode();
                    if ($this->_normalizeOptionId($productObject->getData($code)) !== $attributeValue) {
                        $checkRes = false;
                    }
                }
                if ($checkRes) {
                    return $productObject;
                }
            }
        }
        return null;
    }

    /**
     * Retrieve Selected Attributes info
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return array
     */
    public function getSelectedAttributesInfo($product = null)
    {
        $attributes = [];
        \Maho\Profiler::start('CONFIGURABLE:' . __METHOD__);
        if ($this->getProduct($product)->getCustomOption('attributes')) {
            $data = $this->getSelectedAttributeValues($product);
            $this->getUsedProductAttributeIds($product);

            $usedAttributes = $this->getProduct($product)->getData($this->_usedAttributes);

            foreach ($data as $attributeId => $attributeValue) {
                if (isset($usedAttributes[$attributeId])) {
                    /** @var Mage_Catalog_Model_Product_Type_Configurable_Attribute $attribute */
                    $attribute = $usedAttributes[$attributeId];
                    $label = $attribute->getLabel();
                    $value = $attribute->getProductAttribute();
                    if ($value->getSourceModel()) {
                        $value = $value->getSource()->getOptionText($attributeValue);
                    } else {
                        $value = '';
                    }

                    $attributes[] = ['label' => $label, 'value' => $value];
                }
            }
        }
        \Maho\Profiler::stop('CONFIGURABLE:' . __METHOD__);
        return $attributes;
    }

    /**
     * Return the selected option ID of each configurable attribute, from the "attributes" custom option.
     *
     * The cart stored any posted value before the buy request was validated. A value that is not
     * a plain option ID is replaced by the value of the child product in the cart.
     *
     * @param Mage_Catalog_Model_Product|null $product
     * @return array<int|string, int|null> attribute ID => option ID
     */
    public function getSelectedAttributeValues($product = null): array
    {
        $product = $this->getProduct($product);
        $attributesOption = $product->getCustomOption('attributes');
        if ($attributesOption === null) {
            return [];
        }

        $data = Mage::helper('core/string')->unserialize((string) $attributesOption->getValue());
        if (!is_array($data)) {
            return [];
        }

        $values = [];
        foreach ($data as $attributeId => $attributeValue) {
            $values[$attributeId] = $this->_normalizeOptionId($attributeValue)
                ?? $this->_getChildAttributeValue($attributeId, $product);
        }

        return $values;
    }

    /**
     * Return the option ID of a configurable attribute on the child product in the cart.
     */
    protected function _getChildAttributeValue(int|string $attributeId, Mage_Catalog_Model_Product $product): ?int
    {
        $child = $product->getCustomOption('simple_product')?->getProduct();
        if (!$child instanceof Mage_Catalog_Model_Product || (int) $child->getId() <= 0) {
            return null;
        }

        foreach ($this->getConfigurableAttributes($product) as $attributeItem) {
            if ((string) $attributeItem->getData('attribute_id') !== (string) $attributeId) {
                continue;
            }

            $code = $attributeItem->getProductAttribute()->getAttributeCode();
            $value = $child->hasData($code)
                ? $child->getData($code)
                : $child->getResource()->getAttributeRawValue((int) $child->getId(), $code, $product->getStoreId());

            return $this->_normalizeOptionId($value);
        }

        return null;
    }

    /**
     * Return the super_attribute values of a buy request for the configurable attributes of the product.
     *
     * Each value must be a plain option ID. MySQL reads '4x' as 4 in an integer column, so a malformed
     * value selects a child while the price lookup in PHP finds no surcharge for it. In strict mode, a
     * malformed value returns null. In lite mode (wishlist), the attribute is not selected.
     *
     * @return array<int|string, int>|null
     */
    protected function _normalizeSuperAttributes(mixed $attributes, Mage_Catalog_Model_Product $product, string $processMode): ?array
    {
        if (!is_array($attributes)) {
            return [];
        }

        $isStrict = $this->_isStrictProcessMode($processMode);
        $normalized = [];
        foreach ($this->getConfigurableAttributes($product) as $attributeItem) {
            $attrId = $attributeItem->getData('attribute_id');
            if (empty($attributes[$attrId])) {
                continue;
            }

            $value = $this->_normalizeOptionId($attributes[$attrId]);
            if ($value === null) {
                if ($isStrict) {
                    return null;
                }
                continue;
            }

            $normalized[$attrId] = $value;
        }

        return $normalized;
    }

    /**
     * Return an option ID as an integer, or null when it is not a plain positive integer.
     */
    protected function _normalizeOptionId(mixed $value): ?int
    {
        if (is_string($value) && $value !== '' && ctype_digit($value)) {
            $value = (int) $value;
        }

        return is_int($value) && $value > 0 ? $value : null;
    }

    /**
     * Prepare product and its configuration to be added to some products list.
     * Perform standard preparation process and then add Configurable specific options.
     *
     * @return list<Mage_Catalog_Model_Product>|string The products to add, or an error message
     */
    #[\Override]
    protected function _prepareProduct(\Maho\DataObject $buyRequest, ?Mage_Catalog_Model_Product $product, string $processMode): array|string
    {
        $attributes = $buyRequest->getSuperAttribute();
        if ($attributes || !$this->_isStrictProcessMode($processMode)) {
            $product = $this->getProduct($product);
            $attributes = $this->_normalizeSuperAttributes($attributes, $product, $processMode);
            if ($attributes === null) {
                return $this->getSpecifyOptionMessage();
            }

            $result = parent::_prepareProduct($buyRequest, $product, $processMode);
            if (is_array($result)) {
                /**
                 * $attributes = [$attributeId=>$attributeValue]
                 */
                $subProduct = true;
                if ($this->_isStrictProcessMode($processMode)) {
                    foreach ($this->getConfigurableAttributes($product) as $attributeItem) {
                        $attrId = $attributeItem->getData('attribute_id');
                        if (!isset($attributes[$attrId]) || empty($attributes[$attrId])) {
                            $subProduct = null;
                            break;
                        }
                    }
                }
                if ($subProduct) {
                    $subProduct = $this->getProductByAttributes($attributes, $product);
                }
                if ($subProduct) {
                    foreach ($this->getConfigurableAttributes($product) as $attributeItem) {
                        $attrId = $attributeItem->getData('attribute_id');
                        $childValue = $this->_normalizeOptionId(
                            $subProduct->getData($attributeItem->getProductAttribute()->getAttributeCode()),
                        );
                        if (isset($attributes[$attrId]) && $childValue !== null) {
                            $attributes[$attrId] = $childValue;
                        }
                    }

                    // Strings, as the posted values were, so that the option matches the option of an item already in the cart
                    $product->addCustomOption('attributes', Mage::helper('core')->jsonEncode(array_map(strval(...), $attributes)));
                    $product->addCustomOption('product_qty_' . $subProduct->getId(), '1', $subProduct);
                    $product->addCustomOption('simple_product', (string) $subProduct->getId(), $subProduct);
                    $_result = $subProduct->getTypeInstance(true)->_prepareProduct(
                        $buyRequest,
                        $subProduct,
                        $processMode,
                    );
                    if (is_string($_result)) {
                        return $_result;
                    }
                    if (!isset($_result[0])) {
                        return Mage::helper('checkout')->__('Cannot add the item to shopping cart');
                    }
                    /**
                     * Adding parent product custom options to child product
                     * to be sure that it will be unique as its parent
                     */
                    if ($optionIds = $product->getCustomOption('option_ids')) {
                        $optionIds = explode(',', $optionIds->getValue());
                        foreach ($optionIds as $optionId) {
                            if ($option = $product->getCustomOption('option_' . $optionId)) {
                                $_result[0]->addCustomOption('option_' . $optionId, $option->getValue());
                            }
                        }
                    }
                    $_result[0]->setParentProductId($product->getId())
                        // add custom option to simple product for protection of process
                        //when we add simple product separately
                        ->addCustomOption('parent_product_id', (string) $product->getId());
                    if ($this->_isStrictProcessMode($processMode)) {
                        $_result[0]->setCartQty(1);
                    }
                    $result[] = $_result[0];
                    return $result;
                }

                if (!$this->_isStrictProcessMode($processMode)) {
                    return $result;
                }
            }
        }

        return $this->getSpecifyOptionMessage();
    }

    /**
     * Check if product can be bought
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return $this
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function checkProductBuyState($product = null)
    {
        parent::checkProductBuyState($product);
        $product = $this->getProduct($product);
        $option = $product->getCustomOption('info_buyRequest');
        if ($option instanceof Mage_Sales_Model_Quote_Item_Option) {
            $buyRequest = new \Maho\DataObject(
                Mage::helper('core/string')->unserialize($option->getValue()),
            );
            $attributes = $buyRequest->getSuperAttribute();
            if (is_array($attributes)) {
                foreach ($attributes as $key => $val) {
                    if (empty($val)) {
                        unset($attributes[$key]);
                    }
                }
            }
            if (empty($attributes)) {
                Mage::throwException($this->getSpecifyOptionMessage());
            }
        }
        return $this;
    }

    /**
     * Retrieve message for specify option(s)
     *
     * @return string
     */
    #[\Override]
    public function getSpecifyOptionMessage()
    {
        return Mage::helper('catalog')->__('Please specify the product\'s option(s).');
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
        $options = parent::getOrderOptions($product);
        $options['attributes_info'] = $this->getSelectedAttributesInfo($product);
        $simpleOption = $this->getProduct($product)->getCustomOption('simple_product');
        if ($simpleOption) {
            $options['simple_name'] = $simpleOption->getProduct()->getName();
            $options['simple_sku']  = $simpleOption->getProduct()->getSku();
        }

        $options['product_calculations'] = self::CALCULATE_PARENT;
        $options['shipment_type'] = self::SHIPMENT_TOGETHER;

        return $options;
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
        if (!$productOption = $this->getProduct($product)->getCustomOption('simple_product')) {
            return parent::isVirtual($product);
        }

        if ($optionProduct = $productOption->getProduct()) {
            return $optionProduct->isVirtual();
        }

        return parent::isVirtual($product);
    }

    /**
     * Return true if product has options
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return bool
     */
    #[\Override]
    public function hasOptions($product = null)
    {
        if ($this->getProduct($product)->getOptions()) {
            return true;
        }

        $attributes = $this->getConfigurableAttributes($product);
        if (count($attributes)) {
            foreach ($attributes as $attribute) {
                if ($attribute->getData('prices')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Return product weight based on simple product
     * weight or configurable product weight
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return float
     */
    #[\Override]
    public function getWeight($product = null)
    {
        if ($this->getProduct($product)->hasCustomOptions()
            && ($simpleProductOption = $this->getProduct($product)->getCustomOption('simple_product'))
        ) {
            $simpleProduct = $simpleProductOption->getProduct();
            if ($simpleProduct) {
                return $simpleProduct->getWeight();
            }
        }

        return $this->getProduct($product)->getData('weight');
    }

    /**
     * Implementation of product specify logic of which product needs to be assigned to option.
     * For example if product which was added to option already removed from catalog.
     *
     * @param  Mage_Catalog_Model_Product|null $optionProduct
     * @param  Mage_Sales_Model_Quote_Item_Option $option
     * @param  Mage_Catalog_Model_Product|null $product
     * @return $this
     */
    #[\Override]
    public function assignProductToOption($optionProduct, $option, $product = null)
    {
        if ($optionProduct) {
            $option->setProduct($optionProduct);
        } else {
            $option->getItem()->setHasConfigurationUnavailableError();
        }
        return $this;
    }

    /**
     * Retrieve products divided into groups required to purchase
     * At least one product in each group has to be purchased
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return array
     */
    #[\Override]
    public function getProductsToPurchaseByReqGroups($product = null)
    {
        $product = $this->getProduct($product);
        return [$this->getUsedProducts(null, $product)];
    }

    /**
     * Get sku of product
     *
     * @param  Mage_Catalog_Model_Product $product
     * @return string
     */
    #[\Override]
    public function getSku($product = null)
    {
        /** @var Mage_Sales_Model_Quote_Item_Option $simpleOption */
        $simpleOption = $this->getProduct($product)->getCustomOption('simple_product');
        if ($simpleOption) {
            $optionProduct = $simpleOption->getProduct();
            $simpleSku = null;
            if ($optionProduct) {
                $simpleSku =  $simpleOption->getProduct()->getSku();
            }
            $sku = parent::getOptionSku($product, $simpleSku);
        } else {
            $sku = parent::getSku($product);
        }

        return $sku;
    }

    /**
     * Prepare selected options for configurable product
     *
     * @param  Mage_Catalog_Model_Product $product
     * @param \Maho\DataObject $buyRequest
     * @return array
     */
    #[\Override]
    public function processBuyRequest($product, $buyRequest)
    {
        $superAttribute = $buyRequest->getSuperAttribute();
        // Keep only values that are non-zero when cast to int
        $superAttribute = (is_array($superAttribute)) ? array_filter($superAttribute, fn(mixed $o) => (int) $o !== 0) : [];

        return ['super_attribute' => $superAttribute];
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

    /**
     * Prepare and retrieve options values with product data
     *
     * @param Mage_Catalog_Model_Product $product
     * @return array
     */
    public function getConfigurableOptions($product)
    {
        return Mage::getResourceSingleton('catalog/product_type_configurable')
            ->getConfigurableOptions($product, $this->getUsedProductAttributes($product));
    }
}
