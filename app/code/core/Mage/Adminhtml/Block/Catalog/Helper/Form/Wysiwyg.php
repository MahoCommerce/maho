<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Helper_Form_Wysiwyg extends \Maho\Data\Form\Element\Textarea
{
    /**
     * The buttons are a toolbar on top of the textarea, in one container with it.
     */
    #[\Override]
    public function getElementHtml(): string
    {
        $buttons = $this->_getButtonsHtml();
        if ($buttons === '') {
            return parent::getElementHtml();
        }
        return '<div class="textarea-toolbar-field">' . $buttons . parent::getElementHtml() . '</div>';
    }

    #[\Override]
    public function getAfterElementHtml(): string
    {
        $html = parent::getAfterElementHtml();
        if ($this->getEntityAttribute()->getIsWysiwygEnabled()) {
            // The editor opens in a popup. This field never runs the WYSIWYG setup.
            $html .= Mage::helper('cms')->getSanitizePreviewHtml($this->getHtmlId(), 'catalog');
        }
        return $html;
    }

    protected function _getButtonsHtml(): string
    {
        $buttons = '';
        if ($this->getIsWysiwygEnabled()) {
            $wysiwygUrl = Mage::helper('adminhtml')->getUrl('*/*/wysiwyg', [
                'store_id' => Mage::getSingleton('cms/wysiwyg_config')->getStoreId(),
            ]);
            $buttons .= Mage::getSingleton('core/layout')
                ->createBlock('adminhtml/widget_button', '', [
                    'label'    => Mage::helper('catalog')->__('WYSIWYG Editor'),
                    'type'     => 'button',
                    'disabled' => $this->getDisabled() || $this->getReadonly(),
                    'class'    => 'btn-wysiwyg',
                    'onclick'  => "catalogWysiwygEditor.open('$wysiwygUrl', '{$this->getHtmlId()}')",
                ])->toHtml();
        }
        if ($this->getEntityAttribute()->getIsWysiwygEnabled()) {
            $validateUrl = Mage::getSingleton('adminhtml/url')->getUrl('*/cms_wysiwyg/validateHtml');
            $buttons .= Mage::getSingleton('core/layout')
                ->createBlock('adminhtml/widget_button', '', [
                    'label'    => Mage::helper('cms')->__('Validate HTML'),
                    'type'     => 'button',
                    'class'    => 'validate-html',
                    'onclick'  => "validateHtmlContent('{$this->getHtmlId()}', '$validateUrl');",
                ])->toHtml();
        }
        if ($buttons === '') {
            return '';
        }
        return '<div id="buttons' . $this->getHtmlId() . '" class="buttons-set textarea-toolbar">' . $buttons . '</div>';
    }

    /**
     * Check whether wysiwyg enabled or not
     */
    public function getIsWysiwygEnabled(): bool
    {
        if (Mage::helper('catalog')->isModuleEnabled('Mage_Cms')) {
            return (bool) (Mage::getSingleton('cms/wysiwyg_config')->isEnabled()
                && $this->getEntityAttribute()->getIsWysiwygEnabled());
        }

        return false;
    }
}
