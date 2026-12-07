<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

abstract class Mage_Adminhtml_Block_Sales_Order_Create_Form_Abstract extends Mage_Adminhtml_Block_Sales_Order_Create_Abstract
{
    /**
     * Data Form object
     */
    protected ?\Maho\Data\Form $_form = null;

    /**
     * Prepare global layout
     * Add renderers to \Maho\Data\Form
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        parent::_prepareLayout();

        $renderer = $this->getLayout()->createBlock('adminhtml/widget_form_renderer_element');
        if ($renderer instanceof \Maho\Data\Form\Element\Renderer\RendererInterface) {
            \Maho\Data\Form::setElementRenderer($renderer);
        }

        $renderer = $this->getLayout()->createBlock('adminhtml/widget_form_renderer_fieldset');
        if ($renderer instanceof \Maho\Data\Form\Element\Renderer\RendererInterface) {
            \Maho\Data\Form::setFieldsetRenderer($renderer);
        }

        $renderer = $this->getLayout()->createBlock('adminhtml/widget_form_renderer_fieldset_element');
        if ($renderer instanceof \Maho\Data\Form\Element\Renderer\RendererInterface) {
            \Maho\Data\Form::setFieldsetElementRenderer($renderer);
        }

        return $this;
    }

    /**
     * Return Form object
     */
    public function getForm(): \Maho\Data\Form
    {
        if (is_null($this->_form)) {
            $this->_form = new \Maho\Data\Form();
            $this->_prepareForm();
        }

        return $this->_form;
    }

    /**
     * Prepare Form and add elements to form
     *
     * @return Mage_Adminhtml_Block_Sales_Order_Create_Form_Abstract
     */
    abstract protected function _prepareForm(): Mage_Adminhtml_Block_Sales_Order_Create_Form_Abstract|static;

    /**
     * Return array of additional form element types by type
     *
     * @return array<string, string> the element class of each extra input type, by input type
     */
    protected function _getAdditionalFormElementTypes(): array
    {
        return [
            'file'      => Mage::getConfig()->getBlockClassName('adminhtml/customer_form_element_file'),
            'image'     => Mage::getConfig()->getBlockClassName('adminhtml/customer_form_element_image'),
            'boolean'   => Mage::getConfig()->getBlockClassName('adminhtml/customer_form_element_boolean'),
        ];
    }

    /**
     * Return array of additional form element renderers by element id
     *
     * @return array<string, \Maho\Data\Form\Element\Renderer\RendererInterface|false> the renderer of each extra input type, by input type
     */
    protected function _getAdditionalFormElementRenderers(): array
    {
        return [
            'region'    => $this->getLayout()->createBlock('adminhtml/customer_edit_renderer_region'),
        ];
    }

    /**
     * Add additional data to form element
     */
    protected function _addAdditionalFormElementData(\Maho\Data\Form\Element\AbstractElement $element): Mage_Adminhtml_Block_Sales_Order_Create_Form_Abstract
    {
        return $this;
    }

    /**
     * Add rendering EAV attributes to Form element
     *
     * @param array<string, Mage_Customer_Model_Attribute> $attributes the attributes, by attribute code
     */
    protected function _addAttributesToForm(array $attributes, \Maho\Data\Form\AbstractForm $form): static
    {
        // add additional form types
        $types = $this->_getAdditionalFormElementTypes();
        foreach ($types as $type => $className) {
            $form->addType($type, $className);
        }
        $renderers = $this->_getAdditionalFormElementRenderers();

        foreach ($attributes as $attribute) {
            /** @var Mage_Customer_Model_Attribute $attribute */
            if (!$attribute->getIsVisible()) {
                continue;
            }
            $attribute->setStoreId(Mage::getSingleton('adminhtml/session_quote')->getStoreId());
            $inputType = $attribute->getFrontend()->getInputType();

            if ($inputType) {
                $class = (string) $attribute->getFrontend()->getClass();
                // The form always shows the field, so it cannot require a field that a condition can hide
                $hasCondition = $attribute->getDependsOn() !== null || $attribute->getRequiredWhen() !== null;
                if ($hasCondition) {
                    $class = implode(' ', array_diff(explode(' ', $class), ['required-entry']));
                }
                $element = $form->addField($attribute->getAttributeCode(), $inputType, [
                    'name'      => $attribute->getAttributeCode(),
                    'label'     => $this->__($attribute->getFrontendLabel() ?? $attribute->getStoreLabel()),
                    'class'     => $class,
                    'required'  => $attribute->getIsRequired() && !$hasCondition,
                    'note'      => $this->escapeHtml($this->__($attribute->getNote())),
                ]);
                if ($inputType == 'multiline') {
                    $element->setLineCount((int) $attribute->getMultilineCount());
                }
                $element->setEntityAttribute($attribute);
                $this->_addAdditionalFormElementData($element);

                if (!empty($renderers[$attribute->getAttributeCode()])) {
                    $element->setRenderer($renderers[$attribute->getAttributeCode()]);
                }

                if ($inputType == 'select' || $inputType == 'multiselect') {
                    $element->setValues($attribute->getFrontend()->getSelectOptions());
                } elseif ($inputType == 'date') {
                    $format = Mage::app()->getLocale()->getDateFormat(Mage_Core_Model_Locale::FORMAT_TYPE_SHORT);
                    $element->setFormat($format);
                }
            }
        }

        return $this;
    }

    /**
     * Return Form Elements values
     *
     * @return array<string, mixed>
     */
    public function getFormValues(): array
    {
        return [];
    }
}
