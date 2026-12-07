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
 * Widget Instance Properties tab block
 *
 * @phpstan-import-type WidgetParameters from Mage_Widget_Model_Widget_Instance
 */
class Mage_Widget_Block_Adminhtml_Widget_Instance_Edit_Tab_Properties extends Mage_Widget_Block_Adminhtml_Widget_Options implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    /**
     * Prepare label for tab
     */
    #[\Override]
    public function getTabLabel(): string
    {
        return Mage::helper('widget')->__('Widget Options');
    }

    /**
     * Prepare title for tab
     */
    #[\Override]
    public function getTabTitle(): string
    {
        return Mage::helper('widget')->__('Widget Options');
    }

    /**
     * Returns status flag about this tab can be showen or not
     */
    #[\Override]
    public function canShowTab(): bool
    {
        return $this->getWidgetInstance()->isCompleteToCreate();
    }

    /**
     * Returns status flag about this tab hidden or not
     *
     * @return false
     */
    #[\Override]
    public function isHidden(): bool
    {
        return false;
    }

    /**
     * Getter
     *
     * @return Mage_Widget_Model_Widget_Instance
     */
    public function getWidgetInstance(): ?Mage_Widget_Model_Widget_Instance
    {
        return Mage::registry('current_widget_instance');
    }

    /**
     * Prepare block children and data.
     * Set widget type and widget parameters if available
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->setWidgetType($this->getWidgetInstance()->getType())
            ->setWidgetValues($this->getWidgetInstance()->getWidgetParameters());
        return parent::_prepareLayout();
    }

    /**
     * Add field to Options form based on option configuration
     *
     * @param Maho\DataObject|null $parameter
     * @return \Maho\Data\Form\Element\AbstractElement|false
     */
    #[\Override]
    protected function _addField($parameter): \Maho\Data\Form\Element\AbstractElement|false
    {
        if ($parameter->getKey() != 'template') {
            return parent::_addField($parameter);
        }
        return false;
    }

    public function setWidgetType(?string $value): static
    {
        return $this->setData('widget_type', $value);
    }

    /**
     * @param WidgetParameters|null $value
     */
    public function setWidgetValues(?array $value): static
    {
        return $this->setData('widget_values', $value);
    }
}
