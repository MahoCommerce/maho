<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Widget
 */

declare(strict_types=1);

/**
 * Widget Instance block reference chooser
 */
class Mage_Widget_Block_Adminhtml_Widget_Instance_Edit_Chooser_Block extends Mage_Adminhtml_Block_Widget
{
    protected \SimpleXMLElement|false|null $_layoutHandlesXml = null;

    /**
     * @var \Maho\Simplexml\Element[]
     */
    protected $_layoutHandleUpdates = [];

    /**
     * @var SimpleXMLElement
     */
    protected $_layoutHandleUpdatesXml = null;

    /** @var list<string> */
    protected array $_layoutHandle = [];

    /** @var array<int|string, string|array{value: string, label: string}> the labels of the blocks by block name, after a first empty option */
    protected array $_blocks = [];

    /** @var list<string> */
    protected array $_allowedBlocks = [];

    /**
     * Setter
     *
     * @param list<string> $allowedBlocks
     */
    public function setAllowedBlocks(array $allowedBlocks): static
    {
        $this->_allowedBlocks = $allowedBlocks;
        return $this;
    }

    /**
     * Add allowed block
     *
     * @param string $block
     * @return $this
     */
    public function addAllowedBlock($block)
    {
        $this->_allowedBlocks[] = $block;
        return $this;
    }

    /**
     * Getter
     *
     * @return list<string>
     */
    public function getAllowedBlocks(): array
    {
        return $this->_allowedBlocks;
    }

    /**
     * Setter
     * If string given exlopde to array by ',' delimiter
     *
     * @param string|list<string> $layoutHandle
     */
    public function setLayoutHandle(string|array $layoutHandle): static
    {
        if (is_string($layoutHandle)) {
            $layoutHandle = explode(',', $layoutHandle);
        }
        $this->_layoutHandle = array_merge(['default'], $layoutHandle);
        return $this;
    }

    /**
     * Getter
     *
     * @return list<string>
     */
    public function getLayoutHandle(): array
    {
        return $this->_layoutHandle;
    }

    /**
     * Getter
     *
     * @return string
     */
    #[\Override]
    public function getArea()
    {
        if (!$this->_getData('area')) {
            return Mage_Core_Model_Design_Package::DEFAULT_AREA;
        }
        return $this->_getData('area');
    }

    /**
     * Getter
     *
     * @return string
     */
    public function getPackage()
    {
        if (!$this->_getData('package')) {
            return Mage_Core_Model_Design_Package::DEFAULT_PACKAGE;
        }
        return $this->_getData('package');
    }

    /**
     * Getter
     *
     * @return string
     */
    public function getTheme()
    {
        if (!$this->_getData('theme')) {
            return Mage_Core_Model_Design_Package::DEFAULT_THEME;
        }
        return $this->_getData('theme');
    }

    /**
     * Prepare html output
     *
     * @return string
     */
    #[\Override]
    protected function _toHtml()
    {
        $selectBlock = $this->getLayout()->createBlock('core/html_select')
            ->setName('block')
            ->setClass('required-entry select')
            ->setExtraParams('onchange="WidgetInstance.loadSelectBoxByType(\'block_template\','
                . ' this.closest(\'div.group_container\'), this.value)"')
            ->setOptions($this->getBlocks())
            ->setValue($this->getSelected());
        return parent::_toHtml() . $selectBlock->toHtml();
    }

    /**
     * Retrieve blocks array
     *
     * @return array<int|string, string|array{value: string, label: string}> the labels of the blocks by block name, after a first empty option
     */
    public function getBlocks(): array
    {
        if (empty($this->_blocks)) {
            $update = Mage::getModel('core/layout')->getUpdate();
            $this->_layoutHandlesXml = $update->getFileLayoutUpdatesXml(
                $this->getArea(),
                $this->getPackage(),
                $this->getTheme(),
            );
            $this->_collectLayoutHandles();
            $this->_collectBlocks();
            array_unshift($this->_blocks, [
                'value' => '',
                'label' => Mage::helper('widget')->__('-- Please Select --'),
            ]);
        }
        return $this->_blocks;
    }

    /**
     * Merging layout handles and create xml of merged layout handles
     */
    protected function _collectLayoutHandles(): void
    {
        foreach ($this->getLayoutHandle() as $handle) {
            $this->_mergeLayoutHandles($handle);
        }
        $updatesStr = '<' . '?xml version="1.0"?' . '><layout>' . implode('', $this->_layoutHandleUpdates) . '</layout>';
        $this->_layoutHandleUpdatesXml = simplexml_load_string($updatesStr, \Maho\Simplexml\Element::class);
    }

    /**
     * Adding layout handle that specified in node 'update' to general layout handles
     *
     * @param string $handle
     */
    public function _mergeLayoutHandles($handle): void
    {
        foreach ($this->_layoutHandlesXml->{$handle} as $updateXml) {
            foreach ($updateXml->children() as $child) {
                if (strtolower($child->getName()) == 'update' && isset($child['handle'])) {
                    $this->_mergeLayoutHandles((string) $child['handle']);
                }
            }
            $this->_layoutHandleUpdates[] = $updateXml->asNiceXml();
        }
    }

    /**
     * Filter and collect blocks into array
     */
    protected function _collectBlocks(): void
    {
        if ($blocks = $this->_layoutHandleUpdatesXml->xpath('//block/label/..')) {
            /** @var Mage_Core_Model_Layout_Element $block */
            foreach ($blocks as $block) {
                if ((string) $block->getAttribute('name') && $this->_filterBlock($block)) {
                    $helper = Mage::helper(Mage_Core_Model_Layout::findTranslationModuleName($block));
                    $this->_blocks[(string) $block->getAttribute('name')] = $helper->__((string) $block->label);
                }
            }
        }
        asort($this->_blocks, SORT_STRING);
    }

    /**
     * Check whether given block match allowed block types
     *
     * @param Mage_Core_Model_Layout_Element $block
     * @return bool
     */
    protected function _filterBlock($block)
    {
        if (!$this->getAllowedBlocks()) {
            return true;
        }
        if (in_array((string) $block->getAttribute('name'), $this->getAllowedBlocks())) {
            return true;
        }
        return false;
    }

    public function setArea(?string $value): static
    {
        return $this->setData('area', $value);
    }

    public function setPackage(?string $value): static
    {
        return $this->setData('package', $value);
    }

    public function getSelected(): ?string
    {
        $value = $this->getData('selected');
        return $value === null ? null : (string) $value;
    }

    public function setSelected(?string $value): static
    {
        return $this->setData('selected', $value);
    }

    public function setTheme(?string $value): static
    {
        return $this->setData('theme', $value);
    }
}
