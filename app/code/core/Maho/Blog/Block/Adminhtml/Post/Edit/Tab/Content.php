<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

class Maho_Blog_Block_Adminhtml_Post_Edit_Tab_Content extends Mage_Adminhtml_Block_Widget_Form implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    use Maho_Blog_Block_Adminhtml_Edit_AttributeFieldsTrait;

    #[\Override]
    protected function _prepareLayout(): static
    {
        parent::_prepareLayout();
        if (Mage::getSingleton('cms/wysiwyg_config')->isEnabled()) {
            $this->getLayout()->getBlock('head')->setCanLoadWysiwyg(true);
        }
        return $this;
    }

    #[\Override]
    protected function _prepareForm(): static
    {
        $model = Mage::registry('blog_post');

        $form = new \Maho\Data\Form();
        $form->setHtmlIdPrefix('post_');

        $fieldset = $form->addFieldset('blog_form', [
            'legend' => Mage::helper('blog')->__('General Information'),
            'class' => 'fieldset-wide',
        ]);

        if ($model->getEntityId()) {
            $fieldset->addField('entity_id', 'hidden', [
                'name' => 'entity_id',
            ]);
        }

        $fieldset->addField('title', 'text', [
            'label' => Mage::helper('blog')->__('Title'),
            'class' => 'required-entry',
            'required' => true,
            'name' => 'title',
        ]);

        $fieldset->addField('url_key', 'text', [
            'label' => Mage::helper('blog')->__('URL Key'),
            'name' => 'url_key',
        ]);

        $fieldset->addField('image', 'image', [
            'label' => Mage::helper('blog')->__('Image'),
            'name' => 'image',
            'required' => false,
            'base_url' => Mage::getBaseUrl('media') . 'blog/',
            'image_entity' => Maho_Blog_Model_Post_Image::ENTITY,
        ]);

        if (!Mage::app()->isSingleStoreMode()) {
            $field = $fieldset->addField('stores', 'multiselect', [
                'name' => 'stores[]',
                'label' => Mage::helper('blog')->__('Store View'),
                'title' => Mage::helper('blog')->__('Store View'),
                'required' => true,
                'values' => Mage::getSingleton('adminhtml/system_store')->getStoreValuesForForm(false, true),
            ]);
            $renderer = $this->getStoreSwitcherRenderer();
            $field->setRenderer($renderer);
        } else {
            // One hidden input per assigned store, each seeding the key setValues() would clear
            $savedStores = array_values((array) $model->getStores());
            if ($savedStores === []) {
                $savedStores = [Mage::app()->getStore(true)->getId()];
            }
            foreach ($savedStores as $index => $storeId) {
                $elementId = 'stores_' . $index;
                $fieldset->addField($elementId, 'hidden', [
                    'name' => 'stores[]',
                    'value' => $storeId,
                ]);
                $model->setData($elementId, $storeId);
            }
        }

        Maho_Blog_Block_Adminhtml_Edit_Tabs::addAttributeSetField($fieldset, $model);

        $fieldset->addField('is_active', 'select', [
            'label' => Mage::helper('blog')->__('Status'),
            'title' => Mage::helper('blog')->__('Status'),
            'name' => 'is_active',
            'required' => true,
            'options' => [
                '1' => Mage::helper('blog')->__('Enabled'),
                '0' => Mage::helper('blog')->__('Disabled'),
            ],
        ]);
        if (!$model->getId()) {
            $model->setData('is_active', '1');
        }

        $fieldset->addField('publish_date', 'date', [
            'name' => 'publish_date',
            'label' => Mage::helper('blog')->__('Publishing Date'),
            'format' => Mage_Core_Model_Locale::DATE_FORMAT,
            'required' => true,
            'class' => 'required-entry',
        ]);

        if (!$model->getId() && !$model->getData('publish_date')) {
            // Default to today in store TZ — matches what the admin sees on the date picker
            $model->setData('publish_date', Mage::app()->getLocale()->utcToStore()->format(Mage_Core_Model_Locale::DATE_FORMAT));
        }

        $fieldset->addField('content', 'editor', [
            'name' => 'content',
            'label' => Mage::helper('blog')->__('Content'),
            'title' => Mage::helper('blog')->__('Content'),
            'style' => 'height:36em;',
            'required' => true,
            'config' => Mage::getSingleton('cms/wysiwyg_config')->getConfig([
                'sanitize_preview_url' => Mage::helper('cms')->getSanitizePreviewUrl(),
                ...Mage::helper('cms/preview')->getEditorConfig('blog_post', $model),
            ]),
        ]);

        $this->addAttributeFields($fieldset, Maho_Blog_Block_Adminhtml_Edit_Tabs::getMainTabAttributes($model), $model);

        $form->setValues($model->getData());
        $this->setForm($form);

        return parent::_prepareForm();
    }

    #[\Override]
    public function getTabLabel(): string
    {
        return Mage::helper('blog')->__('Content');
    }

    #[\Override]
    public function getTabTitle(): string
    {
        return Mage::helper('blog')->__('Post Content');
    }

    #[\Override]
    public function canShowTab(): bool
    {
        return true;
    }

    #[\Override]
    public function isHidden(): bool
    {
        return false;
    }
}
