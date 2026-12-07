<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

/**
 * A value is a text, a list of texts for a multiline or multiselect attribute, or an upload of $_FILES for a file
 * attribute: the keys name, type, tmp_name, error and size, and the key delete when the form removes the file.
 * extractValue() returns false when the request does not hold the field. A caller that passes the data of a model,
 * such as the cart service with a quote address, passes the types of the database: an int, a float or a bool.
 *
 * @phpstan-type InputValue string|int|float|bool|array<int|string, scalar|null>|null
 * @phpstan-type OutputValue string|int|float|false|array<int|string, int|string>|null
 */
abstract class Mage_Eav_Model_Attribute_Data_Abstract
{
    /**
     * Attribute instance
     */
    protected ?Mage_Eav_Model_Attribute $_attribite = null;

    /**
     * Entity instance
     */
    protected ?Mage_Core_Model_Abstract $_entity = null;

    /**
     * Request Scope name
     */
    protected ?string $_requestScope = null;

    /**
     * Scope visibility flag
     */
    protected bool $_requestScopeOnly    = true;

    /**
     * Is AJAX request flag
     */
    protected bool $_isAjax              = false;

    /**
     * Array of full extracted data
     * Needed for depends attributes
     *
     * @var array<string, mixed>
     */
    protected array $_extractedData       = [];

    /**
     * Mage_Core_Model_Locale FORMAT
     */
    protected ?string $_dateFilterFormat = null;

    public function setAttribute(Mage_Eav_Model_Attribute $attribute): static
    {
        $this->_attribite = $attribute;
        return $this;
    }

    /**
     * Return Attribute instance
     *
     * @throws Mage_Core_Exception
     * @return Mage_Eav_Model_Attribute
     */
    public function getAttribute(): ?Mage_Eav_Model_Attribute
    {
        if (!$this->_attribite) {
            Mage::throwException(Mage::helper('eav')->__('Attribute object is undefined'));
        }
        return $this->_attribite;
    }

    /**
     * Set Request scope
     *
     * @param string $scope
     * @return $this
     */
    public function setRequestScope(?string $scope): static
    {
        $this->_requestScope = $scope;
        return $this;
    }

    /**
     * Set scope visibility
     * Search value only in scope or search value in scope and global
     *
     * @return $this
     */
    public function setRequestScopeOnly(bool $flag): static
    {
        $this->_requestScopeOnly = (bool) $flag;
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
        return $this;
    }

    /**
     * Returns entity instance
     */
    public function getEntity(): Mage_Core_Model_Abstract
    {
        if (!$this->_entity) {
            Mage::throwException(Mage::helper('eav')->__('Entity object is undefined'));
        }
        return $this->_entity;
    }

    /**
     * Set array of full extracted data
     *
     * @param array<string, mixed> $data The data of the entity, which the conditions of the attributes read
     * @return $this
     */
    public function setExtractedData(array $data): static
    {
        $this->_extractedData = $data;
        return $this;
    }

    /**
     * Return extracted data
     */
    public function getExtractedData(?string $index = null): mixed
    {
        if (!is_null($index)) {
            return $this->_extractedData[$index] ?? null;
        }
        return $this->_extractedData;
    }

    /**
     * Tell whether the form shows the field. The condition of the attribute reads the values that the form sent, and
     * the data of the entity for each field that the form did not send.
     */
    public function isShown(): bool
    {
        $condition = $this->getAttribute()->getDependsOn();
        return $condition === null
            || $this->getAttribute()->isDependencyMet($this->getConditionValues(\Maho\Data\Form\Condition::fields($condition)));
    }

    /**
     * Tell whether the field needs a value: the form shows the field, and the attribute is required or the condition
     * of its getRequiredWhen() is met.
     */
    public function isRequired(): bool
    {
        if (!$this->isShown()) {
            return false;
        }
        $attribute = $this->getAttribute();
        if ($attribute->getIsRequired()) {
            return true;
        }
        $condition = $attribute->getRequiredWhen();
        return $condition !== null
            && $attribute->isRequiredWhenMet($this->getConditionValues(\Maho\Data\Form\Condition::fields($condition)));
    }

    /**
     * Return the values that a condition that reads $fields sees: the values that the form sent, over the data of
     * the entity.
     *
     * @param list<string> $fields
     * @return array<string, mixed>
     */
    protected function getConditionValues(array $fields): array
    {
        $sent = array_filter($this->_extractedData, static fn(mixed $value): bool => $value !== false);
        return $sent + ($this->_entity ? Mage::helper('eav')->getConditionData($this->_entity, $fields) : []);
    }

    /**
     * Apply attribute input filter to value
     *
     * @param string $value
     * @return false|string
     */
    protected function _applyInputFilter(false|string|null $value): false|string|null
    {
        if ($value === false) {
            return false;
        }

        $filter = $this->_getFormFilter();
        if ($filter) {
            $value = $filter->inputFilter($value);
        }

        return $value;
    }

    /**
     * Return Data Form Input/Output Filter
     *
     * @return \Maho\Data\Form\Filter\FilterInterface|false
     */
    protected function _getFormFilter(): false|object
    {
        $filterCode = $this->getAttribute()->getInputFilter();
        if ($filterCode) {
            $filterClass = '\Maho\Data\Form\Filter\\' . ucfirst($filterCode);
            if ($filterCode == 'date') {
                $filter = new $filterClass($this->_dateFilterFormat(), Mage::app()->getLocale()->getLocale());
            } else {
                $filter = new $filterClass();
            }
            return $filter;
        }
        return false;
    }

