<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

/**
 * @phpstan-import-type InputValue from Mage_Eav_Model_Attribute_Data_Abstract
 */
class Mage_Eav_Model_Attribute_Data_Multiline extends Mage_Eav_Model_Attribute_Data_Text
{
    /**
     * Extract data from request and return value
     *
     * @return array<int|string, scalar|null>|false
     */
    #[\Override]
    public function extractValue(Mage_Core_Controller_Request_Http $request): array|false
    {
        $value = $this->_getRequestValue($request);
        if (!is_array($value)) {
            $value = false;
        } else {
            $value = array_map($this->_applyInputFilter(...), $value);
        }
        return $value;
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

        if ($value === false) {
            // try to load original value and validate it
            $value = $this->getEntity()->getDataUsingMethod($attribute->getAttributeCode());
            if (!is_array($value)) {
                $value = explode("\n", (string) $value);
            }
        }

        if (!is_array($value)) {
            $value = [$value];
        }
        for ($i = 0; $i < $attribute->getMultilineCount(); $i++) {
            $value[$i] ??= null;
            // validate first line
            if ($i === 0) {
                $result = parent::validateValue($value[$i]);
                if ($result !== true) {
                    $errors = $result;
                }
            } else {
                if (!empty($value[$i])) {
                    $result = parent::validateValue($value[$i]);
                    if ($result !== true) {
                        $errors = array_merge($errors, $result);
                    }
                }
            }
        }

        if (count($errors) === 0) {
            return true;
        }
        return $errors;
    }

    /**
     * Export attribute value to entity model
     */
    #[\Override]
    public function compactValue(array|string|int|float|bool|null $value): static
    {
        if (is_array($value)) {
            $value = trim(implode("\n", $value));
        }
        return parent::compactValue($value);
    }

    /**
     * Return formatted attribute value from entity model
     *
     * @return array<int|string, int|string>|string
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function outputValue(string $format = Mage_Eav_Model_Attribute_Data::OUTPUT_FORMAT_TEXT): array|string
    {
        $values = $this->getEntity()->getData($this->getAttribute()->getAttributeCode());
        if (!is_array($values)) {
            $values = explode("\n", (string) $values);
        }
        $values = array_map($this->_applyOutputFilter(...), $values);
        $output = match ($format) {
            Mage_Eav_Model_Attribute_Data::OUTPUT_FORMAT_ARRAY => $values,
            Mage_Eav_Model_Attribute_Data::OUTPUT_FORMAT_HTML => implode('<br>', $values),
            Mage_Eav_Model_Attribute_Data::OUTPUT_FORMAT_ONELINE => implode(' ', $values),
            default => implode("\n", $values),
        };
        return $output;
    }
}
