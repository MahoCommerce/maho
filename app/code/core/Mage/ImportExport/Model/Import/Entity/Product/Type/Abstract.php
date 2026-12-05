<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

/**
 * @phpstan-import-type SourceRow from Mage_ImportExport_Model_Import_Adapter_Abstract
 * @phpstan-type ProductAttributeParams array{id: int, code: string, for_configurable: ?bool, is_global: ?int, is_required: ?bool, is_unique: ?bool, frontend_label: array<int|string, string>|string|null, is_static: bool, apply_to: list<string>, type: string, default_value: ?string, options: array<int|string, int|string>}
 */
abstract class Mage_ImportExport_Model_Import_Entity_Product_Type_Abstract
{
    /**
     * Product type attribute sets and attributes parameters.
     *
     * [attr_set_name_1] => [
     *     [attr_code_1] => [
     *         'options' => [],
     *         'type' => 'text', 'price', 'textarea', 'select', etc.
     *         'id' => ..
     *     ],
     *     ...
     * ],
     * ...
     *
     * @var array<string, array<string, ProductAttributeParams>>
     */
    protected array $_attributes = [];

    /**
     * Attributes' codes which will be allowed anyway, independently from its visibility property.
     *
     * @var list<string>
     */
    protected $_forcedAttributesCodes = [];

    /**
     * Attributes with index (not label) value.
     *
     * @var list<string>
     */
    protected $_indexValueAttributes = [];

    /**
     * Validation failure message template definitions
     *
     * @var array<string, string>
     */
    protected $_messageTemplates = [];

    /**
     * Column names that holds values with particular meaning.
     *
     * @var list<string>
     */
    protected $_particularAttributes = [];

    /**
     * Product entity object.
     *
     * @var Mage_ImportExport_Model_Import_Entity_Product
     */
    protected $_entityModel;

    /**
     * Product type (simple, configurable, etc.).
     *
     * @var string
     */
    protected $_type;

    /**
     * Object constructor.
     *
     * @param array{0: Mage_ImportExport_Model_Import_Entity_Product, 1: string, attributes?: array<string, array<string, ProductAttributeParams>>} $params
     * @throws Exception
     */
    final public function __construct(array $params)
    {
        if ($this->isSuitable()) {
            if (!isset($params[0]) || !isset($params[1])
                || !is_object($params[0]) || !($params[0] instanceof Mage_ImportExport_Model_Import_Entity_Product)
            ) {
                Mage::throwException(Mage::helper('importexport')->__('Invalid parameters'));
            }
            $this->_entityModel = $params[0];
            $this->_type        = $params[1];

            foreach ($this->_messageTemplates as $errorCode => $message) {
                $this->_entityModel->addMessageTemplate($errorCode, $message);
            }

            if (isset($params['attributes'])) {
                $this->_attributes = $params['attributes'];
            } else {
                $this->_initAttributes();
            }
        }
    }

    /**
     * Add attribute parameters to appropriate attribute set.
     *
     * @param string $attrSetName Name of attribute set.
     * @param ProductAttributeParams $attrParams Refined attribute parameters.
     */
    protected function _addAttributeParams(string $attrSetName, array $attrParams): static
    {
        if (!$attrParams['apply_to'] || in_array($this->_type, $attrParams['apply_to'])) {
            $this->_attributes[$attrSetName][$attrParams['code']] = $attrParams;
        }
        return $this;
    }

    /**
     * Return product attributes for its attribute set specified in row data.
     *
     * @param SourceRow $rowData
     * @return array<string, ProductAttributeParams>
     */
    protected function _getProductAttributes(array $rowData): array
    {
        return $this->_attributes[$rowData[Mage_ImportExport_Model_Import_Entity_Product::COL_ATTR_SET]];
    }

    /**
     * Initialize attributes parameters for all attributes' sets.
     */
    protected function _initAttributes(): static
    {
        // temporary storage for attributes' parameters to avoid double querying inside the loop
        $attributesCache = [];

        foreach (Mage::getResourceModel('eav/entity_attribute_set_collection')
                ->setEntityTypeFilter($this->_entityModel->getEntityTypeId()) as $attributeSet
        ) {
            foreach (Mage::getResourceModel('catalog/product_attribute_collection')
                ->setAttributeSetFilter($attributeSet->getId()) as $attribute
            ) {
                $attributeCode = $attribute->getAttributeCode();
                $attributeId   = (int) $attribute->getId();

                if ($attribute->getIsVisible() || in_array($attributeCode, $this->_forcedAttributesCodes)) {
                    $attributesCache[$attributeId] ??= [
                        'id'               => $attributeId,
                        'code'             => $attributeCode,
                        'for_configurable' => $attribute->getIsConfigurable(),
                        'is_global'        => $attribute->getIsGlobal(),
                        'is_required'      => $attribute->getIsRequired(),
                        'is_unique'        => $attribute->getIsUnique(),
                        'frontend_label'   => $attribute->getFrontendLabel(),
                        'is_static'        => $attribute->isStatic(),
                        'apply_to'         => $attribute->getApplyTo(),
                        'type'             => Mage_ImportExport_Model_Import::getAttributeType($attribute),
                        'default_value'    => strlen($attribute->getDefaultValue() ?? '')
                                              ? $attribute->getDefaultValue() : null,
                        'options'          => $this->_entityModel
                                                  ->getAttributeOptions($attribute, $this->_indexValueAttributes),
                    ];
                    $this->_addAttributeParams($attributeSet->getAttributeSetName(), $attributesCache[$attributeId]);
                }
            }
        }
        return $this;
    }

