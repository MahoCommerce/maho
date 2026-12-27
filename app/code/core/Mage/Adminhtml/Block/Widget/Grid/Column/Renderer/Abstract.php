<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);


/**
 * @template TRow of \Maho\DataObject = \Maho\DataObject
 * @implements Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Interface<TRow>
 */
abstract class Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract extends Mage_Adminhtml_Block_Abstract implements Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Interface
{
    protected ?int $_defaultWidth = null;
    protected ?Mage_Adminhtml_Block_Widget_Grid_Column $_column = null;

    #[\Override]
    public function setColumn(Mage_Adminhtml_Block_Widget_Grid_Column $column): static
    {
        $this->_column = $column;
        return $this;
    }

    #[\Override]
    public function getColumn(): ?Mage_Adminhtml_Block_Widget_Grid_Column
    {
        return $this->_column;
    }

    /**
     * @param TRow $row
     */
    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        if ($this->getColumn()->getEditable()) {
            return $this->_getInputValueElement($row);
        }
        return (string) $this->_getValue($row);
    }

    /**
     * Render column for export
     */
    public function renderExport(\Maho\DataObject $row): string
    {
        if ($this->getColumn()->getEditable()) {
            return (string) $this->_getValue($row);
        }
        return $this->render($row);
    }

    protected function _getValue(\Maho\DataObject $row): mixed
    {
        if ($getter = $this->getColumn()->getGetter()) {
            if (is_string($getter)) {
                return $row->$getter();
            }
            if (Mage_Adminhtml_Block_Widget_Grid_Column::isBoundCallback($getter)) {
                return call_user_func($getter, $row);
            }
            return '';
        }
        if ($index = $this->getColumn()->getIndex()) {
            return $row->getData($index);
        }
        return null;
    }

    public function _getInputValueElement(\Maho\DataObject $row): string
    {
        return  '<input type="text" class="input-text '
                . $this->getColumn()->getValidateClass()
                . '" name="' . $this->getColumn()->getId()
                . '" value="' . $this->_getInputValue($row) . '">';
    }

    protected function _getInputValue(\Maho\DataObject $row): ?string
    {
        $value = $this->_getValue($row);
        return $value === null ? null : (string) $value;
    }

    public function renderHeader(): string
    {
        if ($this->getColumn()->getGrid()->getSortable() !== false && $this->getColumn()->getSortable() !== false) {
            $className = 'not-sort';
            $dir = strtolower((string) $this->getColumn()->getDir());
            $nDir = ($dir === 'asc') ? 'desc' : 'asc';
            if ($this->getColumn()->getDir()) {
                $className = 'sort-arrow-' . $dir;
            }
            $out = '<a href="#" name="' . $this->getColumn()->getId() . '" title="' . $nDir . '" class="' . $className . '"><span class="sort-title">'
                   . $this->escapeHtml($this->getColumn()->getHeader()) . '</span></a>';
        } else {
            $out = (string) $this->escapeHtml($this->getColumn()->getHeader());
        }
        return $out;
    }

    public function renderProperty(): string
    {
        $out = '';
        $width = $this->_defaultWidth;

        if ($this->getColumn()->hasData('width')) {
            $customWidth = $this->getColumn()->getData('width');
            if (($customWidth === null) || (preg_match('/^[0-9]+%?$/', (string) $customWidth))) {
                $width = $customWidth;
            } elseif (preg_match('/^([0-9]+)px$/', (string) $customWidth, $matches)
            ) {
                $width = (int) $matches[1];
            }
        }

        if ($width !== null) {
            $out .= ' width="' . $width . '"';
        }

        return $out;
    }

    public function renderCss(): ?string
    {
        return $this->getColumn()->getCssClass();
    }

    public function getCopyableText(\Maho\DataObject $row): ?string
    {
        $value = $this->_getValue($row);
        return $value === null ? null : (string) $value;
    }
}
