<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_System_Email_Template_Edit_Form extends Mage_Adminhtml_Block_Widget_Form
{
    /**
     * Add files to use dialog windows
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        parent::_prepareLayout();
        $head = $this->getLayout()->getBlock('head');
        // The page builder edits a builder template, whatever the setting of the CMS editor
        if ($head instanceof Mage_Page_Block_Html_Head) {
            $head->setCanLoadWysiwyg(!$this->getEmailTemplate()?->isPlain());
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

        $formData = Mage::getSingleton('adminhtml/session')->getData('email_template_form_data', true);
        // A new template starts in the email builder
        $type = (int) ($formData['template_type'] ?? ($templateId ? $this->getEmailTemplate()->getType() : Mage_Core_Model_Template::TYPE_BUILDER));
        if (!$this->getEmailTemplate()->isPlain()) {
            $fieldset->addField('template_type', 'select', [
                'name'      => 'template_type',
                'label'     => Mage::helper('adminhtml')->__('Format'),
                'values'    => [
                    Mage_Core_Model_Template::TYPE_BUILDER => Mage::helper('adminhtml')->__('Email Builder'),
                    Mage_Core_Model_Template::TYPE_HTML => Mage::helper('adminhtml')->__('HTML'),
                ],
                'value'     => $type === Mage_Core_Model_Template::TYPE_BUILDER ? $type : Mage_Core_Model_Template::TYPE_HTML,
                'note'      => Mage::helper('adminhtml')->__('The email builder lays out the email with the colors and fonts of the storefront theme. An HTML template holds the whole email.'),
            ]);
        }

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

        if ($this->getEmailTemplate()->isPlain()) {
            $fieldset->addField('template_text', 'textarea', [
                'name'      => 'template_text',
                'label'     => Mage::helper('adminhtml')->__('Template Content'),
                'title'     => Mage::helper('adminhtml')->__('Template Content'),
                'required'  => true,
                'style'     => 'height:24em;',
            ]);
        } else {
            $fieldset->addField('template_text', 'editor', [
                'name'      => 'template_text',
                'label'     => Mage::helper('adminhtml')->__('Template Content'),
                'title'     => Mage::helper('adminhtml')->__('Template Content'),
                'required'  => true,
                'style'     => 'height:36em;',
                'config'    => $this->getBuilderConfig($type === Mage_Core_Model_Template::TYPE_BUILDER),
            ]);
        }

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

        if ($formData) {
            $form->setValues($formData);
        }

        $this->setForm($form);

        return parent::_prepareForm();
    }

    /**
     * The config of the page builder for the content of the template. The rich text editor opens for a builder
     * template only: it cannot keep the layout of an HTML template, so an HTML template stays in the source view.
     */
    protected function getBuilderConfig(bool $isBuilder): \Maho\DataObject
    {
        return Mage::getSingleton('cms/wysiwyg_config')->getConfig([
            'enabled' => true,
            'hidden' => !$isBuilder,
            'email_builder' => true,
            // The Insert Variable button of the form lists the variables of the template
            'add_variables' => false,
            'add_widgets' => false,
            'add_slideshows' => false,
            ...Mage::helper('cms/preview')->getEditorConfig('email_template', $this->getEmailTemplate() ?? Mage::getModel('core/email_template')),
        ]);
    }

    /**
     * Return current email template model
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
