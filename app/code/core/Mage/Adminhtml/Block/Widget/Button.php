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
 * The data of a button, as setData() takes it. Each key is an HTML attribute or a part of the button HTML.
 * - onclick, on_click: the JavaScript of a click; on_click wins over onclick
 * - aria_labelledby: the ID of the element that names the button
 * - before_html, after_html: the HTML before and after the button
 * @phpstan-type ButtonData array{label?: string, title?: string, id?: string, element_name?: string, type?: string, class?: string, onclick?: string, on_click?: string, style?: string, value?: string, disabled?: bool, aria_labelledby?: string, before_html?: string, after_html?: string}
 */
class Mage_Adminhtml_Block_Widget_Button extends Mage_Adminhtml_Block_Widget
{
    public function getType(): string
    {
        return ($type = $this->getData('type')) ? $type : 'button';
    }

    public function getOnClick(): ?string
    {
        if (!$this->getData('on_click')) {
            return $this->getData('onclick');
        }
        return $this->getData('on_click');
    }

    #[\Override]
    protected function _toHtml(): string
    {
        $helper = Mage::helper('core');

        return $this->getBeforeHtml() . '<button '
            . ($this->getId() ? ' id="' . $helper->quoteEscape($this->getId()) . '"' : '')
            . ($this->getElementName() ? ' name="' . $helper->quoteEscape($this->getElementName()) . '"' : '')
            . ' title="'
            . $helper->quoteEscape($this->getTitle() ?: $this->getLabel())
            . '"'
            . ' type="' . $helper->quoteEscape($this->getType()) . '"'
            . ' class="scalable ' . $helper->quoteEscape($this->getClass()) . ($this->getDisabled() ? ' disabled' : '') . '"'
            . ' onclick="' . $helper->quoteEscape($this->getOnClick()) . '"'
            . ' style="' . $helper->quoteEscape($this->getStyle()) . '"'
            . ($this->getValue() ? ' value="' . $helper->quoteEscape($this->getValue()) . '"' : '')
            . ($this->getDisabled() ? ' disabled="disabled"' : '')
            . ($this->getData('aria_labelledby') ? ' aria-labelledby="' . $helper->quoteEscape($this->getId() . ' ' . $this->getData('aria_labelledby')) . '"' : '')
            . '>' . $this->getLabel() . '</button>' . $this->getAfterHtml();
    }
}
