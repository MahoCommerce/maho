<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Block_Html_Link extends Mage_Core_Block_Template
{
    #[\Override]
    protected function _construct(): void
    {
        $this->setTemplate('core/link.phtml');
        parent::_construct();
    }
    /**
     * Prepare link attributes as serialized and formatted string
     */
    public function getLinkAttributes(): string
    {
        $allow = [
            'href', 'title', 'charset', 'name', 'hreflang', 'rel', 'rev', 'accesskey', 'shape',
            'coords', 'tabindex', 'onfocus', 'onblur', // %attrs
            'id', 'class', 'style', // %coreattrs
            'lang', 'dir', // %i18n
            'onclick', 'ondblclick', 'onmousedown', 'onmouseup', 'onmouseover', 'onmousemove',
            'onmouseout', 'onkeypress', 'onkeydown', 'onkeyup', // %events
        ];

        $data = [];
        foreach ($allow as $attribute) {
            $value = $this->getDataUsingMethod($attribute);
            if (!is_null($value)) {
                // Decode the entities first, so that escapeUrl() also finds a scheme written as javascript&colon;
                $escaped = $attribute === 'href'
                    ? $this->escapeUrl(html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8'))
                    : $this->escapeHtml($value);
                $data[] = $attribute . '="' . $escaped . '"';
            }
        }

        return implode(' ', $data);
    }
}