    /**
     * Have we check attribute for is_required? Used as last chance to disable this type of check.
     *
     * @param string $attrCode
     * @return bool
     */
    protected function _isAttributeRequiredCheckNeeded($attrCode)
    {
        return true;
    }

    /**
     * Validate particular attributes columns.
     *
     * @param SourceRow $rowData
     */
    protected function _isParticularAttributesValid(array $rowData, int $rowNum): bool
    {
        return true;
    }

    /**
     * Check price correction value validity (signed integer or float with or without percentage sign).
     *
     * @param string $value
     * @return int
     */
    protected function _isPriceCorr($value)
    {
        return preg_match('/^-?\d+\.?\d*%?$/', $value);
    }

    /**
     * Particular attribute names getter.
     *
     * @return list<string>
     */
    public function getParticularAttributes(): array
    {
        return $this->_particularAttributes;
    }

    /**
     * Validate row attributes. Pass VALID row data ONLY as argument.
     *
     * @param SourceRow $rowData
     * @param bool $isNewProduct OPTIONAL.
     */
    public function isRowValid(array $rowData, int $rowNum, bool $isNewProduct = true): bool
    {
        $error    = false;
        $rowScope = $this->_entityModel->getRowScope($rowData);

        if (Mage_ImportExport_Model_Import_Entity_Product::SCOPE_NULL != $rowScope) {
            foreach ($this->_getProductAttributes($rowData) as $attrCode => $attrParams) {
                // check value for non-empty in the case of required attribute?
                if (isset($rowData[$attrCode]) && strlen($rowData[$attrCode])) {
                    $error |= !$this->_entityModel->isAttributeValid($attrCode, $attrParams, $rowData, $rowNum);
                } elseif ($this->_isAttributeRequiredCheckNeeded($attrCode)
                    && $attrParams['is_required']
                ) {
                    // For the default scope - if this is a new product or
                    // for an old product, if the imported doc has the column present for the attrCode
                    if (Mage_ImportExport_Model_Import_Entity_Product::SCOPE_DEFAULT == $rowScope
                            && ($isNewProduct || array_key_exists($attrCode, $rowData))
                    ) {
                        $this->_entityModel->addRowError(
                            Mage_ImportExport_Model_Import_Entity_Product::ERROR_VALUE_IS_REQUIRED,
                            $rowNum,
                            $attrCode,
                        );
                        $error = true;
                    }
                }
            }
        }
        $error |= !$this->_isParticularAttributesValid($rowData, $rowNum);

        return !$error;
    }

    /**
     * Additional check for model availability. If method returns FALSE - model is not suitable for data processing.
     *
     * @return bool
     */
    public function isSuitable()
    {
        return true;
    }

    /**
     * Prepare attributes values for save: remove non-existent, remove empty values, remove static.
     *
     * @param SourceRow $rowData
     * @return array<string, scalar|null>
     */
    public function prepareAttributesForSave(array $rowData, bool $withDefaultValue = true): array
    {
        $resultAttrs = [];

        foreach ($this->_getProductAttributes($rowData) as $attrCode => $attrParams) {
            if (!$attrParams['is_static']) {
                if (isset($rowData[$attrCode]) && strlen($rowData[$attrCode])) {
                    $resultAttrs[$attrCode] = match ($attrParams['type']) {
                        'select' => $attrParams['options'][strtolower($rowData[$attrCode])],
                        'multiselect' => implode(',', Mage_ImportExport_Model_Import_Entity_Abstract::multiselectOptionIds($attrParams['options'], $rowData[$attrCode]) ?? []),
                        default => $rowData[$attrCode],
                    };
                } elseif ($withDefaultValue && $attrParams['default_value'] !== null) {
                    $resultAttrs[$attrCode] = $attrParams['default_value'];
                }
            }
        }
        return $resultAttrs;
    }

    /**
     * Save product type specific data.
     *
     * @return Mage_ImportExport_Model_Import_Entity_Product_Type_Abstract
     */
    public function saveData()
    {
        return $this;
    }
}
