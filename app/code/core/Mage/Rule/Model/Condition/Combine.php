<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Rule
 */

declare(strict_types=1);

/**
 * @phpstan-import-type SelectOption from Mage_Rule_Model_Condition_Abstract
 * @phpstan-import-type ChildSelectOption from Mage_Rule_Model_Condition_Abstract
 * @phpstan-import-type ConditionArray from Mage_Rule_Model_Condition_Abstract
 */
class Mage_Rule_Model_Condition_Combine extends Mage_Rule_Model_Condition_Abstract
{
    /**
     * Store all used condition models
     *
     * @var array<string, Mage_Rule_Model_Condition_Abstract|false>
     */
    protected static $_conditionModels = [];

    /**
     * Prepare sql where by condition
     *
     * @return string
     */
    #[\Override]
    public function prepareConditionSql()
    {
        $wheres = [];
        foreach ($this->getConditions() as $condition) {
            /** @var Mage_Rule_Model_Condition_Abstract $condition */
            $wheres[] = '(' . $condition->prepareConditionSql() . ')';
        }

        if (empty($wheres)) {
            return '';
        }
        $delimiter = $this->getAggregator() == 'all' ? ' AND ' : ' OR ';
        return ' (' . implode($delimiter, $wheres) . ') ';
    }

    /**
     * Retrieve new object for each requested model.
     * If model is requested first time, store it at static array.
     *
     * It's made by performance reasons to avoid initialization of same models each time when rules are being processed.
     *
     * @param  string $modelClass
     * @return Mage_Rule_Model_Condition_Abstract|bool
     */
    protected function _getNewConditionModelInstance($modelClass)
    {
        if (!is_string($modelClass) || $modelClass === ''
            || !is_a(Mage::getConfig()->getModelClassName($modelClass), Mage_Rule_Model_Condition_Abstract::class, true)
        ) {
            return false;
        }

        if (!array_key_exists($modelClass, self::$_conditionModels)) {
            $model = Mage::getModel($modelClass);
            self::$_conditionModels[$modelClass] = $model;
        } else {
            $model = self::$_conditionModels[$modelClass];
        }

        if (!$model) {
            return false;
        }

        return clone $model;
    }

    public function __construct()
    {
        parent::__construct();
        $this->setType('rule/condition_combine')
            ->setAggregator('all')
            ->setValue(true)
            ->setConditions([])
            ->setActions([]);

        $this->loadAggregatorOptions();
        if ($options = $this->getAggregatorOptions()) {
            foreach (array_keys($options) as $aggregator) {
                $this->setAggregator($aggregator);
                break;
            }
        }
    }
    /* start aggregator methods */
    /**
     * @return $this
     */
    public function loadAggregatorOptions()
    {
        $this->setAggregatorOption([
            'all' => static::$translate ? Mage::helper('rule')->__('ALL') : 'ALL',
            'any' => static::$translate ? Mage::helper('rule')->__('ANY') : 'ANY',
        ]);
        return $this;
    }

    /**
     * @return list<SelectOption>
     */
    public function getAggregatorSelectOptions()
    {
        $opt = [];
        foreach ((array) $this->getAggregatorOption() as $k => $v) {
            $opt[] = ['value' => $k, 'label' => $v];
        }
        return $opt;
    }

    public function getAggregatorName(): ?string
    {
        return $this->getAggregatorOption()[$this->getAggregator()] ?? null;
    }

    /**
     * @return \Maho\Data\Form\Element\AbstractElement
     */
    public function getAggregatorElement()
    {
        if (is_null($this->getAggregator())) {
            foreach (array_keys((array) $this->getAggregatorOption()) as $k) {
                $this->setAggregator($k);
                break;
            }
        }

        $element = $this->getForm()->addField($this->getPrefix() . '__' . $this->getId() . '__aggregator', 'select', [
            'name' => 'rule[' . $this->getPrefix() . '][' . $this->getId() . '][aggregator]',
            'values' => $this->getAggregatorSelectOptions(),
            'value' => $this->getAggregator(),
            'value_name' => $this->getAggregatorName(),
        ]);

        $renderer = Mage::getBlockSingleton('rule/editable');
        if ($renderer instanceof \Maho\Data\Form\Element\Renderer\RendererInterface) {
            $element->setRenderer($renderer);
        }

        return $element;
    }
    /* end aggregator methods */

