<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * Form element dependencies mapper
 * Assumes that one element may depend on other element values with the ability to create complex conditions
 *
 * @phpstan-import-type ConditionGroup from \Maho\Data\Form\Condition
 * @phpstan-import-type FormCondition from \Maho\Data\Form\Condition
 */
class Mage_Adminhtml_Block_Widget_Form_Element_Dependence extends Mage_Adminhtml_Block_Abstract
{
    public const string MODE_NOT = \Maho\Data\Form\Condition::MODE_NOT;
    public const string MODE_AND = \Maho\Data\Form\Condition::MODE_AND;
    public const string MODE_OR  = \Maho\Data\Form\Condition::MODE_OR;
    public const string MODE_XOR = \Maho\Data\Form\Condition::MODE_XOR;

    /**
     * Optional field alias to ID map
     *
     * @var array<string, string>
     */
    protected array $_fields = [];

    /**
     * Optional fallback field values for elements that are not present in form
     *
     * @var array<string, string|list<string>>
     */
    protected array $_fieldValues = [];

    /**
     * Key/value pairs of fields and their conditions to be visible
     *
     * @var array<string, FormCondition>
     */
    protected array $_depends = [];

    /**
     * Additional configuration options for the dependencies javascript controller
     *
     * @var array<string, array<string, string|list<string>>|list<string>|object|string|int|float|bool|null>
     */
    protected array $_configOptions = [];

    /**
     * Determine if the condition is a logical operator
     */
    public function isLogicalOperator(?string $operator): bool
    {
        return in_array($operator, \Maho\Data\Form\Condition::MODES, true);
    }

    /**
     * Create a new (sub) condition
     *
     * @see self::addComplexFieldDependence()
     * @param self::MODE_* $operator one of MODE_NOT, MODE_AND, MODE_OR, MODE_XOR
     * @param FormCondition $condition
     * @return ConditionGroup
     */
    public function createCondition(string $operator, array $condition): array
    {
        if (!$this->isLogicalOperator($operator)) {
            Mage::throwException($this->__("Invalid operator '%s', must be one of NOT, AND, OR, XOR", $operator));
        }
        return ['operator' => $operator, 'condition' => $condition];
    }

    /**
     * Register field dependency with specified values
     *
     * Note: Calling this method multiple times with the same $targetField will create an AND condition
     *
     * Example 1: `result` field will be shown if `source == 'foo'`
     *
     * $block->addFieldDependence('result', 'source', 'foo');
     *
     * Example 2: `result` field will be shown if `source == 'foo' OR source == 'bar'`
     *
     * $block->addFieldDependence('result', 'source', ['foo', 'bar']);
     *
     * Example 3: `result` field will be shown if `source_1 == 'foo' AND source_2 == 'bar'`
     *
     * $block->addFieldDependence('result', 'source_1', 'foo')
     *       ->addFieldDependence('result', 'source_2', 'bar');
     *
     * $refValues is the wanted value of the $dependentField element, or a list of them.
     * A checkbox compares its checked state with a bool.
     *
     * @param string $targetField field to be toggled
     * @param string $dependentField field that triggers the display of $targetField
     * @param list<string|int|bool>|string|int|bool $refValues
     */
    public function addFieldDependence(string $targetField, string $dependentField, array|string|int|bool $refValues): static
    {
        if ($this->isLogicalOperator($dependentField)) {
            Mage::throwException($this->__("Invalid field name '%s', must not be one of NOT, AND, OR, XOR", $dependentField));
        }
        $refValues = is_array($refValues) ? $refValues : [$refValues];
        if (isset($this->_depends[$targetField][$dependentField])) {
            $this->_depends[$targetField][$dependentField] = array_unique(
                array_merge($this->_depends[$targetField][$dependentField], $refValues),
            );
        } else {
            $this->_depends[$targetField][$dependentField] = $refValues;
        }
        return $this;
    }

