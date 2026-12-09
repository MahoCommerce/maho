<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @template TRow of \Maho\DataObject = \Maho\DataObject
 * @extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract<TRow>
 */
class Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Text extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract
{
    /**
     * Format variables pattern
     */
    protected string $_variablePattern = '/\\$([a-z0-9_]+)/i';

    /**
     * Renders grid column
     * @return array<mixed>|string|null
     */
    #[\Override]
    protected function _getValue(\Maho\DataObject $row): array|string|null
    {
        $format = $this->getColumn()->getFormat() ?: null;
        $defaultValue = $this->getColumn()->getDefault();
        if (is_null($format)) {
            // If no format and it column not filtered specified return data as is.
            $data = parent::_getValue($row);
            $string = $data ?? $defaultValue ?? '';
            return $this->escapeHtml(is_bool($string) ? (string) $string : $string);
        }
        $format = (string) $format;
        if (preg_match_all($this->_variablePattern, $format, $matches)) {
            // Parsing of format string
            $formattedString = $format;
            foreach ($matches[0] as $matchIndex => $match) {
                $value = (string) $this->escapeHtml($row->getData($matches[1][$matchIndex]));

                $formattedString = str_replace($match, $value, $formattedString);
            }
            return $formattedString;
        }
        return $this->escapeHtml($format);
    }
}
