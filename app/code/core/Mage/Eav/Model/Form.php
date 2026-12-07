<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

/**
 * @template TAttribute of Mage_Eav_Model_Attribute = Mage_Eav_Model_Attribute
 *
 * @phpstan-import-type InputValue from Mage_Eav_Model_Attribute_Data_Abstract
 * @phpstan-import-type OutputValue from Mage_Eav_Model_Attribute_Data_Abstract
 */
abstract class Mage_Eav_Model_Form
{
    /**
     * Current module pathname
     */
    protected string $_moduleName = '';

    /**
     * Current EAV entity type code
     */
    protected string $_entityTypeCode = '';

    /**
     * Current store instance
     */
    protected ?Mage_Core_Model_Store $_store = null;

    /**
     * Current entity type instance
     */
    protected ?Mage_Eav_Model_Entity_Type $_entityType = null;

    /**
     * Current entity instance
     */
    protected ?Mage_Core_Model_Abstract $_entity = null;

    /**
     * Current form code
     */
    protected ?string $_formCode = null;

    /**
     * Array of form attributes
     *
     * @var array<string, TAttribute>|null
     */
    protected ?array $_attributes = null;

    /**
     * Array of form system attributes
     *
     * @var array<string, TAttribute>|null
     */
    protected ?array $_systemAttributes = null;

    /**
     * Array of form user defined attributes
     *
     * @var array<string, TAttribute>|null
     */
    protected ?array $_userAttributes = null;

    /**
     * Is AJAX request flag
     */
    protected bool $_isAjax          = false;

    /**
     * Whether the invisible form fields need to be filtered/ignored
     */
    protected bool $_ignoreInvisible = true;

    /**
     * Checks correct module choice
     *
     * @throws Mage_Core_Exception
     */
    public function __construct()
    {
        if (empty($this->_moduleName)) {
            Mage::throwException(Mage::helper('eav')->__('Current module pathname is undefined'));
        }
        if (empty($this->_entityTypeCode)) {
            Mage::throwException(Mage::helper('eav')->__('Current module EAV entity is undefined'));
        }
    }

    /**
     * Get EAV Entity Form Attribute Collection
     *
     * @return Mage_Eav_Model_Resource_Form_Attribute_Collection<TAttribute>
     * @throws \RuntimeException
     */
    protected function _getFormAttributeCollection(): Mage_Eav_Model_Resource_Form_Attribute_Collection
    {
        $collection = Mage::getResourceModel($this->_moduleName . '/form_attribute_collection');
        if (!$collection instanceof Mage_Eav_Model_Resource_Form_Attribute_Collection) {
            throw new \RuntimeException('The form attribute collection must extend Mage_Eav_Model_Resource_Form_Attribute_Collection.');
        }
        return $collection;
    }

    /**
     * Set current store
     *
     * @return $this
     */
    public function setStore(Mage_Core_Model_Store|string|int $store): static
    {
        $this->_store = Mage::app()->getStore($store);
        return $this;
    }

    /**
     * Set entity instance
     *
     * @return $this
     */
    public function setEntity(Mage_Core_Model_Abstract $entity): static
    {
        $this->_entity = $entity;
        if ($entity->getEntityTypeId()) {
            $this->setEntityType($entity->getEntityTypeId());
        }
        return $this;
    }

    /**
     * Set entity type instance
     *
     * @param Mage_Eav_Model_Entity_Type|string|int $entityType
     * @return $this
     */
    public function setEntityType(int|Mage_Eav_Model_Entity_Type|string|null $entityType): static
    {
        $this->_entityType = Mage::getSingleton('eav/config')->getEntityType($entityType);
        return $this;
    }

    /**
     * Set form code
     *
     * @return $this
     */
    public function setFormCode(string $formCode): static
    {
        $this->_formCode = $formCode;
        return $this;
    }

    /**
     * Return current store instance
     *
     * @return Mage_Core_Model_Store
     */
    public function getStore(): ?Mage_Core_Model_Store
    {
        $this->_store ??= Mage::app()->getStore();
        return $this->_store;
    }

    /**
     * Return current form code
     *
     * @throws Mage_Core_Exception
     */
    public function getFormCode(): string
    {
        if (empty($this->_formCode)) {
            Mage::throwException(Mage::helper('eav')->__('Form code is not defined'));
        }
        return $this->_formCode;
    }

