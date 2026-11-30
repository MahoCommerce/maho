<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

namespace Maho\Data\Form\Element;

use Maho\Data\Form\Element\AbstractElement;

/**
 * @phpstan-import-type ElementConfig from AbstractElement
 */
class Radios extends AbstractElement
{
    /**
     * Radios constructor.
     * @param ElementConfig $attributes
     */
    public function __construct($attributes = [])
    {
        parent::__construct($attributes);
        $this->setType('radios');
    }

    /**
     * @return string
     */
    public function getSeparator()
    {
        $separator = $this->getData('separator');
        $separator ??= '&nbsp;';
        return $separator;
    }

    /**
     * @return string
     */
    #[\Override]
    public function getElementHtml()
    {
        $html = '';
        $value = $this->getValue();
        if ($values = $this->getValues()) {
            foreach ($values as $option) {
                $html .= $this->_optionToHtml($option, $value);
            }
        }
        $html .= $this->getAfterElementHtml();
        return $html;
    }

    /**
     * @param array<string, mixed>|\Maho\DataObject $option
     */
    protected function _optionToHtml(array|\Maho\DataObject $option, mixed $selected): string
    {
        $html = '<input type="radio"' . $this->serialize(['name', 'class', 'style']);
        if (is_array($option)) {
            $html .= 'value="' . $this->_escape($option['value']) . '"  id="' . $this->getHtmlId() . $this->_escapeAttribute($option['value']) . '"';
            if ($option['value'] == $selected) {
                $html .= ' checked="checked"';
            }
            $html .= '>';
            $html .= '<label class="inline" for="' . $this->getHtmlId() . $this->_escapeAttribute($option['value']) . '">' . $this->_escape($option['label']) . '</label>';
        } elseif ($option instanceof \Maho\DataObject) {
            $html .= 'id="' . $this->getHtmlId() . $this->_escapeAttribute($option->getValue()) . '"' . $option->serialize(['label', 'title', 'value', 'class', 'style']);
            if (in_array($option->getValue(), $selected)) {
                $html .= ' checked="checked"';
            }
            $html .= '>';
            $html .= '<label class="inline" for="' . $this->getHtmlId() . $this->_escapeAttribute($option->getValue()) . '">' . $this->_escape($option->getLabel()) . '</label>';
        }
        $html .= $this->getSeparator() . "\n";
        return $html;
    }
}
