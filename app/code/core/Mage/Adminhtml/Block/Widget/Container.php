<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * The settings of a button of a container, with the attributes of the button and these keys.
 * - onclick, on_click: the JavaScript of the click
 * - element_name: the name of the button block in the layout
 * - before_html, after_html: the HTML around the button
 * - area: the area of the container that shows the button, such as header or footer
 * - level: the group of the button. The container shows the buttons group by group.
 * @phpstan-type ButtonData array{label?: string, title?: string, onclick?: string, on_click?: string, class?: string, id?: string, name?: string, element_name?: string, type?: string, style?: string, value?: string, disabled?: bool, aria_labelledby?: string, before_html?: string, after_html?: string, area?: string|null, sort_order?: int, level?: int}
 */
class Mage_Adminhtml_Block_Widget_Container extends Mage_Adminhtml_Block_Template
{
    /**
     * So-called "container controller" to specify group of blocks participating in some action
     *
     * @var string
     */
    protected $_controller = 'empty';

    /**
     * The data of each button, by level and by button ID. updateButton() can write any key.
     *
     * @var array<int, array<string, array<string, string|int|bool|null>>>
     */
    protected array $_buttons = [
        -1  => [],
        0   => [],
        1   => [],
    ];

    /**
     * Header text
     *
     * @var string
     */
    protected $_headerText = 'Container Widget Header';

    /**
     * Add a button
     *
     * @param ButtonData $data
     * @param string|null $area area, that button should be displayed in ('header', 'footer', null)
     */
    protected function _addButton(string $id, array $data, int $level = 0, int $sortOrder = 0, ?string $area = 'header'): static
    {
        $this->_buttons[$level] ??= [];
        $this->_buttons[$level][$id] = $data;
        $this->_buttons[$level][$id]['area'] = $area;
        if ($sortOrder) {
            $this->_buttons[$level][$id]['sort_order'] = $sortOrder;
        } else {
            $this->_buttons[$level][$id]['sort_order'] = count($this->_buttons[$level]) * 10;
        }
        return $this;
    }

    /**
     * Public wrapper for protected _addButton method
     *
     * @param ButtonData $data
     * @param string|null $area area, that button should be displayed in ('header', 'footer', null)
     */
    public function addButton(string $id, array $data, int $level = 0, int $sortOrder = 0, ?string $area = 'header'): static
    {
        return $this->_addButton($id, $data, $level, $sortOrder, $area);
    }

    /**
     * Remove existing button
     *
     * @param string $id
     * @return $this
     */
    protected function _removeButton($id)
    {
        foreach ($this->_buttons as $level => $buttons) {
            if (isset($buttons[$id])) {
                unset($this->_buttons[$level][$id]);
            }
        }
        return $this;
    }

    /**
     * Public wrapper for the _removeButton() method
     *
     * @param string $id
     * @return $this
     */
    public function removeButton($id)
    {
        return $this->_removeButton($id);
    }

    /**
     * Update specified button property
     *
     * @param string $id
     * @param string $key
     * @param mixed $data
     * @return $this
     */
    protected function _updateButton($id, $key, $data)
    {
        foreach ($this->_buttons as $level => $buttons) {
            if (isset($buttons[$id])) {
                if (!empty($key)) {
                    if ($child = $this->getChild($id . '_button')) {
                        $child->setData($key, $data);
                    }
                    if ($key == 'level') {
                        $this->_buttons[$data][$id] = $this->_buttons[$level][$id];
                        unset($this->_buttons[$level][$id]);
                    } else {
                        $this->_buttons[$level][$id][$key] = $data;
                    }
                } else {
                    $this->_buttons[$level][$id] = $data;
                }
                break;
            }
        }
        return $this;
    }

    /**
     * Public wrapper for protected _updateButton method
     *
     * @param string $id
     * @param string $key
     * @param mixed $data
     * @return $this
     */
    public function updateButton($id, $key, $data)
    {
        return $this->_updateButton($id, $key, $data);
    }

    #[\Override]
    protected function _prepareLayout()
    {
        foreach ($this->_buttons as $buttons) {
            foreach ($buttons as $id => $data) {
                $childId = $this->_prepareButtonBlockId($id);
                $this->_addButtonChildBlock($childId);
            }
        }
        return parent::_prepareLayout();
    }

    /**
     * Prepare block id for button's id
     *
     * @param string $id
     * @return string
     */
    protected function _prepareButtonBlockId($id)
    {
        return $id . '_button';
    }

    /**
     * Adding child block with specified child's id.
     *
     * @param string $childId
     * @return Mage_Adminhtml_Block_Widget_Button
     */
    protected function _addButtonChildBlock($childId)
    {
        $block = $this->getLayout()->createBlock('adminhtml/widget_button');
        $this->setChild($childId, $block);
        return $block;
    }

    /**
     * Produce buttons HTML
     *
     * @param string $area
     * @return string
     */
    public function getButtonsHtml($area = null)
    {
        $out = '';
        foreach ($this->_buttons as $cachedButtons) {
            $buttons = [];
            foreach ($cachedButtons as $id => $data) {
                $buttons[$data['sort_order']]['id'] = $id;
                $buttons[$data['sort_order']]['data'] = $data;
            }
            ksort($buttons);
            foreach ($buttons as $button) {
                $id = $button['id'];
                $data = $button['data'];
                if ($area && isset($data['area']) && ($area != $data['area'])) {
                    continue;
                }
                $childId = $this->_prepareButtonBlockId($id);
                $child = $this->getChild($childId);

                if (!$child) {
                    $child = $this->_addButtonChildBlock($childId);
                }
                if (isset($data['name'])) {
                    $data['element_name'] = $data['name'];
                }
                $child->setData($data);

                $out .= $this->getChildHtml($childId);
            }
        }
        return $out;
    }

    /**
     * Get header text
     *
     * @return string
     */
    public function getHeaderText()
    {
        return $this->_headerText;
    }

    /**
     * Get header CSS class
     *
     * @return string
     */
    public function getHeaderCssClass()
    {
        return 'head-' . strtr($this->_controller, '_', '-');
    }

    /**
     * Get header HTML
     *
     * @return string
     */
    public function getHeaderHtml()
    {
        return '<h3 class="' . $this->getHeaderCssClass() . '">' . $this->getHeaderText() . '</h3>';
    }

    /**
     * Check if there's anything to display in footer
     *
     * @return bool
     */
    public function hasFooterButtons()
    {
        foreach ($this->_buttons as $buttons) {
            foreach ($buttons as $data) {
                if (isset($data['area']) && ($data['area'] == 'footer')) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Prepare html output
     *
     * @return string
     */
    #[\Override]
    protected function _toHtml()
    {
        Mage::dispatchEvent('adminhtml_widget_container_html_before', ['block' => $this]);
        return parent::_toHtml();
    }
}