    /**
     * Get/Set/Reset date filter format
     *
     * @return $this|string
     */
    protected function _dateFilterFormat(false|string|null $format = null): static|string
    {
        if (is_null($format)) {
            $this->_dateFilterFormat ??= Mage_Core_Model_Locale::FORMAT_TYPE_SHORT;
            return Mage::app()->getLocale()->getDateFormat($this->_dateFilterFormat);
        }
        if ($format === false) {
            // reset value
            $this->_dateFilterFormat = null;
            return $this;
        }

        $this->_dateFilterFormat = $format;
        return $this;
    }

    /**
     * Apply attribute output filter to value
     *
     * @param string $value
     */
    protected function _applyOutputFilter(?string $value): ?string
    {
        $filter = $this->_getFormFilter();
        if ($filter) {
            $value = $filter->outputFilter($value);
        }

        return $value;
    }

    /**
     * Validate value by attribute input validation rule
     *
     * @param string $value
     * @return list<string>|true
     */
    protected function _validateInputRule(?string $value): array|true
    {
        // skip validate empty value
        if (empty($value)) {
            return true;
        }

        $label         = $this->getAttribute()->getStoreLabel();
        $validateRules = $this->getAttribute()->getValidateRules();

        if (!empty($validateRules['input_validation'])) {
            $isValid = true;
            $errorMessage = '';

            switch ($validateRules['input_validation']) {
                case 'alphanumeric':
                    $isValid = Mage::helper('core')->isValidRegex($value, '/^[a-zA-Z0-9\s]+$/');
                    $errorMessage = Mage::helper('eav')->__('"%s" has not only alphabetic and digit characters.', $label);
                    break;

                case 'numeric':
                    $isValid = Mage::helper('core')->isValidRegex($value, '/^\d+$/');
                    $errorMessage = Mage::helper('eav')->__('"%s" contains not only digit characters.', $label);
                    break;

                case 'alpha':
                    $isValid = Mage::helper('core')->isValidRegex($value, '/^[a-zA-Z\s]+$/');
                    $errorMessage = Mage::helper('eav')->__('"%s" has not only alphabetic characters.', $label);
                    break;

                case 'email':
                    $isValid = Mage::helper('core')->isValidEmail($value);
                    $errorMessage = Mage::helper('eav')->__('"%s" is not a valid email address.', $label);
                    break;

                case 'url':
                    // First do basic URL parsing check
                    $parsedUrl = parse_url($value);
                    if ($parsedUrl === false || empty($parsedUrl['scheme']) || empty($parsedUrl['host'])) {
                        return [Mage::helper('eav')->__('"%s" is not a valid URL.', $label)];
                    }

                    $isValid = Mage::helper('core')->isValidUrl($value);
                    $errorMessage = Mage::helper('eav')->__('"%s" is not a valid URL.', $label);
                    break;

                case 'date':
                    $isValid = Mage::helper('core')->isValidDate($value);
                    $errorMessage = Mage::helper('eav')->__('"%s" is not a valid date.', $label);

                    // Additional check for specific date format if needed
                    if ($isValid) {
                        $dateFormat = Mage_Core_Model_Locale::DATE_FORMAT;
                        $dateTime = DateTime::createFromFormat($dateFormat, $value);
                        if (!$dateTime || $dateTime->format($dateFormat) !== $value) {
                            return [Mage::helper('eav')->__('"%s" does not fit the entered date format.', $label)];
                        }
                    }
                    break;
            }

            if (!$isValid) {
                return [$errorMessage];
            }
        }
        return true;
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
     * Return Original Attribute value from Request
     */
    protected function _getRequestValue(Mage_Core_Controller_Request_Http $request): mixed
    {
        $attrCode  = $this->getAttribute()->getAttributeCode();
        if ($this->_requestScope) {
            if (str_contains($this->_requestScope, '/')) {
                $params = $request->getParams();
                $parts = explode('/', $this->_requestScope);
                foreach ($parts as $part) {
                    $params = $params[$part] ?? [];
                }
            } else {
                $params = $request->getParam($this->_requestScope);
            }

            $value = $params[$attrCode] ?? false;

            if (!$this->_requestScopeOnly && $value === false) {
                $value = $request->getParam($attrCode, false);
            }
        } else {
            $value = $request->getParam($attrCode, false);
        }
        return $value;
    }

    /**
     * Extract data from request and return value
     *
     * @return InputValue
     */
    abstract public function extractValue(Mage_Core_Controller_Request_Http $request): array|bool|float|int|string|null;

    /**
     * Validate data
     *
     * @param InputValue $value
     * @throws Mage_Core_Exception
     * @return true|list<string>
     */
    abstract public function validateValue(array|bool|float|int|string|null $value): true|array;

    /**
     * Export attribute value to entity model
     *
     * @param InputValue $value
     * @return $this
     */
    abstract public function compactValue(array|bool|float|int|string|null $value): static;

    /**
     * Restore attribute value from SESSION to entity model
     *
     * @param InputValue $value
     * @return $this
     */
    abstract public function restoreValue(array|bool|float|int|string|null $value): static;

    /**
     * Return formatted attribute value from entity model
     *
     * @return OutputValue
     */
    abstract public function outputValue(string $format = Mage_Eav_Model_Attribute_Data::OUTPUT_FORMAT_TEXT): array|false|float|int|string|null;
}
