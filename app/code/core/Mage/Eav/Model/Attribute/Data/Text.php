<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

/**
 * @phpstan-import-type InputValue from Mage_Eav_Model_Attribute_Data_Abstract
 * @phpstan-import-type OutputValue from Mage_Eav_Model_Attribute_Data_Abstract
 */
class Mage_Eav_Model_Attribute_Data_Text extends Mage_Eav_Model_Attribute_Data_Abstract
{
    /**
     * Extract data from request and return value
     *
     * @return InputValue
     */
    #[\Override]
    public function extractValue(Mage_Core_Controller_Request_Http $request): array|bool|float|int|string|null
    {
        $value = $this->_getRequestValue($request);
        return $this->_applyInputFilter(is_int($value) || is_float($value) ? (string) $value : $value);
    }

    /**
     * Validate data
     * Return true or array of errors
     *
     * @param InputValue $value
     * @return true|list<string>
     */
    #[\Override]
    public function validateValue(array|string|int|float|bool|null $value): true|array
    {
        $errors     = [];
        $attribute  = $this->getAttribute();
        $label      = Mage::helper('eav')->__($attribute->getStoreLabel());

        if ($value === false) {
            // try to load original value and validate it
            $value = $this->getEntity()->getDataUsingMethod($attribute->getAttributeCode());
        }

        if (is_array($value)) {
            return [Mage::helper('eav')->__('The value of attribute "%s" contains invalid data.', $label)];
        }

        if ($this->isRequired() && (string) $value === '') {
            $errors[] = Mage::helper('eav')->__('"%s" is a required value.', $label);
        }

        if (!$errors && !$this->isRequired() && empty($value)) {
            return true;
        }

        // validate length
        $length = Mage::helper('core/string')->strlen(trim((string) $value));

        $validateRules = $attribute->getValidateRules();
        if (!empty($validateRules['min_text_length']) && $length < $validateRules['min_text_length']) {
            $v = $validateRules['min_text_length'];
            $errors[] = Mage::helper('eav')->__('"%s" length must be equal or greater than %s characters.', $label, $v);
        }
        if (!empty($validateRules['max_text_length']) && $length > $validateRules['max_text_length']) {
            $v = $validateRules['max_text_length'];
            $errors[] = Mage::helper('eav')->__('"%s" length must be equal or less than %s characters.', $label, $v);
        }

        $result = $this->_validateInputRule($value === null ? null : (string) $value);
        if ($result !== true) {
            $errors = array_merge($errors, $result);
        }
        if (count($errors) === 0) {
            return true;
        }

        return $errors;
    }

    /**
     * Export attribute value to entity model
     *
     * @param InputValue $value
     */
    #[\Override]
    public function compactValue(array|string|int|float|bool|null $value): static
    {
        if ($value !== false) {
            // An empty form field of a numeric attribute holds no value, and a typed setter rejects ''
            if ($value === '' && in_array($this->getAttribute()->getBackendType(), ['int', 'decimal'], true)) {
                $value = null;
            }
            $this->getEntity()->setDataUsingMethod($this->getAttribute()->getAttributeCode(), $value);
        }
        return $this;
    }

    /**
     * Restore attribute value from SESSION to entity model
     *
     * @param InputValue $value
     */
    #[\Override]
    public function restoreValue(array|string|int|float|bool|null $value): static
    {
        return $this->compactValue($value);
    }

    /**
     * Return formatted attribute value from entity model
     *
     * @return OutputValue
     */
    #[\Override]
    public function outputValue(string $format = Mage_Eav_Model_Attribute_Data::OUTPUT_FORMAT_TEXT): array|false|float|int|string|null
    {
        $value = $this->getEntity()->getData($this->getAttribute()->getAttributeCode());
        $value = $this->_applyOutputFilter(is_scalar($value) ? (string) $value : $value);

        return $value;
    }
}
