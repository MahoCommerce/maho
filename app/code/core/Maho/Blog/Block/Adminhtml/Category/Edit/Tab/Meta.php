<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

class Maho_Blog_Block_Adminhtml_Category_Edit_Tab_Meta extends Mage_Adminhtml_Block_Widget_Form implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    #[\Override]
    protected function _prepareForm(): static
    {
        $model = Mage::registry('blog_category');

        $form = new \Maho\Data\Form();
        $form->setHtmlIdPrefix('category_');

        $form->setFieldNameSuffix('category');

        $fieldset = $form->addFieldset('meta_fieldset', [
            'legend' => Mage::helper('blog')->__('Meta Information'),
            'class' => 'fieldset-wide',
        ]);

        $fieldset->addField('meta_title', 'text', [
            'name' => 'meta_title',
            'label' => Mage::helper('blog')->__('Meta Title'),
            'title' => Mage::helper('blog')->__('Meta Title'),
        ]);

        $fieldset->addField('meta_keywords', 'textarea', [
            'name' => 'meta_keywords',
            'label' => Mage::helper('blog')->__('Meta Keywords'),
            'title' => Mage::helper('blog')->__('Meta Keywords'),
        ]);

        $fieldset->addField('meta_description', 'textarea', [
            'name' => 'meta_description',
            'label' => Mage::helper('blog')->__('Meta Description'),
            'title' => Mage::helper('blog')->__('Meta Description'),
        ]);

        $fieldset->addField('meta_robots', 'select', [
            'name' => 'meta_robots',
            'label' => Mage::helper('blog')->__('Meta Robots'),
            'title' => Mage::helper('blog')->__('Meta Robots'),
            'options' => [
                '' => Mage::helper('blog')->__('-- Use System Default --'),
                'index,follow' => 'INDEX, FOLLOW',
                'noindex,follow' => 'NOINDEX, FOLLOW',
                'index,nofollow' => 'INDEX, NOFOLLOW',
                'noindex,nofollow' => 'NOINDEX, NOFOLLOW',
            ],
        ]);

        $form->setValues($model->getData());
        $this->setForm($form);

        return parent::_prepareForm();
    }

    #[\Override]
    public function getTabLabel(): string
    {
        return Mage::helper('blog')->__('Meta Data');
    }

    #[\Override]
    public function getTabTitle(): string
    {
        return Mage::helper('blog')->__('Meta Data');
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
