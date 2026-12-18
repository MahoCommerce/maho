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
class Text extends AbstractElement
{
    /**
     * Text constructor.
     * @param ElementConfig $attributes
     */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->setType('text');
        $this->setExtType('textfield');
    }

    #[\Override]
    public function getHtml(): string
    {
        $this->addClass('input-text');
        return parent::getHtml();
    }

    /**
     * Suggest the values of the element while the user types, with a datalist. The user can still type another value.
     */
    #[\Override]
    public function getElementHtml(): ?string
    {
        $options = '';
        foreach ($this->getValues() ?? [] as $option) {
            if (!is_array($option) || (string) ($option['value'] ?? '') === '') {
                continue;
            }
            $options .= '<option value="' . $this->_escape($option['value']) . '" label="' . $this->_escape($option['label'] ?? '') . '"></option>';
        }
        if ($options === '') {
            return parent::getElementHtml();
        }
        $this->setData('list', $this->getHtmlId() . '_list');
        $this->setData('autocomplete', 'off');
        return parent::getElementHtml() . '<datalist id="' . $this->getHtmlId() . '_list">' . $options . '</datalist>' . "\n";
    }

    /**
     * @return list<string>
     */
    #[\Override]
    public function getHtmlAttributes(): array
    {
        return ['type', 'title', 'class', 'style', 'onclick', 'onchange', 'onkeyup', 'disabled', 'readonly', 'maxlength', 'tabindex', 'placeholder', 'list', 'autocomplete'];
    }
}
