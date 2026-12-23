<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Rule
 */

declare(strict_types=1);

/**
 * Abstract Rule condition data model
 *
 * @method bool hasValueParsed()
 * @method bool hasValueOption()
 * @method Mage_Rule_Model_Abstract getRule()
 *
 * @phpstan-type SelectOption array{value: string, label: string}
 * @phpstan-type ValueSelectOption array{value: int|string|list<array{value: int|string, label: string}>, label: string, ...<string, mixed>}
 * @phpstan-type ChildSelectOption array{value: string|array<array-key, SelectOption>, label: string}
 * @phpstan-type ConditionArray array{type: ?string, attribute: string|false|null, operator: string|false|null, value: array<int|string>|string|int|float|bool|null, is_value_processed: ?bool, aggregator?: int|string|null, conditions?: list<array<string, mixed>>}
 */
abstract class Mage_Rule_Model_Condition_Abstract extends \Maho\DataObject implements Mage_Rule_Model_Condition_Interface
{
    /**
     * Flag to enable translation for loadOperatorOptions/loadValueOptions/loadAggregatorOptions/getDefaultOperatorOptions
     * It's useless to translate these data on frontend
     */
    protected static ?bool $translate = null;

    /**
     * Defines which operators will be available for this condition
     */
    protected ?string $_inputType = null;

    /**
     * Default values for possible operator options
     * @var array<string, string>|null
     */
    protected ?array $_defaultOperatorOptions = null;

    /**
     * Default combinations of operator options, depending on input type
     * @var array<string, list<string>>|null
     */
    protected ?array $_defaultOperatorInputByType = null;

    /**
     * List of input types for values which should be array
     * @var list<string>
     */
    protected array $_arrayInputTypes = [];

    /**
     * Turn the translation of operator, value and aggregator labels on or off.
     * Conditions that exist already keep the labels that they loaded.
     */
    public static function setTranslateLabels(?bool $translate): void
    {
        self::$translate = $translate;
    }

    /**
     * Return null when no caller set the flag and no condition was constructed.
     */
    public static function getTranslateLabels(): ?bool
    {
        return self::$translate;
    }

    public function __construct()
    {
        if (!is_bool(static::$translate)) {
            static::$translate = Mage::app()->getStore()->isAdmin();
        }

        parent::__construct();

        $this->loadAttributeOptions()->loadOperatorOptions()->loadValueOptions();

        if ($options = $this->getAttributeOptions()) {
            foreach (array_keys($options) as $attr) {
                $this->setAttribute($attr);
                break;
            }
        }
        if ($options = $this->getOperatorOptions()) {
            foreach (array_keys($options) as $operator) {
                $this->setOperator($operator);
                break;
            }
        }
    }

    /**
     * Prepare sql where by condition
     */
    public function prepareConditionSql(): string
    {
        return '';
    }

    /**
     * Default operator input by type map getter
     *
     * @return array<string, list<string>>
     */
    public function getDefaultOperatorInputByType(): array
    {
        if ($this->_defaultOperatorInputByType === null) {
            $this->_defaultOperatorInputByType = [
                'string'      => ['==', '!=', '>=', '>', '<=', '<', '{}', '!{}', '()', '!()'],
                'numeric'     => ['==', '!=', '>=', '>', '<=', '<', '()', '!()'],
                'date'        => ['==', '>=', '<='],
                'datetime'    => ['==', '>=', '<='],
                'select'      => ['==', '!='],
                'boolean'     => ['==', '!='],
                'multiselect' => ['[]', '![]', '()', '!()'],
                'grid'        => ['()', '!()'],
            ];
            $this->_arrayInputTypes = ['multiselect', 'grid'];
        }
        return $this->_defaultOperatorInputByType;
    }

