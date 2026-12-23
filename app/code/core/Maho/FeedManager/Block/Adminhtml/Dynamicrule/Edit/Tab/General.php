<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_FeedManager
 */

declare(strict_types=1);

class Maho_FeedManager_Block_Adminhtml_Dynamicrule_Edit_Tab_General extends Mage_Adminhtml_Block_Widget_Form
{
    #[\Override]
    protected function _prepareForm(): static
    {
        $rule = $this->_getRule();

        $form = new Maho\Data\Form();
        $form->setHtmlIdPrefix('rule_');

        $fieldset = $form->addFieldset('base_fieldset', [
            'legend' => $this->__('Rule Information'),
        ]);

        if ($rule->getId()) {
            $fieldset->addField('rule_id', 'hidden', [
                'name' => 'rule_id',
            ]);
        }

        $fieldset->addField('name', 'text', [
            'name' => 'name',
            'label' => $this->__('Name'),
            'title' => $this->__('Name'),
            'required' => true,
            'note' => $this->__('A friendly name for this rule'),
        ]);

        $fieldset->addField('code', 'text', [
            'name' => 'code',
            'label' => $this->__('Code'),
            'title' => $this->__('Code'),
            'required' => true,
            'class' => 'validate-code',
            'note' => $this->__('Unique identifier used in mappings (lowercase, underscores allowed)'),
        ]);

        $fieldset->addField('description', 'textarea', [
            'name' => 'description',
            'label' => $this->__('Description'),
            'title' => $this->__('Description'),
            'note' => $this->__('Help text shown when selecting this rule in mappings'),
        ]);

        $fieldset->addField('is_enabled', 'select', [
            'name' => 'is_enabled',
            'label' => $this->__('Status'),
            'title' => $this->__('Status'),
            'required' => true,
            'values' => [
                ['value' => 1, 'label' => $this->__('Enabled')],
                ['value' => 0, 'label' => $this->__('Disabled')],
            ],
        ]);

        // A mapping offers only enabled rules
        $form->setValues($rule->getData() + ['is_enabled' => 1]);
        $this->setForm($form);

        return parent::_prepareForm();
    }

    protected function _getRule(): Maho_FeedManager_Model_DynamicRule
    {
        return Mage::registry('current_dynamic_rule') ?: Mage::getModel('feedmanager/dynamicRule');
    }
}
