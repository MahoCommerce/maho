<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Widget_Form extends Mage_Adminhtml_Block_Widget
{
    /**
     * Form Object
     *
     * @var \Maho\Data\Form
     */
    protected $_form;

    /**
     * Class constructor
     */
    #[\Override]
    protected function _construct()
    {
        parent::_construct();
        $this->setTemplate('widget/form.phtml');
        $this->setDestElementId('edit_form');
        $this->setShowGlobalIcon(false);
    }

    /**
     * Preparing global layout
     *
     * You can redefine this method in child classes for changin layout
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout()
    {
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

        return parent::_prepareLayout();
    }

    /**
     * Get form object
     *
     * @return \Maho\Data\Form
     */
    public function getForm()
    {
        return $this->_form;
    }

    /**
     * Get form HTML
     *
     * @return string
     */
    public function getFormHtml()
    {
        if (is_object($this->getForm())) {
            return $this->getForm()->getHtml();
        }
        return '';
    }

    /**
     * Set form object
     *
     * @return $this
     */
    public function setForm(\Maho\Data\Form $form)
    {
        $this->_form = $form;
        $this->_form->setParent($this);
        $this->_form->setBaseUrl(Mage::getBaseUrl());
        return $this;
    }

    /**
     * Prepare form before rendering HTML
     *
     * @return $this
     */
    protected function _prepareForm()
    {
        return $this;
    }

    /**
     * This method is called before rendering HTML
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeToHtml()
    {
        $this->_prepareForm();
        $this->_initFormValues();
        Mage::dispatchEvent(
            'adminhtml_block_widget_form_init_form_values_after',
            [
                'block' => $this,
                'form' => $this->getForm(),
            ],
        );
        return parent::_beforeToHtml();
    }

    #[\Override]
    protected function _afterToHtml($html)
    {
        return parent::_afterToHtml($html) . $this->getAttributeDependenceHtml();
    }

    /**
     * Return the script that shows each attribute field of the form only when the condition of its attribute is met,
     * and that marks an optional field as required while its required condition is met. A field that a condition
     * reads and that the form does not have, such as a field of another tab, takes its value from
     * getAttributeDependenceValues().
     */
    protected function getAttributeDependenceHtml(): string
    {
        $form = $this->getForm();
        if (!$form instanceof \Maho\Data\Form) {
            return '';
        }
        $htmlIds = [];
        foreach ($form->getAllElements() as $element) {
            $htmlIds[(string) $element->getId()] = (string) $element->getHtmlId();
        }
        /** @var Mage_Adminhtml_Block_Widget_Form_Element_Dependence|null $block */
        $block = null;
        $values = null;
        $keepDisabled = [];
        $required = [];
        foreach ($form->getAllElements() as $element) {
            $attribute = $element->getEntityAttribute();
            if (!$attribute instanceof Mage_Eav_Model_Entity_Attribute_Abstract) {
                continue;
            }
            $condition = $attribute->getDependsOn();
            $requiredWhen = $attribute->getIsRequired() ? null : $attribute->getRequiredWhen();
            if ($condition === null && $requiredWhen === null) {
                continue;
            }
            $block ??= $this->getLayout()->createBlock('adminhtml/widget_form_element_dependence');
            $code = (string) $element->getId();
            $block->addFieldMap($htmlIds[$code], $code);
            if ($condition !== null) {
                $block->setRawFieldDependence($code, $condition);
                if ($element->getDisabled()) {
                    $keepDisabled[] = $htmlIds[$code];
                }
            }
            if ($requiredWhen !== null) {
                $required[$code] = $requiredWhen;
            }
            foreach (array_unique([...\Maho\Data\Form\Condition::fields($condition ?? []), ...\Maho\Data\Form\Condition::fields($requiredWhen ?? [])]) as $field) {
                if (isset($htmlIds[$field])) {
                    $block->addFieldMap($htmlIds[$field], $field);
                    continue;
                }
                $values ??= $this->getAttributeDependenceValues();
                $value = $values[$field] ?? null;
                if ($value !== null && $value !== '') {
                    $block->addFieldValue($field, \Maho\Data\Form\Condition::fieldValues($value));
                }
            }
        }
        return $block?->addConfigOption('keep_disabled', $keepDisabled)
            ->addConfigOption('required', (object) $required)
            ->toHtml() ?? '';
    }

    /**
     * Return the values of the record that the form edits, for the conditions of its attribute fields.
     *
     * @return array<string, mixed>
     */
    protected function getAttributeDependenceValues(): array
    {
        return $this->getData('attribute_dependence_values') ?? $this->getForm()?->getDataObject()?->getData() ?? [];
    }

    /**
     * Initialize form fields values
     * Method will be called after prepareForm and can be used for field values initialization
     *
     * @return $this
     */
    protected function _initFormValues()
    {
        return $this;
    }

    /**
     * Set Fieldset to Form
     *
     * @param array<array-key, Mage_Eav_Model_Entity_Attribute_Abstract> $attributes attributes that are to be added
     * @param list<string> $exclude attributes that should be skipped
     */
    protected function _setFieldset(array $attributes, \Maho\Data\Form\Element\Fieldset $fieldset, array $exclude = []): void
    {
        $this->_addElementTypes($fieldset);
        foreach ($attributes as $attribute) {
            /** @var Mage_Eav_Model_Entity_Attribute $attribute */
            if (!$attribute || ($attribute->hasIsVisible() && !$attribute->getIsVisible())) {
                continue;
            }
            if (($inputType = $attribute->getFrontend()->getInputType())
                 && !in_array($attribute->getAttributeCode(), $exclude)
                 && ($inputType != 'media_image')
            ) {
                $fieldType      = $inputType;
                $rendererClass  = $attribute->getFrontend()->getInputRendererClass();
                if (!empty($rendererClass)) {
                    $fieldType  = $inputType . '_' . $attribute->getAttributeCode();
                    $fieldset->addType($fieldType, $rendererClass);
                }

                $element = $fieldset->addField(
                    $attribute->getAttributeCode(),
                    $fieldType,
                    [
                        'name'      => $attribute->getAttributeCode(),
                        'label'     => $attribute->getFrontend()->getLabel(),
                        'class'     => $attribute->getFrontend()->getClass(),
                        'required'  => $attribute->getIsRequired(),
                        'note'      => $this->escapeHtml($attribute->getNote()),
                    ],
                )
                ->setEntityAttribute($attribute);

                $element->setAfterElementHtml($this->_getAdditionalElementHtml($element));

                if ($inputType == 'select') {
                    $element->setValues($attribute->getSource()->getAllOptions(true, true));
                } elseif ($inputType == 'multiselect') {
                    $element->setValues($attribute->getSource()->getAllOptions(false, true));
                    $element->setCanBeEmpty(true);
                } elseif ($inputType == 'date') {
                    $element->setFormat(Mage::app()->getLocale()->getDateFormatWithLongYear());
                } elseif ($inputType == 'datetime') {
                    $element->setTime(true);
                    $element->setStyle('width:50%;');
                    $element->setFormat(
                        Mage::app()->getLocale()->getDateTimeFormat(Mage_Core_Model_Locale::FORMAT_TYPE_SHORT),
                    );
                } elseif ($inputType == 'multiline') {
                    $element->setLineCount((int) $attribute->getMultilineCount());
                }
            }
        }
    }

    /**
     * Add new element type
     */
    protected function _addElementTypes(\Maho\Data\Form\AbstractForm $baseElement): void
    {
        $types = $this->_getAdditionalElementTypes();
        foreach ($types as $code => $className) {
            $baseElement->addType($code, $className);
        }
    }

    /**
     * Retrieve predefined additional element types
     *
     * @return array<string, string> the element class name by element type
     */
    protected function _getAdditionalElementTypes(): array
    {
        return [];
    }

    /**
     * @param \Maho\Data\Form\Element\AbstractElement $element
     * @return string
     */
    protected function _getAdditionalElementHtml($element)
    {
        return '';
    }

    protected function getStoreSwitcherRenderer(): Mage_Adminhtml_Block_Store_Switcher_Form_Renderer_Fieldset_Element
    {
        /** @var Mage_Adminhtml_Block_Store_Switcher_Form_Renderer_Fieldset_Element $renderer */
        $renderer = $this->getLayout()->createBlock('adminhtml/store_switcher_form_renderer_fieldset_element');
        return $renderer;
    }
}