    /**
     * Default operator options getter
     * Provides all possible operator options
     *
     * @return array<string, string>
     */
    public function getDefaultOperatorOptions(): array
    {
        $this->_defaultOperatorOptions ??= [
            '=='  => static::$translate ? Mage::helper('rule')->__('is') : 'is',
            '!='  => static::$translate ? Mage::helper('rule')->__('is not') : 'is not',
            '>='  => static::$translate ? Mage::helper('rule')->__('equals or greater than') : 'equals or greater than',
            '<='  => static::$translate ? Mage::helper('rule')->__('equals or less than') : 'equals or less than',
            '>'   => static::$translate ? Mage::helper('rule')->__('greater than') : 'greater than',
            '<'   => static::$translate ? Mage::helper('rule')->__('less than') : 'less than',
            '{}'  => static::$translate ? Mage::helper('rule')->__('contains') : 'contains',
            '!{}' => static::$translate ? Mage::helper('rule')->__('does not contain') : 'does not contain',
            '[]'  => static::$translate ? Mage::helper('rule')->__('contains') : 'contains',
            '![]' => static::$translate ? Mage::helper('rule')->__('does not contain') : 'does not contain',
            '()'  => static::$translate ? Mage::helper('rule')->__('is one of') : 'is one of',
            '!()' => static::$translate ? Mage::helper('rule')->__('is not one of') : 'is not one of',
        ];
        return $this->_defaultOperatorOptions;
    }

    public function getForm(): ?Maho\Data\Form
    {
        return $this->getRule()->getForm();
    }

    /**
     * @param list<string> $arrAttributes
     * @return ConditionArray
     */
    public function asArray(array $arrAttributes = []): ?array
    {
        return [
            'type'               => $this->getType(),
            'attribute'          => $this->getAttribute(),
            'operator'           => $this->getOperator(),
            'value'              => $this->getValue(),
            'is_value_processed' => $this->getIsValueParsed(),
        ];
    }

    public function asXml(): string
    {
        return '<type>' . $this->getType() . '</type>'
            . '<attribute>' . $this->getAttribute() . '</attribute>'
            . '<operator>' . $this->getOperator() . '</operator>'
            . '<value>' . $this->getValue() . '</value>';
    }

    /**
     * @param array<string, mixed> $arr
     */
    public function loadArray(array $arr): static
    {
        $this->setType($arr['type']);
        $this->setAttribute($arr['attribute'] ?? false);
        $this->setOperator($arr['operator'] ?? false);
        $this->setValue($arr['value'] ?? false);
        $this->setIsValueParsed($arr['is_value_parsed'] ?? false);

        return $this;
    }

    public function loadXml(SimpleXMLElement|string $xml): static
    {
        if (is_string($xml)) {
            $xml = simplexml_load_string($xml);
        }
        $arr = (array) $xml;
        $this->loadArray($arr);
        return $this;
    }

    public function loadAttributeOptions(): static
    {
        return $this;
    }

    /**
     * @return array<string, string>
     */
    public function getAttributeOptions(): array
    {
        return [];
    }

    /**
     * @return list<SelectOption>
     */
    public function getAttributeSelectOptions(): array
    {
        $opt = [];
        foreach ($this->getAttributeOption() ?? [] as $k => $v) {
            $opt[] = ['value' => $k, 'label' => $v];
        }
        return $opt;
    }

    public function getAttributeName(): string
    {
        $options = $this->getAttributeOption() ?? [];
        $attributeName = $options[(string) $this->getAttribute()] ?? null;
        return is_string($attributeName) ? $attributeName : (string) $this->getAttribute();
    }

    public function loadOperatorOptions(): static
    {
        $this->setOperatorOption($this->getDefaultOperatorOptions());
        $this->setOperatorByInputType($this->getDefaultOperatorInputByType());
        return $this;
    }

    /**
     * This value will define which operators will be available for this condition.
     *
     * Possible values are: string, numeric, date, select, multiselect, grid, bool
     */
    public function getInputType(): string
    {
        return $this->_inputType ?? 'string';
    }

    /**
     * @return list<SelectOption>
     */
    public function getOperatorSelectOptions(): array
    {
        $type = $this->getInputType();
        $opt = [];
        $operatorByType = $this->getOperatorByInputType();
        foreach ($this->getOperatorOption() ?? [] as $k => $v) {
            if (!$operatorByType || in_array($k, $operatorByType[$type])) {
                $opt[] = ['value' => $k, 'label' => $v];
            }
        }
        return $opt;
    }

    public function getOperatorName(): string
    {
        $options = $this->getOperatorOption() ?? [];
        $operatorName = $options[(string) $this->getOperator()] ?? null;
        return is_string($operatorName) ? $operatorName : (string) $this->getOperator();
    }

