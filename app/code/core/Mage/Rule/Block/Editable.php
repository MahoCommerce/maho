<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Rule
 */

declare(strict_types=1);

class Mage_Rule_Block_Editable extends Mage_Core_Block_Abstract implements \Maho\Data\Form\Element\Renderer\RendererInterface
{
    /**
     * @see \Maho\Data\Form\Element\Renderer\RendererInterface::render()
     */
    #[\Override]
    public function render(\Maho\Data\Form\Element\AbstractElement $element): string
    {
        $element->addClass('element-value-changer');
        $valueName = $element->getValueName();

        if ($valueName === '' || $valueName === null) {
            $valueName = '...';
        }

        $helper = Mage::helper('core');
        if ($element->getShowAsText()) {
            $html = ' <input type="hidden" class="hidden" id="'
                . $helper->escapeHtml($element->getHtmlId())
                . '" name="' . $helper->escapeHtml($element->getName())
                . '" value="' . $helper->escapeHtml((string) $element->getValue()) . '"/> '
                . htmlspecialchars($valueName) . '&nbsp;';
        } else {
            $html = ' <span class="rule-param"'
                . ($element->getParamId() ? ' id="' . $helper->escapeHtml($element->getParamId()) . '"' : '') . '>'
                . '<a href="javascript:void(0)" class="label">';

            $html .= Mage::helper('core')->escapeHtml(Mage::helper('core/string')->truncate($valueName, 100, '...'));

            $html .= '</a><span class="element"> ' . $element->getElementHtml();

            if ($element->getExplicitApply()) {
                $html .= ' <a href="javascript:void(0)" class="rule-param-apply" title="'
                    . Mage::helper('core')->quoteEscape($this->__('Apply'))
                    . '">' . $this->getIconSvg('circle-check') . '</a> ';
            }

            $html .= '</span></span>&nbsp;';
        }

        return $html;
    }
}
