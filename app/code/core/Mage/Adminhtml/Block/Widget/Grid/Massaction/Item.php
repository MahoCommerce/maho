<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

/**
 * @phpstan-import-type AdditionalField from Mage_Adminhtml_Block_Widget_Grid_Massaction_Item_Additional_Interface
 * One action of the mass action select of a grid, with these keys.
 * - url: the URL that the grid posts the selected IDs to
 * - confirm: the question that the admin confirms before the action
 * - complete: the JavaScript that runs after the action
 * - group: the label of the option group of the action
 * - additional: the fields that the action shows after the select, or the block that gives them
 * @phpstan-type MassactionItem array{label: string, url: string, confirm?: string, complete?: string, selected?: bool, group?: string, additional?: string|Mage_Core_Block_Abstract|array<string, AdditionalField>}
 */
class Mage_Adminhtml_Block_Widget_Grid_Massaction_Item extends Mage_Adminhtml_Block_Widget
{
    protected ?Mage_Adminhtml_Block_Widget_Grid_Massaction_Abstract $_massaction = null;

    /**
     * Set parent massaction block
     *
     * @return $this
     */
    public function setMassaction(Mage_Adminhtml_Block_Widget_Grid_Massaction_Abstract $massaction): static
    {
        $this->_massaction = $massaction;
        return $this;
    }

    /**
     * Retrieve parent massaction block
     *
     * @return Mage_Adminhtml_Block_Widget_Grid_Massaction_Abstract
     */
    public function getMassaction(): ?\Mage_Adminhtml_Block_Widget_Grid_Massaction_Abstract
    {
        return $this->_massaction;
    }

    /**
     * Set additional action block for this item
     *
     * @param string|Mage_Core_Block_Abstract|array<mixed> $block
     * @return $this
     * @throws Mage_Core_Exception
     */
    public function setAdditionalActionBlock(array|Mage_Core_Block_Abstract|string|null $block): static
    {
        if (is_string($block)) {
            $block = $this->getLayout()->createBlock($block);
        } elseif (is_array($block)) {
            $block = $this->_createFromConfig($block);
        } elseif (!($block instanceof Mage_Core_Block_Abstract)) {
            Mage::throwException('Unknown block type');
        }

        $this->setChild('additional_action', $block);
        return $this;
    }

    /**
     * @param array<string, AdditionalField> $config
     */
    protected function _createFromConfig(array $config): Mage_Adminhtml_Block_Widget_Grid_Massaction_Item_Additional_Default
    {
        /** @var Mage_Adminhtml_Block_Widget_Grid_Massaction_Item_Additional_Default $block */
        $block = $this->getLayout()->createBlock('adminhtml/widget_grid_massaction_item_additional_default');
        $block->createFromConfiguration($config);
        return $block;
    }

    /**
     * Retrieve additional action block for this item
     *
     * @return Mage_Core_Block_Abstract
     */
    public function getAdditionalActionBlock(): ?Mage_Core_Block_Abstract
    {
        return $this->getChild('additional_action');
    }

    /**
     * Retrieve additional action block HTML for this item
     */
    public function getAdditionalActionBlockHtml(): string
    {
        return $this->getChildHtml('additional_action');
    }
}
