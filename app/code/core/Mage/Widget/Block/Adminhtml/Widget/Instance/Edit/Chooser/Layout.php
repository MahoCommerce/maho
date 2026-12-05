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
 * Widget Instance layouts chooser
 */
class Mage_Widget_Block_Adminhtml_Widget_Instance_Edit_Chooser_Layout extends Mage_Adminhtml_Block_Widget
{
    /** @var array<string, string> */
    protected array $_layoutHandles = [];

    /**
     * layout handles wildcar patterns
     *
     * @var list<string>
     */
    protected array $_layoutHandlePatterns = [
        '^default$',
        '^catalog_category_*',
        '^catalog_product_*',
        '^PRODUCT_*',
    ];

    /**
     * Add not allowed layout handle pattern
     *
     * @param string $pattern
     * @return $this
     */
    public function addLayoutHandlePattern($pattern)
    {
        $this->_layoutHandlePatterns[] = $pattern;
        return $this;
    }

    /**
     * Getter
     *
     * @return list<string>
     */
    public function getLayoutHandlePatterns(): array
    {
        return $this->_layoutHandlePatterns;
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
            ->setName($this->getSelectName())
            ->setId('layout_handle')
            ->setClass('required-entry select')
            ->setExtraParams("onchange=\"WidgetInstance.loadSelectBoxByType(\'block_reference\', "
                            . "this.closest(\'div.pages\'), this.value)\"")
            ->setOptions($this->getLayoutHandles(
                $this->getArea(),
                $this->getPackage(),
                $this->getTheme(),
            ));
        return parent::_toHtml() . $selectBlock->toHtml();
    }

    /**
     * Retrieve layout handles
     *
     * @return array<string, string>
     */
    public function getLayoutHandles(string $area, string $package, string $theme): array
    {
        if (empty($this->_layoutHandles)) {
            /** @var Mage_Core_Model_Layout_Update $update */
            $update = Mage::getModel('core/layout')->getUpdate();
            $this->_layoutHandles[''] = Mage::helper('widget')->__('-- Please Select --');
            $this->_collectLayoutHandles($update->getFileLayoutUpdatesXml($area, $package, $theme));
        }
        return $this->_layoutHandles;
    }

    /**
     * Filter and collect layout handles into array
     *
     * @param SimpleXMLElement $layoutHandles
     */
    protected function _collectLayoutHandles($layoutHandles): void
    {
        if ($layoutHandlesArr = $layoutHandles->xpath('/*/*/label/..')) {
            /** @var \Maho\Simplexml\Element $node */
            foreach ($layoutHandlesArr as $node) {
                if ($this->_filterLayoutHandle($node->getName())) {
                    $helper = Mage::helper(Mage_Core_Model_Layout::findTranslationModuleName($node));
                    $this->_layoutHandles[$node->getName()] = $this->helper('core')->jsQuoteEscape(
                        $helper->__((string) $node->label),
                    );
                }
            }
            asort($this->_layoutHandles, SORT_STRING);
        }
    }

    /**
     * Check if given layout handle allowed (do not match not allowed patterns)
     *
     * @param string $layoutHandle
     * @return bool
     */
    protected function _filterLayoutHandle($layoutHandle)
    {
        $wildCard = '/(' . implode(')|(', $this->getLayoutHandlePatterns()) . ')/';
        if (preg_match($wildCard, $layoutHandle)) {
            return false;
        }
        return true;
    }

    public function setArea(?string $value): static
    {
        return $this->setData('area', $value);
    }

    public function setPackage(?string $value): static
    {
        return $this->setData('package', $value);
    }

    public function getSelectName(): ?string
    {
        $value = $this->getData('select_name');
        return $value === null ? null : (string) $value;
    }

    public function setSelectName(?string $value): static
    {
        return $this->setData('select_name', $value);
    }

    public function setTheme(?string $value): static
    {
        return $this->setData('theme', $value);
    }
}
