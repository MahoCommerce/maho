<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_System_Email_Template_Edit_Form extends Mage_Adminhtml_Block_Widget_Form
{
    /**
     * Add files to use dialog windows
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        parent::_prepareLayout();
        /** @var Mage_Page_Block_Html_Head $head */
        $head = $this->getLayout()->getBlock('head');
        if ($head && Mage::getSingleton('cms/wysiwyg_config')->isEnabled()) {
            $head->setCanLoadWysiwyg(false);
        }
        return $this;
    }

    /**
     * Add fields to form and create template info form
     */
    #[\Override]
    protected function _prepareForm(): static
    {
        $form = new \Maho\Data\Form();

        $fieldset = $form->addFieldset('base_fieldset', [
            'legend' => Mage::helper('adminhtml')->__('Template Information'),
            'class' => 'fieldset-wide',
        ]);

        $templateId = $this->getEmailTemplate()->getId();
        if ($templateId) {
            $fieldset->addField('used_currently_for', 'label', [
                'label' => Mage::helper('adminhtml')->__('Used Currently For'),
                'container_id' => 'used_currently_for',
                'after_element_html'
                    => '<script>'
                    . ($this->getEmailTemplate()->getSystemConfigPathsWhereUsedCurrently()
                        ? '' : 'document.getElementById(\'' . 'used_currently_for' . '\').style.display = \'none\'; ')
                    . '</script>',
            ]);
        }

        if (!$templateId) {
            $fieldset->addField('used_default_for', 'label', [
                'label' => Mage::helper('adminhtml')->__('Used as Default For'),
                'container_id' => 'used_default_for',
                'after_element_html'
                    => '<script>'
                    . ((bool) $this->getEmailTemplate()->getOrigTemplateCode()
                        ? '' : 'document.getElementById(\'' . 'used_default_for' . '\').style.display = \'none\'; ')
                    . '</script>',
            ]);
        }

        $fieldset->addField('template_code', 'text', [
            'name' => 'template_code',
            'label' => Mage::helper('adminhtml')->__('Template Name'),
            'required' => true,

        ]);

        $fieldset->addField('template_subject', 'text', [
            'name' => 'template_subject',
            'label' => Mage::helper('adminhtml')->__('Template Subject'),
            'required' => true,
        ]);

        $fieldset->addField('orig_template_variables', 'hidden', [
            'name' => 'orig_template_variables',
        ]);

        $fieldset->addField('variables', 'hidden', [
            'name' => 'variables',
            'value' => Mage::helper('core')->jsonEncode($this->getVariables()),
        ]);

        $fieldset->addField('template_variables', 'hidden', [
            'name' => 'template_variables',
        ]);

        $insertVariableButton = $this->getLayout()
            ->createBlock('adminhtml/widget_button', '', [
                'type' => 'button',
                'label' => Mage::helper('adminhtml')->__('Insert Variable...'),
                'onclick' => 'templateControl.openVariableChooser();return false;',
            ]);

        $fieldset->addField('insert_variable', 'note', [
            'text' => $insertVariableButton->toHtml(),
        ]);

        $fieldset->addField('template_text', 'textarea', [
            'name'      => 'template_text',
            'label'     => Mage::helper('adminhtml')->__('Template Content'),
            'title'     => Mage::helper('adminhtml')->__('Template Content'),
            'required'  => true,
            'style'     => 'height:24em;',
        ]);

        if (!$this->getEmailTemplate()->isPlain()) {
            $fieldset->addField('template_styles', 'textarea', [
                'name' => 'template_styles',
                'label' => Mage::helper('adminhtml')->__('Template Styles'),
                'data-code-editor' => 'css',
            ]);
        }

        if ($templateId) {
            $form->addValues($this->getEmailTemplate()->getData());
        }

        if ($values = Mage::getSingleton('adminhtml/session')->getData('email_template_form_data', true)) {
            $form->setValues($values);
        }

        $this->setForm($form);

        return parent::_prepareForm();
    }

    /**
     * Return current email template model
     *
     * @return Mage_Core_Model_Email_Template
     */
    public function getEmailTemplate(): ?Mage_Core_Model_Email_Template
    {
        return Mage::registry('current_email_template');
    }

    /**
     * Retrieve variables to insert into email
     *
     * @return list<array<string, mixed>> the groups of variables that the insert variable dialog shows, each with its label and its variables
     */
    public function getVariables(): array
    {
        $variables = [];
        $variables[] = Mage::getModel('core/source_email_variables')
            ->toOptionArray(true);
        $customVariables = Mage::getModel('core/variable')
            ->getVariablesOptionArray(true);
        if ($customVariables) {
            $variables[] = $customVariables;
        }
        /** @var Mage_Core_Model_Email_Template $template */
        $template = Mage::registry('current_email_template');
        if ($template->getId() && $templateVariables = $template->getVariablesOptionArray(true)) {
            $variables[] = $templateVariables;
        }
        return $variables;
    }
}