    /**
     * Register field dependency with complex condition
     *
     * Note: Calling this method multiple times with the same $targetField will create an AND condition
     *
     * Example 1: `result` field will be shown if `source_1 == 'foo' AND source_2 == 'bar'`
     *
     * $block->addComplexFieldDependence('result', $block::MODE_AND, [
     *     'source_1' => 'foo',
     *     'source_2' => 'bar',
     * ]);
     *
     * Example 2: `result` field will be shown if `source_1 == 'foo' OR source_2 == 'bar'`
     *
     * $block->addComplexFieldDependence('result', $block::MODE_OR, [
     *     'source_1' => 'foo',
     *     'source_2' => 'bar',
     * ]);
     *
     * Example 3: `result` field will be shown if `source_1 != 'foo' AND source_2 != 'bar'`
     *
     * $block->addComplexFieldDependence('result', $block::MODE_NOT, [
     *     'source_1' => 'foo',
     *     'source_2' => 'bar',
     * ]);
     *
     * Example 4: `result` field will be shown if `source_1 == 'foo' XOR source_2 == 'bar'`
     * If more than two conditions are provided, returns true if exactly one condition is true
     *
     * $block->addComplexFieldDependence('result', $block::MODE_XOR, [
     *     'source_1' => 'foo',
     *     'source_2' => 'bar',
     * ]);
     *
     * Example 5: `result` field will be shown if `(source_1 == 'foo') OR (source_2 == 'bar' AND source_3 == 'baz')`
     *
     * $block->addComplexFieldDependence('result', $block::MODE_OR, [
     *     'source_1' => 'foo',
     *     $block->createCondition($block::MODE_AND, [
     *         'source_2' => 'bar',
     *         'source_3' => 'baz',
     *     ]),
     * ]);
     *
     * @param string $targetField field to be toggled
     * @param self::MODE_* $operator one of MODE_NOT, MODE_AND, MODE_OR, MODE_XOR
     * @param FormCondition $condition
     */
    public function addComplexFieldDependence(string $targetField, string $operator, array $condition): static
    {
        $this->_depends[$targetField][] = $this->createCondition($operator, $condition);
        return $this;
    }

    /**
     * Return a field's full simple or complex field dependence condition
     *
     * @return FormCondition|null
     */
    public function getRawFieldDependence(string $targetField): ?array
    {
        return $this->_depends[$targetField] ?? null;
    }

    /**
     * Set a field's full simple or complex field dependence condition
     *
     * @param FormCondition|ConditionGroup $condition
     */
    public function setRawFieldDependence(string $targetField, array $condition): static
    {
        // Complex conditions must be wrapped in an array
        $operator = $condition['operator'] ?? null;
        if (is_string($operator) && $this->isLogicalOperator($operator) && is_array($condition['condition'] ?? null)) {

            $condition = [$condition];
        }
        $this->_depends[$targetField] = $condition;
        return $this;
    }

    /**
     * Clear a field's full simple or complex field dependence condition
     */
    public function clearFieldDependence(string $targetField): self
    {
        unset($this->_depends[$targetField]);
        return $this;
    }

    /**
     * Add field alias to id mapping
     *
     * @param string $fieldId element ID in DOM
     * @param string $fieldAlias alias to refer to this field by
     */
    public function addFieldMap(string $fieldId, string $fieldAlias): static
    {
        $this->_fields[$fieldAlias] = $fieldId;
        return $this;
    }

    /**
     * Add configuration option to the javascript dependencies controller
     *
     * @see self::addConfigOptions()
     * @param list<string>|object|string|int|float|bool|null $value
     */
    public function addConfigOption(string $option, array|object|string|int|float|bool|null $value): static
    {
        $this->_configOptions[$option] = $value;
        return $this;
    }

    /**
     * Add multiple configuration options to the javascript dependencies controller
     *
     * on_event: the event name that triggers condition evaluation, false to disable, defaults to "change".
     * field_map: key/value pairs of field aliases to their associated DOM IDs.
     * field_values: key/value pairs of fallback values for fields not present in the form.
     * keep_disabled: DOM IDs of fields that a condition hides and shows, and never enables.
     * levels_up: deprecated, the number of ancestor elements to find the parent element to hide.
     * can_edit_price: deprecated, prevent enabling fields, only use if dependence block contains no other elements.
     *
     * @param array{on_event?: string|false, field_map?: array<string, string>, field_values?: array<string, string|list<string>>, keep_disabled?: list<string>, levels_up?: int, can_edit_price?: bool} $options
     */
    public function addConfigOptions(array $options): static
    {
        $this->_configOptions = array_merge($this->_configOptions, $options);
        return $this;
    }

    /**
     * Add fallback values for fields not present in the form
     *
     * @param string|list<string> $value
     */
    public function addFieldValue(string $field, string|array $value): self
    {
        $this->_fieldValues[$field] = $value;
        return $this;
    }

    /**
     * Return script block to initialize the dependencies javascript controller
     */
    #[\Override]
    protected function _toHtml(): string
    {
        // The required option alone also needs the controller, which marks a field as required
        if (!$this->_depends && empty($this->_configOptions['required'])) {
            return '';
        }
        return "<script>new formElementDependenceController({$this->_getDependsJson()}, {$this->_getConfigJson()})</script>\n";
    }

    /**
     * Field dependencies JSON map generator
     */
    protected function _getDependsJson(): string
    {
        return Mage::helper('core')->jsonEncode($this->_depends);
    }

    /**
     * Config options with field map JSON map generator
     */
    protected function _getConfigJson(): string
    {
        $config = [
            'field_map' => $this->_fields,
            'field_values' => $this->_fieldValues,
            ...$this->_configOptions,
        ];
        return Mage::helper('core')->jsonEncode($config);
    }
}
