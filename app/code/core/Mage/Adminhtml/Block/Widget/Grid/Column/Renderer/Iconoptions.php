<?php

/**
 * Renders an options column as compact icons with the option label as a tooltip.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * The icons of one option of the column.
 * - icons: the names of the icons that the cell shows, in order
 * - variant: the icon variant, 'outline' (the default) or 'filled'
 * - class: a CSS class for the cell, empty by default
 * @phpstan-type IconDefinition array{icons: list<string>, variant?: string, class?: string}
 */
class Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Iconoptions extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Options
{
    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        $value = $row->getData($this->getColumn()->getIndex());
        $icons = $this->getColumn()->getIcons();

        if ($value === null || $value === '' || !is_array($icons) || !isset($icons[$value])) {
            return parent::render($row);
        }

        $icon = self::normalizeIcon($icons[$value]);
        $label = $this->_getOptionLabel($value);

        $svg = '';
        foreach ($icon['icons'] as $name) {
            $svg .= $this->getIconSvg($name, $icon['variant'], 'img');
        }

        $class = 'grid-icon-value' . ($icon['class'] !== '' ? ' ' . $icon['class'] : '');

        return sprintf(
            '<span class="%s" title="%s" aria-label="%s">%s</span>',
            $this->escapeHtml($class),
            $this->quoteEscape($label),
            $this->quoteEscape($label),
            $svg,
        );
    }

    /**
     * Always export the readable label, never the icon markup.
     */
    #[\Override]
    public function renderExport(\Maho\DataObject $row): string
    {
        return parent::render($row);
    }

    protected function _getOptionLabel(int|string $value): string
    {
        $options = $this->getColumn()->getOptions();
        if (is_array($options) && isset($options[$value])) {
            return (string) $options[$value];
        }
        return (string) $value;
    }

    /**
     * Return $definition with the default variant and class where it has none
     *
     * @param IconDefinition $definition
     * @return array{icons: list<string>, variant: string, class: string}
     */
    public static function normalizeIcon(array $definition): array
    {
        return $definition + ['variant' => 'outline', 'class' => ''];
    }
}
