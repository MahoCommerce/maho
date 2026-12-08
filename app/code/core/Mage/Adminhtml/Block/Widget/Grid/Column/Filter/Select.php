<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * One option in a group of options of a select filter: the value, the label and an optional title
 * @phpstan-type FilterSubOption array{value: int|string|null, label: string, title?: string|null}
 * One option of a select filter, or a group of options when the value is an array of options
 * @phpstan-type FilterOption array{value: int|string|null|array<array-key, FilterSubOption>, label: string, title?: string|null}
 * @phpstan-import-type SqlCondition from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Select extends Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Abstract
{
    /**
     * @return array<array-key, FilterOption>
     */
    protected function _getOptions(): array
    {
        $emptyOption = ['value' => null, 'label' => ''];

        $optionGroups = $this->getColumn()->getOptionGroups();
        if ($optionGroups) {
            array_unshift($optionGroups, $emptyOption);
            return $optionGroups;
        }

        $colOptions = $this->getColumn()->getOptions();
        if (!empty($colOptions) && is_array($colOptions)) {
            $options = [$emptyOption];
            foreach ($colOptions as $value => $label) {
                $options[] = ['value' => $value, 'label' => $label];
            }
            return $options;
        }
        return [];
    }

    /**
     * Render an option with selected value
     *
     * @param FilterSubOption $option
     */
    protected function _renderOption(array $option, ?string $value): string
    {
        $selected = (($option['value'] == $value && (!is_null($value))) ? ' selected="selected"' : '');
        return '<option value="' . $this->escapeHtml($option['value']) . '"' . $selected . '>' . $this->escapeHtml($option['label']) . '</option>';
    }

    #[\Override]
    public function getHtml(): string
    {
        $html = '<select name="' . $this->_getHtmlName() . '" id="' . $this->_getHtmlId() . '" class="no-changes"' . $this->_getUnboundFormAttribute() . '>';
        $value = $this->getValue();
        $value = $value === null ? null : (string) $value;
        foreach
 ($this->_getOptions() as $option) {
            if (is_array($option['value'])) {
                $html .= '<optgroup label="' . $this->escapeHtml($option['label']) . '">';
                foreach ($option['value'] as $subOption) {
                    $html .= $this->_renderOption($subOption, $value);
                }
                $html .= '</optgroup>';
            } else {
                $html .= $this->_renderOption($option, $value);
            }
        }
        $html .= '</select>';
        return $html;
    }

    /**
     * Return ['eq' => the selected value], or null for no filter. A subclass can return another condition, as the
     * base filter describes.
     *
     * @return SqlCondition|int|null
     */
    #[\Override]
    public function getCondition(): array|int|null
    {
        if (is_null($this->getValue())) {
            return null;
        }
        return ['eq' => $this->getValue()];
    }
}
