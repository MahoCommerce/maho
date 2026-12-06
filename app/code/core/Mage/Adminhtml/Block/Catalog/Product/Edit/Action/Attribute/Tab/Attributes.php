<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Catalog_Product_Edit_Action_Attribute_Tab_Attributes extends Mage_Adminhtml_Block_Catalog_Form implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setShowGlobalIcon(true);
    }

    /**
     * @return $this
     */
    #[\Override]
    protected function _prepareForm(): static
    {
        $this->setFormExcludedFieldList([
            'tier_price','gallery', 'media_gallery', 'group_price',
        ]);
        Mage::dispatchEvent('adminhtml_catalog_product_form_prepare_excluded_field_list', ['object' => $this]);

        $form = new \Maho\Data\Form();
        $fieldset = $form->addFieldset('fields', ['legend' => Mage::helper('catalog')->__('Attributes')]);
        $attributes = $this->getAttributes();
        /**
         * Initialize product object as form property
         * for using it in elements generation
         */
        $form->setDataObject(Mage::getModel('catalog/product'));
        $this->_setFieldset($attributes, $fieldset, $this->getFormExcludedFieldList());
        $form->setFieldNameSuffix('attributes');
        $this->setForm($form);
        return $this;
    }

    /**
     * Retrieve attributes for product massupdate
     *
     * @return array<array-key, Mage_Eav_Model_Entity_Attribute>
     */
    public function getAttributes(): array
    {
        /** @var Mage_Adminhtml_Helper_Catalog_Product_Edit_Action_Attribute $helper */
        $helper = $this->helper('adminhtml/catalog_product_edit_action_attribute');
        return $helper->getAttributes()->getItems();
    }

    /**
     * Additional element types for product attributes
     */
    #[\Override]
    protected function _getAdditionalElementTypes(): array
    {
        return [
            'price' => Mage::getConfig()->getBlockClassName('adminhtml/catalog_product_helper_form_price'),
            'weight' => Mage::getConfig()->getBlockClassName('adminhtml/catalog_product_helper_form_weight'),
            'image' => Mage::getConfig()->getBlockClassName('adminhtml/catalog_product_helper_form_image'),
            'boolean' => Mage::getConfig()->getBlockClassName('adminhtml/catalog_product_helper_form_boolean'),
        ];
    }

    /**
     * Custom additional element html
     *
     * @param \Maho\Data\Form\Element\AbstractElement $element
     */
    #[\Override]
    protected function _getAdditionalElementHtml($element): string
    {
        // Add name attribute to checkboxes that correspond to multiselect elements
        $nameAttributeHtml = ($element->getExtType() === 'multiple') ? 'name="' . $element->getId() . '_checkbox"'
            : '';
        return '<span class="attribute-change-checkbox"><input type="checkbox" id="' . $element->getId()
             . '-checkbox" ' . $nameAttributeHtml . ' onclick="toggleFieldEditMode(this, \'' . $element->getId()
             . '\')" /><label for="' . $element->getId() . '-checkbox">' . Mage::helper('catalog')->__('Change')
             . '</label></span>
                <script>initDisableFields(\'' . $element->getId() . '\')</script>';
    }

    /**
     * @return string
     */
    #[\Override]
    public function getTabLabel()
    {
        return Mage::helper('catalog')->__('Attributes');
    }

    /**
     * @return string
     */
    #[\Override]
    public function getTabTitle()
    {
        return Mage::helper('catalog')->__('Attributes');
    }

    /**
     * @return true
     */
    #[\Override]
    public function canShowTab(): bool
    {
        return true;
    }

    /**
     * @return false
     */
    #[\Override]
    public function isHidden(): bool
    {
        return false;
    }
}