    /**
     * Return entity type instance
     * Return EAV entity type if entity type is not defined
     *
     * @return Mage_Eav_Model_Entity_Type
     */
    public function getEntityType(): ?Mage_Eav_Model_Entity_Type
    {
        if (is_null($this->_entityType)) {
            $this->setEntityType($this->_entityTypeCode);
        }
        return $this->_entityType;
    }

    /**
     * Return current entity instance
     *
     * @throws Mage_Core_Exception
     */
    public function getEntity(): Mage_Core_Model_Abstract
    {
        if (is_null($this->_entity)) {
            Mage::throwException(Mage::helper('eav')->__('Entity instance is not defined'));
        }
        return $this->_entity;
    }

    /**
     * Return array of form attributes
     *
     * @return array<string, TAttribute>
     */
    public function getAttributes(): array
    {
        if (is_null($this->_attributes)) {
            $collection = $this->_getFormAttributeCollection();

            $collection->setStore($this->getStore())
                ->setEntityType($this->getEntityType())
                ->addFormCodeFilter($this->getFormCode())
                ->setSortOrder();

            $this->_attributes      = [];
            $this->_userAttributes  = [];
            $this->_systemAttributes = [];
            foreach ($collection as $attribute) {
                $this->_attributes[$attribute->getAttributeCode()] = $attribute;
                if ($attribute->getIsUserDefined()) {
                    $this->_userAttributes[$attribute->getAttributeCode()] = $attribute;
                } else {
                    $this->_systemAttributes[$attribute->getAttributeCode()] = $attribute;
                }
            }
        }
        return $this->_attributes;
    }

    /**
     * Return attribute instance by code or false
     *
     * @return TAttribute|false
     */
    public function getAttribute(string $attributeCode): Mage_Eav_Model_Attribute|false
    {
        $attributes = $this->getAttributes();
        return $attributes[$attributeCode] ?? false;
    }

    /**
     * Return array of form user defined attributes
     *
     * @return array<string, TAttribute>
     */
    public function getUserAttributes(): ?array
    {
        if (is_null($this->_userAttributes)) {
            // load attributes
            $this->getAttributes();
        }
        return $this->_userAttributes;
    }

    /**
     * Return array of form system attributes
     *
     * @return array<string, TAttribute>
     */
    public function getSystemAttributes(): ?array
    {
        if (is_null($this->_systemAttributes)) {
            // load attributes
            $this->getAttributes();
        }
        return $this->_systemAttributes;
    }

    /**
     * Return attribute data model by attribute
     */
    protected function _getAttributeDataModel(Mage_Eav_Model_Attribute $attribute): Mage_Eav_Model_Attribute_Data_Abstract
    {
        $dataModel = Mage_Eav_Model_Attribute_Data::factory($attribute, $this->getEntity());
        $dataModel->setIsAjaxRequest($this->getIsAjaxRequest());

        return $dataModel;
    }

    /**
     * Prepare request with data and returns it
     *
     * @param array<string, mixed> $data The request parameters
     */
    public function prepareRequest(array $data): Mage_Core_Controller_Request_Http
    {
        $request = clone Mage::app()->getRequest();
        $request->setParamSources();
        $request->clearParams();
        $request->setParams($data);

        return $request;
    }

    /**
     * Extract data from request and return associative data array
     *
     * @param string $scope the request scope
     * @param bool $scopeOnly search value only in scope or search value in global too
     * @return array<string, InputValue>
     */
    public function extractData(Mage_Core_Controller_Request_Http $request, ?string $scope = null, bool $scopeOnly = true): array
    {
        $data = [];
        foreach ($this->getAttributes() as $attribute) {
            if ($this->_isAttributeOmitted($attribute)) {
                continue;
            }
            $dataModel = $this->_getAttributeDataModel($attribute);
            $dataModel->setRequestScope($scope);
            $dataModel->setRequestScopeOnly($scopeOnly);
            $data[$attribute->getAttributeCode()] = $dataModel->extractValue($request);
        }
        return $data;
    }