    /**
     * @return $this
     */
    #[\Override]
    public function loadValueOptions()
    {
        $this->setValueOption([
            1 => static::$translate ? Mage::helper('rule')->__('TRUE') : 'TRUE',
            0 => static::$translate ? Mage::helper('rule')->__('FALSE') : 'FALSE',
        ]);
        return $this;
    }

    /**
     * @param Mage_Rule_Model_Condition_Abstract $condition
     * @return $this
     */
    public function addCondition($condition)
    {
        $condition->setRule($this->getRule());
        $condition->setObject($this->getObject());
        $condition->setPrefix($this->getPrefix());

        $conditions = $this->getConditions();
        $conditions[] = $condition;

        if (!$condition->getId()) {
            $condition->setId($this->getId() . '--' . count($conditions));
        }

        $this->setData($this->getPrefix(), $conditions);
        return $this;
    }

    /**
     * @return string
     */
    #[\Override]
    public function getValueElementType()
    {
        return 'select';
    }

    /**
     * Returns array containing conditions in the collection
     *
     * Output example:
     * [
     *   'type'=>'combine',
     *   'operator'=>'ALL',
     *   'value'=>'TRUE',
     *   'conditions'=>[
     *     {condition::asArray},
     *     {combine::asArray},
     *     {quote_item_combine::asArray}
     *   ]
     * ]
     *
     * @param list<string> $arrAttributes
     * @return ConditionArray
     */
    #[\Override]
    public function asArray(array $arrAttributes = [])
    {
        $out = parent::asArray();
        $out['aggregator'] = $this->getAggregator();

        foreach ($this->getConditions() as $condition) {
            $out['conditions'][] = $condition->asArray();
        }

        return $out;
    }

    /**
     * @param string $containerKey
     * @param string $itemKey
     * @return string
     */
    #[\Override]
    public function asXml($containerKey = 'conditions', $itemKey = 'condition')
    {
        $xml = '<aggregator>' . $this->getAggregator() . '</aggregator>'
            . '<value>' . $this->getValue() . '</value>'
            . "<$containerKey>";
        foreach ($this->getConditions() as $condition) {
            $xml .= "<$itemKey>" . $condition->asXml() . "</$itemKey>";
        }
        $xml .= "</$containerKey>";
        return $xml;
    }

    /**
     * @param array<string, mixed> $arr
     * @param string $key
     * @return $this
     */
    #[\Override]
    public function loadArray($arr, $key = 'conditions')
    {
        $this->setAggregator($arr['aggregator'] ?? $arr['attribute'] ?? null)
            ->setValue($arr['value'] ?? $arr['operator'] ?? null);

        if (!empty($arr[$key]) && is_array($arr[$key])) {
            foreach ($arr[$key] as $condArr) {
                try {
                    $cond = $this->_getNewConditionModelInstance($condArr['type']);
                    if ($cond) {
                        $this->addCondition($cond);
                        if ($cond instanceof self) {
                            $cond->loadArray($condArr, $key);
                        } else {
                            $cond->loadArray($condArr);
                        }
                    }
                } catch (Exception $e) {
                    Mage::logException($e);
                }
            }
        }
        return $this;
    }

    /**
     * @return string
     */
    #[\Override]
    public function asHtml()
    {
        $html = $this->getTypeElement()->getHtml()
               . Mage::helper('rule')->__('If %s of these conditions are %s:', $this->getAggregatorElement()->getHtml(), $this->getValueElement()->getHtml());
        if ($this->getId() != '1') {
            $html .= $this->getRemoveLinkHtml();
        }
        return $html;
    }

