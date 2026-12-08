<?php

/**
 * A tab with the user-defined attributes of one group of the set of a blog post or blog category.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

class Maho_Blog_Block_Adminhtml_Edit_Tab_Attributes extends Mage_Adminhtml_Block_Widget_Form implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    use Maho_Blog_Block_Adminhtml_Edit_AttributeFieldsTrait;

    public function getEntity(): Maho_Blog_Model_Post|Maho_Blog_Model_Category
    {
        return $this->getData('entity');
    }

    public function getGroup(): Mage_Eav_Model_Entity_Attribute_Group
    {
        return $this->getData('group');
    }

    /**
     * @return list<Mage_Eav_Model_Entity_Attribute_Abstract>
     */
    public function getAttributes(): array
    {
        return $this->getData('attributes') ?? [];
    }

    #[\Override]
    protected function _prepareForm(): static
    {
        $form = new \Maho\Data\Form();
        $form->setHtmlIdPrefix('group_' . $this->getGroup()->getId() . '_');
        if ($this->getData('field_name_suffix')) {
            $form->setFieldNameSuffix((string) $this->getData('field_name_suffix'));
        }
        $fieldset = $form->addFieldset('group_fields_' . $this->getGroup()->getId(), [
            'legend' => $this->getTabLabel(),
            'class' => 'fieldset-wide',
        ]);

        $this->addAttributeFields($fieldset, $this->getAttributes(), $this->getEntity());

        $form->setValues($this->getEntity()->getData());
        $this->setForm($form);
        return parent::_prepareForm();
    }

    #[\Override]
    public function getTabLabel(): string
    {
        return Mage::helper('blog')->__((string) $this->getGroup()->getAttributeGroupName());
    }

    #[\Override]
    public function getTabTitle(): string
    {
        return $this->getTabLabel();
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
