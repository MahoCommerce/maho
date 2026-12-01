<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_Catalog_Model_Product_Attribute_Api extends Mage_Catalog_Model_Api_Resource
{
    /**
     * The fields that create() and update() take from the input and from additional_fields. The code, the input
     * type, the labels and the scope have their own input. The entity type, the storage and the models come from
     * the server.
     */
    public const array ALLOWED_FIELDS = [
        'apply_to',
        'default_value',
        'frontend_class',
        'is_comparable',
        'is_configurable',
        'is_filterable',
        'is_filterable_in_search',
        'is_filterable_multiple',
        'is_global',
        'is_html_allowed_on_front',
        'is_required',
        'is_searchable',
        'is_unique',
        'is_used_for_price_rules',
        'is_used_for_promo_rules',
        'is_visible',
        'is_visible_in_advanced_search',
        'is_visible_on_front',
        'is_wysiwyg_enabled',
        'note',
        'position',
        'used_for_sort_by',
        'used_in_product_listing',
    ];

    /**
     * Product entity type id
     *
     * @var int
     */
    protected $_entityTypeId;

    public function __construct()
    {
        $this->_storeIdSessionField = 'product_store_id';
        $this->_ignoredAttributeCodes[] = 'type_id';
        $this->_ignoredAttributeTypes[] = 'gallery';
        $this->_ignoredAttributeTypes[] = 'media_image';
        $this->_entityTypeId = Mage::getModel('eav/entity')->setType('catalog_product')->getTypeId();
    }

    /**
     * Retrieve attributes from specified attribute set
     *
     * @param int $setId
     * @return array
     */
    public function items($setId)
    {
        $attributes = Mage::getModel('catalog/product')->getResource()
                ->loadAllAttributes()
                ->getSortedAttributes($setId);
        $result = [];

        foreach ($attributes as $attribute) {
            /** @var Mage_Catalog_Model_Resource_Eav_Attribute $attribute */
            if ((!$attribute->getId() || $attribute->isInSet($setId))
                    && $this->_isAllowedAttribute($attribute)
            ) {
                if (!$attribute->getId() || $attribute->isScopeGlobal()) {
                    $scope = 'global';
                } elseif ($attribute->isScopeWebsite()) {
                    $scope = 'website';
                } else {
                    $scope = 'store';
                }

                $result[] = [
                    'attribute_id' => $attribute->getId(),
                    'code' => $attribute->getAttributeCode(),
                    'type' => $attribute->getFrontendInput(),
                    'required' => $attribute->getIsRequired(),
                    'scope' => $scope,
                ];
            }
        }

        return $result;
    }

    /**
     * Retrieve attribute options
     *
     * @param int $attributeId
     * @param string|int $store
     * @return array
     */
    public function options($attributeId, $store = null)
    {
        $storeId = $this->_getStoreId($store);
        $attribute = Mage::getModel('catalog/product')
                ->setStoreId($storeId)
                ->getResource()
                ->getAttribute($attributeId);

        /** @var Mage_Catalog_Model_Entity_Attribute $attribute */
        if (!$attribute) {
            $this->_fault('not_exists');
        }
        $options = [];
        if ($attribute->usesSource()) {
            $attribute->setStoreId($storeId);
            foreach ($attribute->getSource()->getAllOptions() as $optionId => $optionValue) {
                if (is_array($optionValue)) {
                    $options[] = $optionValue;
                } else {
                    $options[] = [
                        'value' => $optionId,
                        'label' => $optionValue,
                    ];
                }
            }
        }

        return $options;
    }

    /**
     * Retrieve list of possible attribute types
     *
     * @return array
     */
    public function types()
    {
        return Mage::getModel('catalog/product_attribute_source_inputtype')->toOptionArray();
    }

    /**
     * Create new product attribute
     *
     * @param array $data input data
     * @return int
     */
    public function create($data)
    {
        if (!is_array($data) || empty($data['attribute_code']) || (isset($data['frontend_label']) && !is_array($data['frontend_label']))) {
            $this->_fault('invalid_parameters');
        }

        $code = $data['attribute_code'];
        if (!is_string($code) || !preg_match(Mage_Eav_Model_Entity_Attribute::ATTRIBUTE_CODE_PATTERN, $code)) {
            $this->_fault('invalid_code');
        }

        $frontendInput = $data['frontend_input'] ?? null;
        if (!in_array($frontendInput, array_column($this->types(), 'value'), true)) {
            $this->_fault('invalid_frontend_input');
        }

        $this->_prepareDataForSave($data);
        $this->checkFrontendClass($data);

        /** @var Mage_Catalog_Model_Resource_Eav_Attribute $model */
        $model = Mage::getModel('catalog/resource_eav_attribute');
        /** @var Mage_Catalog_Helper_Product $helper */
        $helper = Mage::helper('catalog/product');
        $model->addData($data)
            ->setAttributeCode($code)
            ->setData('frontend_input', $frontendInput)
            ->setData('source_model', $helper->getAttributeSourceModelByInputType($frontendInput))
            ->setData('backend_model', $helper->getAttributeBackendModelByInputType($frontendInput))
            ->setData('backend_type', $model->getBackendTypeByInput($frontendInput))
            ->setData('is_user_defined', 1)
            ->setEntityTypeId($this->_entityTypeId);
        $this->saveAttribute($model);

        return (int) $model->getId();
    }

    /**
     * Update product attribute
     *
     * @param string|int $attribute attribute code or ID
     * @param array $data
     * @return bool
     */
    public function update($attribute, $data)
    {
        $model = $this->_getAttribute($attribute);

        if ($model->getEntityTypeId() != $this->_entityTypeId) {
            $this->_fault('can_not_edit');
        }

        if (!is_array($data)) {
            $this->_fault('invalid_parameters');
        }

        $this->_prepareDataForSave($data);
        $this->checkFrontendClass($data);
        $model->addData($this->removeLockedFields($model, $data));
        $this->saveAttribute($model);
        return true;
    }

    /**
     * Remove attribute
     *
     * @param int|string $attribute attribute ID or code
     * @return true|void
     */
    public function remove($attribute)
    {
        $model = $this->_getAttribute($attribute);

        if ($model->getEntityTypeId() != $this->_entityTypeId) {
            $this->_fault('can_not_delete');
        }

        if (!$model->getIsUserDefined()) {
            $this->_fault('can_not_delete');
        }

        try {
            $model->delete();
            return true;
        } catch (Exception $e) {
            $this->_fault('can_not_delete', $e->getMessage());
        }
    }

    /**
     * Get full information about attribute with list of options
     *
     * @param int|string $attribute attribute ID or code
     * @return array
     */
    public function info($attribute)
    {
        $model = $this->_getAttribute($attribute);

        if ($model->isScopeGlobal()) {
            $scope = 'global';
        } elseif ($model->isScopeWebsite()) {
            $scope = 'website';
        } else {
            $scope = 'store';
        }

        $frontendLabels = [
            [
                'store_id' => 0,
                'label' => $model->getFrontendLabel(),
            ],
        ];
        foreach ($model->getStoreLabels() as $storeId => $label) {
            $frontendLabels[] = [
                'store_id' => $storeId,
                'label' => $label,
            ];
        }

        $result = [
            'attribute_id' => $model->getId(),
            'attribute_code' => $model->getAttributeCode(),
            'frontend_input' => $model->getFrontendInput(),
            'default_value' => $model->getDefaultValue(),
            'is_unique' => $model->getIsUnique(),
            'is_required' => $model->getIsRequired(),
            'apply_to' => $model->getApplyTo(),
            'is_configurable' => $model->getIsConfigurable(),
            'is_searchable' => $model->getIsSearchable(),
            'is_visible_in_advanced_search' => $model->getIsVisibleInAdvancedSearch(),
            'is_comparable' => $model->getIsComparable(),
            'is_used_for_promo_rules' => $model->getIsUsedForPromoRules(),
            'is_visible_on_front' => $model->getIsVisibleOnFront(),
            'used_in_product_listing' => $model->getUsedInProductListing(),
            'frontend_label' => $frontendLabels,
        ];
        if ($model->getFrontendInput() != 'price') {
            $result['scope'] = $scope;
        }

        // set additional fields to different types
        $result['additional_fields'] = match ($model->getFrontendInput()) {
            'text' => [
                'frontend_class' => $model->getFrontendClass(),
                'is_html_allowed_on_front' => $model->getIsHtmlAllowedOnFront(),
                'used_for_sort_by' => $model->getUsedForSortBy(),
            ],
            'textarea' => [
                'is_wysiwyg_enabled' => $model->getIsWysiwygEnabled(),
                'is_html_allowed_on_front' => $model->getIsHtmlAllowedOnFront(),
            ],
            'date', 'boolean' => [
                'used_for_sort_by' => $model->getUsedForSortBy(),
            ],
            'multiselect' => [
                'is_filterable' => $model->getIsFilterable(),
                'is_filterable_in_search' => $model->getIsFilterableInSearch(),
                'position' => $model->getPosition(),
            ],
            'select', 'price' => [
                'is_filterable' => $model->getIsFilterable(),
                'is_filterable_in_search' => $model->getIsFilterableInSearch(),
                'position' => $model->getPosition(),
                'used_for_sort_by' => $model->getUsedForSortBy(),
            ],
            default => [],
        };

        // set options
        $options = $this->options($model->getId());
        // remove empty first element
        if ($model->getFrontendInput() != 'boolean') {
            array_shift($options);
        }

        if (count($options) > 0) {
            $result['options'] = $options;
        }

        return $result;
    }

    /**
     * Add option to select or multiselect attribute
     *
     * @param  int|string $attribute attribute ID or code
     * @param  array $data
     * @return bool
     */
    public function addOption($attribute, $data)
    {
        $model = $this->_getAttribute($attribute);

        if (!$model->usesSource()) {
            $this->_fault('invalid_frontend_input');
        }

        /** @var Mage_Catalog_Helper_Data $helperCatalog */
        $helperCatalog = Mage::helper('catalog');

        $optionLabels = [];
        foreach ($data['label'] as $label) {
            $storeId = $label['store_id'];
            $labelText = $helperCatalog->stripTags($label['value']);
            if (is_array($storeId)) {
                foreach ($storeId as $multiStoreId) {
                    $optionLabels[$multiStoreId] = $labelText;
                }
            } else {
                $optionLabels[$storeId] = $labelText;
            }
        }
        // data in the following format is accepted by the model
        // it simulates parameters of the request made to
        // Mage_Adminhtml_Catalog_Product_AttributeController::saveAction()
        $modelData = [
            'option' => [
                'value' => [
                    'option_1' => $optionLabels,
                ],
                'order' => [
                    'option_1' => (int) $data['order'],
                ],
            ],
        ];
        if ($data['is_default']) {
            $modelData['default'][] = 'option_1';
        }

        $model->addData($modelData);
        try {
            $model->save();
        } catch (Exception $e) {
            $this->_fault('unable_to_add_option', $e->getMessage());
        }

        return true;
    }

    /**
     * Remove option from select or multiselect attribute
     *
     * @param  int|string $attribute attribute ID or code
     * @param  int $optionId option to remove ID
     * @return bool
     */
    public function removeOption($attribute, $optionId)
    {
        $model = $this->_getAttribute($attribute);

        if (!$model->usesSource()) {
            $this->_fault('invalid_frontend_input');
        }

        // data in the following format is accepted by the model
        // it simulates parameters of the request made to
        // Mage_Adminhtml_Catalog_Product_AttributeController::saveAction()
        $modelData = [
            'option' => [
                'value' => [
                    $optionId => [],
                ],
                'delete' => [
                    $optionId => '1',
                ],
            ],
        ];
        $model->addData($modelData);
        try {
            $model->save();
        } catch (Exception $e) {
            $this->_fault('unable_to_remove_option', $e->getMessage());
        }

        return true;
    }

    /**
     * Prepare request input data for saving. $data keeps only the fields of ALLOWED_FIELDS, from the input and
     * from additional_fields, with the scope and the labels in the form of the model.
     *
     * @param array $data input data
     */
    protected function _prepareDataForSave(&$data)
    {
        /** @var Mage_Catalog_Helper_Data $helperCatalog */
        $helperCatalog = Mage::helper('catalog');
        $input = $data;
        $allowed = array_flip(static::ALLOWED_FIELDS);
        $data = array_intersect_key($input, $allowed);

        $data['is_global'] = match ($input['scope'] ?? null) {
            'global' => Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_GLOBAL,
            'website' => Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_WEBSITE,
            default => Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_STORE,
        };
        $data['is_configurable'] ??= 0;
        $data['is_filterable'] ??= 0;
        $data['is_filterable_in_search'] ??= 0;
        $data['apply_to'] ??= [];

        $label = $input['frontend_label'] ?? null;
        if (is_array($label)) {
            $labels = [];
            foreach ($label as $storeLabel) {
                if (is_array($storeLabel) && isset($storeLabel['store_id'], $storeLabel['label'])) {
                    $labels[$storeLabel['store_id']] = $helperCatalog->stripTags((string) $storeLabel['label']);
                }
            }
            $data['frontend_label'] = $labels;
        } elseif (is_scalar($label)) {
            $data['frontend_label'] = $helperCatalog->stripTags((string) $label);
        }

        if (is_array($input['additional_fields'] ?? null)) {
            $data = array_merge($data, array_intersect_key($input['additional_fields'], $allowed));
        }

        if (!empty($data['default_value']) && is_string($data['default_value'])) {
            $data['default_value'] = $helperCatalog->stripTags($data['default_value']);
        }
    }

    /**
     * Fault when $data sets an input validation class that the admin form does not offer. The templates print
     * the class in an HTML class attribute.
     *
     * @param array<string, mixed> $data
     * @throws Mage_Api_Exception
     */
    protected function checkFrontendClass(array $data): void
    {
        $class = $data['frontend_class'] ?? null;
        if ($class === null || $class === '') {
            return;
        }

        $helper = Mage::helper('eav');
        $classes = array_values(array_filter(
            array_column($helper->getFrontendClasses(Mage_Catalog_Model_Product::ENTITY), 'value'),
            boolval(...),
        ));
        if (!in_array($class, $classes, true)) {
            $this->_fault('invalid_parameters', $helper->__('The input validation must be one of: %s', implode(', ', $classes)));
        }
    }

    /**
     * Return $data without the fields that the admin form locks for this attribute.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function removeLockedFields(Mage_Catalog_Model_Resource_Eav_Attribute $model, array $data): array
    {
        $locked = Mage::helper('eav')->getAttributeLockedFields(Mage_Catalog_Model_Product::ENTITY)[$model->getAttributeCode()] ?? [];
        return array_diff_key($data, array_flip($locked));
    }

    /**
     * Save $model and clear the translation cache, which holds the attribute labels.
     *
     * @throws Mage_Api_Exception
     */
    protected function saveAttribute(Mage_Catalog_Model_Resource_Eav_Attribute $model): void
    {
        try {
            $model->save();
            Mage::app()->cleanCache([Mage_Core_Model_Translate::CACHE_TAG]);
        } catch (Exception $e) {
            $this->_fault('unable_to_save', $e->getMessage());
        }
    }

    /**
     * Load model by attribute ID or code
     *
     * @param int|string $attribute
     * @return Mage_Catalog_Model_Resource_Eav_Attribute
     */
    protected function _getAttribute($attribute)
    {
        $model = Mage::getResourceModel('catalog/eav_attribute')
            ->setEntityTypeId($this->_entityTypeId);

        if (is_numeric($attribute)) {
            $model->load((int) $attribute);
        } else {
            $model->load($attribute, 'attribute_code');
        }

        if (!$model->getId()) {
            $this->_fault('not_exists');
        }

        return $model;
    }
}
