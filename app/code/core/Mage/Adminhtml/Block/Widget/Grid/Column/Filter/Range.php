<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @phpstan-import-type StringTree from \Maho\Simplexml\Element
 * The value of a range filter of a grid: the limits of the range
 * @phpstan-type RangeFilterValue array{from?: string, to?: string}
 */
class Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Range extends Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Abstract
{
    #[\Override]
    public function getHtml(): string
    {
        $fromLabel = Mage::helper('adminhtml')->__('From');
        $toLabel = Mage::helper('adminhtml')->__('To');

        $html  = '<div class="range filter-range">';
        $html .= '<div class="range-line">'
            . '<span class="label" aria-hidden="true" title="' . $this->quoteEscape($fromLabel) . '">&ge;</span>'
            . '<input type="number" name="' . $this->_getHtmlName() . '[from]" id="' . $this->_getHtmlId() . '_from"'
                . ' aria-label="' . $this->quoteEscape($fromLabel) . '" title="' . $this->quoteEscape($fromLabel) . '"'
                . ' value="' . $this->getEscapedValue('from') . '" class="input-text no-changes"' . $this->_getUnboundFormAttribute() . '></div>';
        $html .= '<div class="range-line">'
            . '<span class="label" aria-hidden="true" title="' . $this->quoteEscape($toLabel) . '">&le;</span>'
            . '<input type="number" name="' . $this->_getHtmlName() . '[to]" id="' . $this->_getHtmlId() . '_to"'
                . ' aria-label="' . $this->quoteEscape($toLabel) . '" title="' . $this->quoteEscape($toLabel) . '"'
                . ' value="' . $this->getEscapedValue('to') . '" class="input-text no-changes"' . $this->_getUnboundFormAttribute() . '></div>';
        $html .= '</div>';

        return $html;
    }

    /**
     * @param StringTree|string|null $value
     */
    public function setValue(array|string|null $value): static
    {
        return $this->setData('value', is_array($value) ? array_filter(array_intersect_key($value, array_flip(['from', 'to'])), is_string(...)) : null);
    }

    /**
     * @return ($index is null ? RangeFilterValue|null : string|null)
     */
    public function getValue(?string $index = null): array|string|null
    {
        if ($index) {
            return $this->getData('value', $index);
        }
        $value = $this->getData('value');
        if ((isset($value['from']) && $value['from'] !== '')
            || (isset($value['to']) && $value['to'] !== '')
        ) {
            return $value;
        }
        return null;
    }

    /**
     * @return RangeFilterValue|array{eq: string}|null the from and to bounds of the filter, an exact value when both are equal, or null for no filter
     */
    #[\Override]
    public function getCondition(): ?array
    {
        $value = $this->getValue();

        if (isset($value['from']) && isset($value['to']) && $value['from'] === $value['to']) {
            return ['eq' => $value['from']];
        }

        return $value;
    }
}