    /**
     * @return \Maho\Data\Form\Element\AbstractElement
     */
    public function getNewChildElement()
    {
        $element = $this->getForm()->addField($this->getPrefix() . '__' . $this->getId() . '__new_child', 'select', [
            'name' => 'rule[' . $this->getPrefix() . '][' . $this->getId() . '][new_child]',
            'values' => $this->getNewChildSelectOptions(),
            'value_name' => $this->getNewChildName(),
        ]);

        $renderer = Mage::getBlockSingleton('rule/newchild');
        if ($renderer instanceof \Maho\Data\Form\Element\Renderer\RendererInterface) {
            $element->setRenderer($renderer);
        }

        return $element;
    }

    /**
     * @return string
     */
    #[\Override]
    public function asHtmlRecursive()
    {
        $html = $this->asHtml() . '<ul id="' . $this->getPrefix() . '__' . $this->getId() . '__children" class="rule-param-children">';
        foreach ($this->getConditions() as $cond) {
            $html .= '<li>' . $cond->asHtmlRecursive() . '</li>';
        }
        $html .= '<li>' . $this->getNewChildElement()->getHtml() . '</li></ul>';
        return $html;
    }

    /**
     * @param string $format
     * @return string
     */
    #[\Override]
    public function asString($format = '')
    {
        return Mage::helper('rule')->__('If %s of these conditions are %s:', $this->getAggregatorName(), $this->getValueName());
    }

    /**
     * @param int $level
     * @return string
     */
    #[\Override]
    public function asStringRecursive($level = 0)
    {
        $str = parent::asStringRecursive($level);
        foreach ($this->getConditions() as $cond) {
            $str .= "\n" . $cond->asStringRecursive($level + 1);
        }
        return $str;
    }

    /**
     * @return bool
     */
    #[\Override]
    public function validate(\Maho\DataObject $object)
    {
        if (!$this->getConditions()) {
            return true;
        }

        $all    = $this->getAggregator() === 'all';
        $true   = (bool) $this->getValue();

        foreach ($this->getConditions() as $cond) {
            $validated = $cond->validate($object);
            if ($all && $validated !== $true) {
                return false;
            }

            if (!$all && $validated === $true) {
                return true;
            }
        }
        return $all ? true : false;
    }

    #[\Override]
    public function setJsFormObject(?string $value): static
    {
        $this->setData('js_form_object', $value);
        foreach ($this->getConditions() as $condition) {
            $condition->setJsFormObject($value);
        }
        return $this;
    }

    /**
     * Get conditions, if current prefix is undefined use 'conditions' key
     *
     * @return array<int, Mage_Rule_Model_Condition_Abstract>
     */
    public function getConditions()
    {
        $key = $this->getPrefix() ?: 'conditions';
        return $this->getData($key) ?? [];
    }

    /**
     * Set conditions, if current prefix is undefined use 'conditions' key
     *
     * @param array<int, Mage_Rule_Model_Condition_Abstract> $conditions
     * @return $this
     */
    public function setConditions($conditions)
    {
        $key = $this->getPrefix() ?: 'conditions';
        return $this->setData($key, $conditions);
    }

    /**
     * Getter for "Conditions Combination" select option for recursive combines
     *
     * @return array{value: ?string, label: string}
     */
    protected function _getRecursiveChildSelectOption(): array
    {
        return ['value' => $this->getType(), 'label' => Mage::helper('rule')->__('Conditions Combination')];
    }

    /**
     * @param array<int, Mage_Rule_Model_Condition_Abstract>|null $value
     */
    public function setActions(?array $value): static
    {
        return $this->setData('actions', $value);
    }

    public function getAggregator(): int|string|null
    {
        return $this->getData('aggregator');
    }

    public function setAggregator(int|string|null $value): static
    {
        return $this->setData('aggregator', $value);
    }

    /**
     * @return array<string, string>|null
     */
    public function getAggregatorOption(): ?array
    {
        return $this->getData('aggregator_option');
    }

    /**
     * @param array<string, string>|null $value
     */
    public function setAggregatorOption(?array $value): static
    {
        return $this->setData('aggregator_option', $value);
    }

    /**
     * @return array<string, string>|null
     */
    public function getAggregatorOptions(): ?array
    {
        return $this->getData('aggregator_options');
    }

}