    /**
     * Validate data array and return true or array of errors
     *
     * @param array<string, InputValue> $data
     * @return true|list<string>
     */
    public function validateData(array $data): true|array
    {
        $errors = [];
        foreach ($this->getAttributes() as $attribute) {
            if ($this->_isAttributeOmitted($attribute)) {
                continue;
            }
            $dataModel = $this->_getAttributeDataModel($attribute);
            $dataModel->setExtractedData($data);
            $data[$attribute->getAttributeCode()] ??= null;
            $result = $dataModel->validateValue($data[$attribute->getAttributeCode()]);
            if ($result !== true) {
                $errors = array_merge($errors, $result);
            }
        }

        if (count($errors) == 0) {
            return true;
        }

        return $errors;
    }

    /**
     * Compact data array to current entity
     *
     * @param array<string, InputValue> $data
     * @return $this
     */
    public function compactData(array $data): static
    {
        foreach ($this->getAttributes() as $attribute) {
            if ($this->_isAttributeOmitted($attribute)) {
                continue;
            }
            $dataModel = $this->_getAttributeDataModel($attribute);
            $dataModel->setExtractedData($data);
            $data[$attribute->getAttributeCode()] ??= false;
            $dataModel->compactValue($data[$attribute->getAttributeCode()]);
        }

        return $this;
    }

    /**
     * Restore data array from SESSION to current entity
     *
     * @param array<string, InputValue> $data
     * @return $this
     */
    public function restoreData(array $data): static
    {
        foreach ($this->getAttributes() as $attribute) {
            if ($this->_isAttributeOmitted($attribute)) {
                continue;
            }
            $dataModel = $this->_getAttributeDataModel($attribute);
            $dataModel->setExtractedData($data);
            $data[$attribute->getAttributeCode()] ??= false;
            $dataModel->restoreValue($data[$attribute->getAttributeCode()]);
        }
        return $this;
    }

    /**
     * Return array of entity formatted values
     *
     * @return array<string, OutputValue>
     */
    public function outputData(string $format = Mage_Eav_Model_Attribute_Data::OUTPUT_FORMAT_TEXT): array
    {
        $data = [];
        foreach ($this->getAttributes() as $attribute) {
            if ($this->_isAttributeOmitted($attribute)) {
                continue;
            }
            $dataModel = $this->_getAttributeDataModel($attribute);
            $dataModel->setExtractedData($data);
            $data[$attribute->getAttributeCode()] = $dataModel->outputValue($format);
        }
        return $data;
    }

    /**
     * Restore entity original data
     *
     * @return $this
     */
    public function resetEntityData(): static
    {
        foreach ($this->getAttributes() as $attribute) {
            if ($this->_isAttributeOmitted($attribute)) {
                continue;
            }
            $value = $this->getEntity()->getOrigData($attribute->getAttributeCode());
            $this->getEntity()->setData($attribute->getAttributeCode(), $value);
        }
        return $this;
    }

    /**
     * Set is AJAX Request flag
     *
     * @return $this
     */
    public function setIsAjaxRequest(bool $flag = true): static
    {
        $this->_isAjax = (bool) $flag;
        return $this;
    }

    /**
     * Return is AJAX Request
     */
    public function getIsAjaxRequest(): bool
    {
        return $this->_isAjax;
    }

    /**
     * Set default attribute values for new entity
     *
     * @return $this
     */
    public function initDefaultValues(): static
    {
        if (!$this->getEntity()->getId()) {
            foreach ($this->getAttributes() as $attribute) {
                $default = $attribute->getDefaultValue();
                if ($default != '') {
                    $this->getEntity()->setData($attribute->getAttributeCode(), $default);
                }
            }
        }
        return $this;
    }

    /**
     * Combined getter/setter whether to omit invisible attributes during rendering/validation
     *
     * @return ($setValue is null ? bool : $this)
     */
    public function ignoreInvisible(?bool $setValue = null): bool|static
    {
        if ($setValue !== null) {
            $this->_ignoreInvisible = (bool) $setValue;
            return $this;
        }
        return $this->_ignoreInvisible;
    }

    /**
     * Whether the specified attribute needs to skip rendering/validation
     */
    protected function _isAttributeOmitted(Mage_Eav_Model_Attribute $attribute): bool
    {
        if ($this->_ignoreInvisible && !$attribute->getIsVisible()) {
            return true;
        }
        return false;
    }
}