    public function loadValueOptions(): static
    {
        $this->setValueOption([]);
        return $this;
    }

    /**
     * Add the attributes that this condition validates to $productCollection.
     *
     * A condition on products overrides it. Every other condition adds nothing.
     */
    public function collectValidatedAttributes(Mage_Catalog_Model_Resource_Product_Collection $productCollection): static
    {
        return $this;
    }

    /**
     * Turn the option array of a config source into a list of value select options.
     *
     * A source can key its options by code, give no label, or add a group that has no value, as the shipping and
     * payment method sources do. Such a group has nothing to select, so it is left out.
     *
     * @param array<array-key, mixed> $options
     * @return list<ValueSelectOption>
     */
    protected function _toValueSelectOptions(array $options): array
    {
        $result = [];
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['value'])) {
                continue;
            }
            $value = $option['value'];
            if (is_array($value)) {
                $group = [];
                foreach ($value as $item) {
                    if (is_array($item) && isset($item['value']) && (is_int($item['value']) || is_string($item['value']))) {
                        $group[] = ['value' => $item['value'], 'label' => (string) ($item['label'] ?? '')];
                    }
                }
                $value = $group;
            } elseif (!is_int($value) && !is_string($value)) {
                continue;
            }
            $result[] = ['value' => $value, 'label' => (string) ($option['label'] ?? '')] + $option;
        }
        return $result;
    }

    /**
     * @return list<ValueSelectOption>
     */
    public function getValueSelectOptions(): ?array
    {
        $valueOption = $opt = [];
        if ($this->hasValueOption()) {
            $valueOption = (array) $this->getValueOption();
        }
        foreach ($valueOption as $k => $v) {
            $opt[] = ['value' => $k, 'label' => $v];
        }
        return $opt;
    }

    /**
     * @return array<int|string>|string|int|float|bool|null
     */
    public function getValueParsed(): array|bool|float|int|string|null
    {
        if (!$this->hasValueParsed()) {
            $value = $this->getData('value');
            if ($this->isArrayOperatorType() && is_string($value)) {
                $value = preg_split('#\s*[,;]\s*#', $value, -1, PREG_SPLIT_NO_EMPTY);
            }
            $this->setValueParsed($value);
        }
        return $this->getData('value_parsed');
    }

    /**
     * Check if value should be array
     *
     * Depends on operator input type
     */
    public function isArrayOperatorType(): bool
    {
        $op = $this->getOperator();
        return $op === '()' || $op === '!()' || in_array($this->getInputType(), $this->_arrayInputTypes);
    }

    /**
     * @return array<int|string>|string|int|float|bool|null
     */
    public function getValue(): array|bool|float|int|string|null
    {
        if (!$this->getIsValueParsed()) {
            // Use PHP format for consistency with HTML5 inputs
            $format = null;
            switch ($this->getInputType()) {
                case 'date':
                    $format = Mage_Core_Model_Locale::DATE_FORMAT;
                    break;

                case 'datetime':
                    $format = Mage_Core_Model_Locale::DATETIME_FORMAT;
                    break;
            }

            $value = $this->getData('value');
            if ($format !== null && $value !== null && $value !== '') {
                $parsed = DateTime::createFromFormat($format, $value);
                if ($parsed === false) {
                    $parsed = new DateTime($value);
                }
                $this->setValue($parsed->format($format));
                $this->setIsValueParsed();
            }
        }
        return $this->getData('value');
    }

    public function getValueName(): string
    {
        $value = $this->getValue();
        if (is_null($value) || $value === '') {
            return '...';
        }

        $options = $this->getValueSelectOptions() ?? [];
        if (!is_array($value)) {
            return $this->_findOptionLabel($options, $value) ?? (string) $value;
        }

        $valueArr = [];
        foreach ($options as $o) {
            if (in_array($o['value'], $value)) {
                $valueArr[] = $o['label'];
            }
        }
        return implode(', ', $valueArr ?: $value);
    }

    /**
     * Get inherited conditions selectors
     *
     * @return list<ChildSelectOption>
     */
    public function getNewChildSelectOptions(): array
    {
        return [
            ['value' => '', 'label' => Mage::helper('rule')->__('Please choose a condition to add...')],
        ];
    }

    public function getNewChildName(): string
    {
        return $this->getAddLinkHtml();
    }

    public function asHtml(): string
    {
        return $this->getTypeElementHtml()
           . $this->getAttributeElementHtml()
           . $this->getOperatorElementHtml()
           . $this->getValueElementHtml()
           . $this->getRemoveLinkHtml()
           . $this->getChooserContainerHtml();
    }

    public function asHtmlRecursive(): string
    {
        return $this->asHtml();
    }

    public function getTypeElement(): \Maho\Data\Form\Element\AbstractElement
    {
        return $this->getForm()->addField($this->getPrefix() . '__' . $this->getId() . '__type', 'hidden', [
            'name'    => 'rule[' . $this->getPrefix() . '][' . $this->getId() . '][type]',
            'value'   => $this->getType(),
            'no_span' => true,
            'class'   => 'hidden',
        ]);
    }

    public function getTypeElementHtml(): string
    {
        return $this->getTypeElement()->getHtml();
    }

    public function getAttributeElement(): \Maho\Data\Form\Element\AbstractElement
    {
        if (is_null($this->getAttribute())) {
            foreach (array_keys($this->getAttributeOption()) as $k) {
                $this->setAttribute($k);
                break;
            }
        }

        $options = $this->getAttributeSelectOptions();
        $attribute = (string) $this->getAttribute();
        $attributeName = $this->getAttributeName();
        if ($attribute !== '' && !$this->_isOfferedValue($options, $attribute)) {
            $attributeName = $this->_getStoredValueLabel($options, $attribute);
            $options[] = ['value' => $attribute, 'label' => $attributeName];
        }

        $element = $this->getForm()->addField($this->getPrefix() . '__' . $this->getId() . '__attribute', 'select', [
            'name'       => 'rule[' . $this->getPrefix() . '][' . $this->getId() . '][attribute]',
            'values'     => $options,
            'value'      => $this->getAttribute(),
            'value_name' => $attributeName,
        ]);

        $renderer = Mage::getBlockSingleton('rule/editable');
        if ($renderer instanceof \Maho\Data\Form\Element\Renderer\RendererInterface) {
            $element->setRenderer($renderer);
        }

        return $element;
    }

    public function getAttributeElementHtml(): string
    {
        return $this->getAttributeElement()->getHtml();
    }

    /**
     * Retrieve Condition Operator element Instance
     * If the operator value is empty - define first available operator value as default
     */
    public function getOperatorElement(): \Maho\Data\Form\Element\AbstractElement
    {
        $options = $this->getOperatorSelectOptions();
        if (is_null($this->getOperator())) {
            foreach ($options as $option) {
                $this->setOperator($option['value']);
                break;
            }
        }

        $operator = (string) $this->getOperator();
        if ($operator !== '' && !$this->_isOfferedValue($options, $operator)) {
            $options[] = ['value' => $operator, 'label' => $this->getOperatorName()];
        }

        $elementId   = sprintf('%s__%s__operator', $this->getPrefix(), $this->getId());
        $elementName = sprintf('rule[%s][%s][operator]', $this->getPrefix(), $this->getId());
        $element     = $this->getForm()->addField($elementId, 'select', [
            'name'          => $elementName,
            'values'        => $options,
            'value'         => $this->getOperator(),
            'value_name'    => $this->getOperatorName(),
        ]);

        $renderer = Mage::getBlockSingleton('rule/editable');
        if ($renderer instanceof \Maho\Data\Form\Element\Renderer\RendererInterface) {
            $element->setRenderer($renderer);
        }

        return $element;
    }

    public function getOperatorElementHtml(): string
    {
        return $this->getOperatorElement()->getHtml();
    }

    /**
     * Value element type will define renderer for condition value element
     *
     * @see \Maho\Data\Form\Element
     */
    public function getValueElementType(): string
    {
        return 'text';
    }

    /**
     * @return false|Mage_Rule_Block_Editable|object
     */
    public function getValueElementRenderer(): false|object
    {
        if (str_contains($this->getValueElementType(), '/')) {
            return Mage::getBlockSingleton($this->getValueElementType());
        }
        return Mage::getBlockSingleton('rule/editable');
    }

    public function getValueElement(): \Maho\Data\Form\Element\AbstractElement
    {
        $elementParams = [
            'name'               => 'rule[' . $this->getPrefix() . '][' . $this->getId() . '][value]',
            'value'              => $this->getValue(),
            'values'             => $this->getValueSelectOptions(),
            'value_name'         => $this->getValueName(),
            'after_element_html' => $this->getValueAfterElementHtml(),
            'explicit_apply'     => $this->getExplicitApply(),
        ];

        switch ($this->getInputType()) {
            case 'date':
                $elementParams['input_format'] = Mage_Core_Model_Locale::DATE_FORMAT;
                $elementParams['format']       = Mage_Core_Model_Locale::DATE_FORMAT;
                break;

            case 'datetime':
                $elementParams['input_format'] = Mage_Core_Model_Locale::DATETIME_FORMAT;
                $elementParams['format']       = Mage_Core_Model_Locale::DATETIME_FORMAT;
                $elementParams['time']         = true;
                break;
        }

        $elementType = $this->getValueElementType();
        // A text field renders a list as an empty value
        if ($elementType === 'text' && is_array($elementParams['value'])) {
            if ($this->isArrayOperatorType()) {
                $elementParams['value'] = implode(',', $elementParams['value']);
            } else {
                $elementType = 'multiselect';
            }
        }

        $elementParams = match ($elementType) {
            'select' => $this->_keepStoredValue($elementParams),
            'multiselect' => $this->_keepStoredValues($elementParams),
            default => $elementParams,
        };

        return $this->getForm()->addField(
            $this->getPrefix() . '__' . $this->getId() . '__value',
            $elementType,
            $elementParams,
        )->setRenderer($this->getValueElementRenderer());
    }

    /**
     * Add the stored value to a single select that does not offer it. Without a selected option, the browser submits
     * the first one, and an unchanged save replaces the value. A single select submits one option, so a list becomes
     * one option with the joined values.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function _keepStoredValue(array $params): array
    {
        $options = $params['values'] ?? [];
        $value = $params['value'];
        if (is_array($value)) {
            $value = implode(',', $value);
        }
        if ($value === null || $value === false || $value === '' || $this->_isOfferedValue($options, $value)) {
            return $params;
        }

        $items = $this->isArrayOperatorType() ? preg_split('#\s*[,;]\s*#', (string) $value, -1, PREG_SPLIT_NO_EMPTY) : [$value];
        $label = implode(', ', array_map(fn(bool|float|int|string $item): string => $this->_getStoredValueLabel($options, $item), $items));

        $params['value'] = $value;
        $params['values'] = [...$options, ['value' => $value, 'label' => $label]];
        $params['value_name'] = $label;
        return $params;
    }

    /**
     * Add each stored value that a multiple select does not offer, because the browser submits only offered values.
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function _keepStoredValues(array $params): array
    {
        $options = $params['values'] ?? [];
        $values = is_array($params['value']) ? $params['value'] : explode(',', (string) $params['value']);
        $values = array_filter($values, fn(mixed $value): bool => (string) $value !== '');
        $missing = array_filter($values, fn(int|string $value): bool => !$this->_isOfferedValue($options, $value));
        if ($missing === []) {
            return $params;
        }

        foreach ($missing as $value) {
            $params['values'][] = ['value' => $value, 'label' => $this->_getStoredValueLabel($options, $value)];
        }
        $params['value_name'] = implode(', ', array_map(fn(int|string $value): string => $this->_getStoredValueLabel($options, $value), $values));
        return $params;
    }

    /**
     * @param list<ValueSelectOption> $options
     */
    protected function _isOfferedValue(array $options, bool|float|int|string $value): bool
    {
        return $this->_findOptionLabel($options, $value) !== null;
    }

    /**
     * @param list<ValueSelectOption> $options
     */
    protected function _getStoredValueLabel(array $options, bool|float|int|string $value): string
    {
        return $this->_findOptionLabel($options, $value) ?? Mage::helper('rule')->__('%s (no longer available)', $value);
    }

    /**
     * The comparison is loose, as in \Maho\Data\Form\Element\Select, which marks the selected option.
     *
     * @param list<ValueSelectOption> $options
     */
    protected function _findOptionLabel(array $options, bool|float|int|string $value): ?string
    {
        foreach ($options as $option) {
            if (is_array($option['value'])) {
                $label = $this->_findOptionLabel($option['value'], $value);
                if ($label !== null) {
                    return $label;
                }
            } elseif ($option['value'] == $value) {
                return (string) $option['label'];
            }
        }
        return null;
    }

    public function getValueElementHtml(): string
    {
        return $this->getValueElement()->getHtml();
    }

    public function getAddLinkHtml(): string
    {
        return '<span class="rule-param-add" title="'
            . Mage::helper('core')->quoteEscape(Mage::helper('rule')->__('Add'))
            . '">' . Mage::helper('core')->getIconSvg('circle-plus') . '</span>';
    }

    public function getRemoveLinkHtml(): string
    {
        return ' <span class="rule-param"><a href="javascript:void(0)" class="rule-param-remove" title="'
            . Mage::helper('core')->quoteEscape(Mage::helper('rule')->__('Remove'))
            . '">' . Mage::helper('core')->getIconSvg('circle-x') . '</a></span>';
    }

    public function getChooserContainerHtml(): string
    {
        $url = $this->getValueElementChooserUrl();
        $html = '';
        if ($url) {
            $html = '<div class="rule-chooser" url="' . $url . '"></div>';
        }
        return $html;
    }

    public function asString(string $format = ''): string
    {
        return $this->getAttributeName() . ' ' . $this->getOperatorName() . ' ' . $this->getValueName();
    }

    public function asStringRecursive(int $level = 0): string
    {
        return str_pad('', $level * 3, ' ', STR_PAD_LEFT) . $this->asString();
    }

    /**
     * Validate product attribute value for condition
     *
     * @param   mixed $validatedValue product attribute value
     */
    public function validateAttribute(mixed $validatedValue): bool
    {
        if (is_object($validatedValue)) {
            return false;
        }

        /**
         * Condition attribute value
         */
        $value = $this->getValueParsed();

        /**
         * Comparison operator
         */
        $op = $this->getOperatorForValidate();

        // if operator requires array and it is not, or on opposite, return false
        if ($this->isArrayOperatorType() xor is_array($value)) {
            return false;
        }

        $result = false;

        switch ($op) {
            case '==':
            case '!=':
                if (is_array($value)) {
                    if (is_array($validatedValue)) {
                        $result = array_intersect($value, $validatedValue);
                        $result = !empty($result);
                    } else {
                        return false;
                    }
                } else {
                    if (is_array($validatedValue)) {
                        $result = count($validatedValue) == 1 && array_shift($validatedValue) == $value;
                    } else {
                        $result = $this->_compareValues($validatedValue, $value);
                    }
                }
                break;

            case '<=':
            case '>':
                if (!is_scalar($validatedValue)) {
                    return false;
                }
                $result = $validatedValue <= $value;
                break;

            case '>=':
            case '<':
                if (!is_scalar($validatedValue)) {
                    return false;
                }
                $result = $validatedValue >= $value;
                break;

            case '{}':
            case '!{}':
                if (is_scalar($validatedValue) && is_array($value)) {
                    foreach ($value as $item) {
                        if (stripos((string) $validatedValue, (string) $item) !== false) {
                            $result = true;
                            break;
                        }
                    }
                } elseif (is_array($value)) {
                    if (is_array($validatedValue)) {
                        $result = array_intersect($value, $validatedValue);
                        $result = !empty($result);
                    } else {
                        return false;
                    }
                } else {
                    if (is_array($validatedValue)) {
                        $result = in_array($value, $validatedValue);
                    } else {
                        $result = $this->_compareValues($value, $validatedValue, false);
                    }
                }
                break;

            case '()':
            case '!()':
            case '[]':
            case '![]':
                if (is_array($validatedValue)) {
                    $value = (array) $value;
                    $match = count(array_intersect($validatedValue, $value));

                    if (in_array($op, ['[]', '![]'])) {
                        $result = $match == count($value);
                    } else {
                        $result = $match > 0;
                    }
                } else {
                    $value = (array) $value;
                    foreach ($value as $item) {
                        if ($this->_compareValues($validatedValue, $item)) {
                            $result = true;
                            break;
                        }
                    }
                }
                break;
        }

        if ($op == '!=' || $op == '>' || $op == '<' || $op == '!{}' || $op == '!()' || $op == '![]') {
            $result = !$result;
        }

        return $result;
    }

    /**
     * Case and type insensitive comparison of values
     */
    protected function _compareValues(bool|float|int|string|null $validatedValue, bool|float|int|string|null $value, bool $strict = true): bool
    {
        if ($strict && is_numeric($validatedValue) && is_numeric($value)) {
            return $validatedValue == $value;
        }
        $validatedValue ??= '';
        $validatePattern = preg_quote((string) $validatedValue, '~');
        if ($strict) {
            $validatePattern = '^' . $validatePattern . '$';
        }
        return (bool) preg_match('~' . $validatePattern . '~iu', (string) $value);
    }

    public function validate(\Maho\DataObject $object): bool
    {
        return $this->validateAttribute($object->getData((string) $this->getAttribute()));
    }

    /**
     * Retrieve operator for php validation
     */
    public function getOperatorForValidate(): false|string|null
    {
        return $this->getOperator();
    }

    public function getAttribute(): string|false|null
    {
        return $this->getData('attribute');
    }

    public function setAttribute(string|false|null $value): static
    {
        return $this->setData('attribute', $value);
    }

    /**
     * @return array<string, string>|null
     */
    public function getAttributeOption(): ?array
    {
        return $this->getData('attribute_option');
    }

    public function getExplicitApply(): ?bool
    {
        $value = $this->getData('explicit_apply');
        return $value === null ? null : (bool) $value;
    }

    public function getIsValueParsed(): ?bool
    {
        $value = $this->getData('is_value_parsed');
        return $value === null ? null : (bool) $value;
    }

    public function setIsValueParsed(?bool $value = true): static
    {
        return $this->setData('is_value_parsed', $value);
    }

    public function setJsFormObject(?string $value): static
    {
        return $this->setData('js_form_object', $value);
    }

    public function getOperator(): string|false|null
    {
        return $this->getData('operator');
    }

    public function setOperator(string|false|null $value): static
    {
        return $this->setData('operator', $value);
    }

    /**
     * @return array<string, list<string>>|null
     */
    public function getOperatorByInputType(): ?array
    {
        return $this->getData('operator_by_input_type');
    }

    /**
     * @param array<string, list<string>>|null $value
     */
    public function setOperatorByInputType(?array $value): static
    {
        return $this->setData('operator_by_input_type', $value);
    }

    /**
     * @return array<string, string>|null
     */
    public function getOperatorOption(): ?array
    {
        return $this->getData('operator_option');
    }

    /**
     * @param array<string, string>|null $value
     */
    public function setOperatorOption(?array $value): static
    {
        return $this->setData('operator_option', $value);
    }

    /**
     * @return array<string, string>|null
     */
    public function getOperatorOptions(): ?array
    {
        return $this->getData('operator_options');
    }

    public function getPrefix(): ?string
    {
        $value = $this->getData('prefix');
        return $value === null ? null : (string) $value;
    }

    public function getType(): ?string
    {
        $value = $this->getData('type');
        return $value === null ? null : (string) $value;
    }

    public function setType(?string $value): static
    {
        return $this->setData('type', $value);
    }

    /**
     * @param array<int|string>|string|int|float|bool|null $value
     */
    public function setValue(array|string|int|float|bool|null $value): static
    {
        return $this->setData('value', $value);
    }

    public function getValueAfterElementHtml(): ?string
    {
        $value = $this->getData('value_after_element_html');
        return $value === null ? null : (string) $value;
    }

    public function getValueElementChooserUrl(): ?string
    {
        $value = $this->getData('value_element_chooser_url');
        return $value === null ? null : (string) $value;
    }

    /**
     * @return array<int|string, string>|null
     */
    public function getValueOption(): ?array
    {
        return $this->getData('value_option');
    }

    /**
     * @param array<int|string, string>|null $value
     */
    public function setValueOption(?array $value): static
    {
        return $this->setData('value_option', $value);
    }

    /**
     * @param array<int|string>|string|int|float|bool|null $value
     */
    public function setValueParsed(array|string|int|float|bool|null $value): static
    {
        return $this->setData('value_parsed', $value);
    }
}
