<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

/**
 * @template TRow of \Maho\DataObject = \Maho\DataObject
 * @extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Text<TRow>
 * @phpstan-import-type GridAction from Mage_Adminhtml_Block_Widget_Grid_Column
 * @phpstan-import-type GridActionData from Mage_Adminhtml_Block_Widget_Grid_Column
 */
class Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Action extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Text
{
    /**
     * @param TRow $row
     */
    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        $actions = $this->getColumn()->getActions();
        if (empty($actions)) {
            return '&nbsp;';
        }

        if (count($actions) === 1 && !$this->getColumn()->getNoLink()) {
            foreach ($actions as $action) {
                return $this->_toLinkHtml($action, $row);
            }
        }

        $out = '<select class="action-select" onchange="varienGridAction.execute(this);">'
             . '<option value=""></option>';
        foreach ($actions as $action) {
            $out .= $this->_toOptionHtml($action, $row);
        }
        $out .= '</select>';
        return $out;
    }

    /**
     * Render single action as dropdown option html
     *
     * @param GridAction $action
     */
    protected function _toOptionHtml(array $action, \Maho\DataObject $row): string
    {
        $actionAttributes = new \Maho\DataObject();

        $actionCaption = '';
        $this->_transformActionData($action, $actionCaption, $row);

        $htmlAttibutes = ['value' => $this->escapeHtml(Mage::helper('core')->jsonEncode($action))];
        $actionAttributes->setData($htmlAttibutes);
        return '<option ' . $actionAttributes->serialize() . '>' . $actionCaption . '</option>';
    }

    /**
     * Render single action as link html
     *
     * @param GridAction $action
     */
    protected function _toLinkHtml(array $action, \Maho\DataObject $row): string
    {
        $actionAttributes = new \Maho\DataObject();

        $actionCaption = '';
        $this->_transformActionData($action, $actionCaption, $row);

        if (isset($action['confirm'])) {
            $action['onclick'] = 'return window.confirm(' . $this->jsEscape($action['confirm']) . ')';
            unset($action['confirm']);
        }

        $actionAttributes->setData($action);
        return '<a ' . $actionAttributes->serialize() . '>' . $actionCaption . '</a>';
    }

    /**
     * Prepares action data for html render
     *
     * @param GridAction $action
     * @param-out GridActionData $action
     */
    protected function _transformActionData(array &$action, string &$actionCaption, \Maho\DataObject $row): static
    {
        foreach (array_keys($action) as $attribute) {
            $rendered = '';
            if (isset($action[$attribute]) && !is_array($action[$attribute])) {
                $this->getColumn()->setFormat((string) $action[$attribute]);
                $rendered = parent::render($row);
                $action[$attribute] = $rendered;
            } else {
                $this->getColumn()->setFormat(null);
            }

            switch ($attribute) {
                case 'caption':
                    $actionCaption = $rendered;
                    unset($action['caption']);
                    break;

                case 'url':
                    if (is_array($action['url'])) {
                        $params = [$action['field'] => $this->_getValue($row)];
                        if (isset($action['url']['params'])) {
                            $params = array_merge($action['url']['params'], $params);
                        }
                        $action['href'] = $this->getUrl($action['url']['base'], $params);
                        unset($action['field']);
                    } else {
                        $action['href'] = $action['url'];
                    }
                    unset($action['url']);
                    break;

                case 'popup':
                    $action['onclick']
                        = 'popWin(this.href,\'_blank\',\'width=800,height=700,resizable=1,scrollbars=1\');return false;';
                    break;
            }
        }
        return $this;
    }
}
