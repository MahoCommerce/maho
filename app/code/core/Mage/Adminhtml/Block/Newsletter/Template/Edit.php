<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Newsletter_Template_Edit extends Mage_Adminhtml_Block_Widget
{
    /**
     * Edit Block model
     */
    protected bool $_editMode = false;

    /**
     * Retrieve template object
     */
    public function getModel(): ?Mage_Newsletter_Model_Template
    {
        return Mage::registry('_current_template');
    }

    #[\Override]
    protected function _prepareLayout(): static
    {
        // The page builder edits a builder template, whatever the setting of the CMS editor
        $head = $this->getLayout()->getBlock('head');
        if ($head instanceof Mage_Page_Block_Html_Head
            && (Mage::getSingleton('cms/wysiwyg_config')->isEnabled() || $this->getModel()?->isBuilder())
        ) {
            $head->setCanLoadWysiwyg(true);
        }

        $this->setChild(
            'back_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('newsletter')->__('Back'),
                    'onclick'   => "window.location.href = '" . $this->getUrl('*/*') . "'",
                    'class'     => 'back',
                ]),
        );

        $this->setChild(
            'reset_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('newsletter')->__('Reset'),
                    'onclick'   => 'window.location.href = window.location.href',
                ]),
        );

        $this->setChild(
            'to_plain_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('newsletter')->__('Convert to Plain Text'),
                    'onclick'   => 'templateControl.stripTags();',
                    'id'        => 'convert_button',
                    'class'     => 'task',
                ]),
        );

        $this->setChild(
            'to_builder_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('adminhtml')->__('Convert to Email Builder'),
                    'onclick'   => 'templateControl.convertToBuilder();',
                    'id'        => 'convert_to_builder_button',
                    'style'     => 'display:none',
                ]),
        );

        $this->setChild(
            'to_html_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('newsletter')->__('Return HTML Version'),
                    'onclick'   => 'templateControl.unStripTags();',
                    'id'        => 'convert_button_back',
                    'style'     => 'display:none',
                    'class'     => 'task',
                ]),
        );

        $this->setChild(
            'save_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('newsletter')->__('Save'),
                    'onclick'   => 'templateControl.save();',
                    'class'     => 'save',
                ]),
        );

        $this->setChild(
            'save_as_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('newsletter')->__('Save As'),
                    'onclick'   => 'templateControl.saveAs();',
                    'class'     => 'save',
                ]),
        );

        $this->setChild(
            'preview_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('newsletter')->__('Preview Template'),
                    'onclick'   => 'templateControl.preview();',
                    'class'     => 'task',
                ]),
        );

        $this->setChild(
            'delete_button',
            $this->getLayout()->createBlock('adminhtml/widget_button')
                ->setData([
                    'label'     => Mage::helper('newsletter')->__('Delete'),
                    'onclick'   => 'templateControl.deleteTemplate();',
                    'class'     => 'delete',
                ]),
        );

        return parent::_prepareLayout();
    }

    public function getBackButtonHtml(): string
    {
        return $this->getChildHtml('back_button');
    }

    public function getResetButtonHtml(): string
    {
        return $this->getChildHtml('reset_button');
    }

    /**
     * Retrieve Convert To Plain Button HTML
     */
    public function getToPlainButtonHtml(): string
    {
        return $this->getChildHtml('to_plain_button');
    }

    /**
     * Retrieve Convert to HTML Button HTML
     */
    public function getToHtmlButtonHtml(): string
    {
        return $this->getChildHtml('to_html_button');
    }

    public function getToBuilderButtonHtml(): string
    {
        return $this->getChildHtml('to_builder_button');
    }

    public function getSaveButtonHtml(): string
    {
        return $this->getChildHtml('save_button');
    }

    public function getPreviewButtonHtml(): string
    {
        return $this->getChildHtml('preview_button');
    }

    public function getDeleteButtonHtml(): string
    {
        return $this->getChildHtml('delete_button');
    }

    public function getSaveAsButtonHtml(): string
    {
        return $this->getChildHtml('save_as_button');
    }

    /**
     * Set edit flag for block
     */
    public function setEditMode(bool $value = true): static
    {
        $this->_editMode = (bool) $value;
        return $this;
    }

    /**
     * Return edit flag for block
     */
    public function getEditMode(): bool
    {
        return $this->_editMode;
    }

    /**
     * Return header text for form
     */
    public function getHeaderText(): string
    {
        if ($this->getEditMode()) {
            return Mage::helper('newsletter')->__('Edit Newsletter Template');
        }
        return  Mage::helper('newsletter')->__('New Newsletter Template');
    }

    /**
     * Return form block HTML
     */
    public function getForm(): string
    {
        return $this->getLayout()
            ->createBlock('adminhtml/newsletter_template_edit_form')
            ->toHtml();
    }

    public function getJsTemplateName(): string
    {
        $templateCode = $this->getModel()->getTemplateCode();
        if ($templateCode === null) {
            return '';
        }
        return addcslashes((string) $this->escapeHtml($templateCode), "\"\r\n\\");
    }

    /**
     * Return action url for form
     */
    public function getSaveUrl(): string
    {
        return $this->getUrl('*/*/save');
    }

    /**
     * Return preview action url for form
     */
    public function getPreviewUrl(): string
    {
        return $this->getUrl('*/*/preview');
    }

    /**
     * Check Template Type is Plain Text
     */
    public function isTextType(): bool
    {
        return $this->getModel()->isPlain();
    }

    /**
     * The template type that the Preview Template window renders, before a type change in the form.
     */
    public function getPreviewType(): int
    {
        return $this->getModel()->getType() ?? Mage_Core_Model_Template::TYPE_HTML;
    }

    /**
     * Return delete url for customer group
     */
    public function getDeleteUrl(): string
    {
        return $this->getUrl('*/*/delete', ['id' => $this->getRequest()->getParam('id')]);
    }

    public function getSaveAsFlag(): string
    {
        return $this->getRequest()->getParam('_save_as_flag') ? '1' : '';
    }

    /**
     * Getter for single store mode check
     */
    protected function isSingleStoreMode(): bool
    {
        return Mage::app()->isSingleStoreMode();
    }

    /**
     * Getter for id of current store (the only one in single-store mode and current in multi-stores mode)
     */
    protected function getStoreId(): int
    {
        return (int) Mage::app()->getStore(true)->getId();
    }
}
