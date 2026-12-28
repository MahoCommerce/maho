<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

class Maho_Blog_Model_Resource_Eav_Attribute extends Mage_Eav_Model_Entity_Attribute
{
    public const int SCOPE_STORE   = 0;
    public const int SCOPE_GLOBAL  = 1;
    public const int SCOPE_WEBSITE = 2;

    /**
     * Event prefix
     */
    #[\Override]
    protected string $_eventPrefix = 'blog_entity_attribute';

    /**
     * Event object name
     */
    #[\Override]
    protected string $_eventObject = 'attribute';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('blog/attribute');
    }

    /**
     * A condition can also read the status of the post or the category, which is a column of the entity table.
     */
    #[\Override]
    public function getDependencySources(): array
    {
        $helper = Mage::helper('blog');
        return [
            'is_active' => ['label' => $helper->__('Status'), 'options' => [
                ['value' => '1', 'label' => $helper->__('Enabled')],
                ['value' => '0', 'label' => $helper->__('Disabled')],
            ]],
        ] + parent::getDependencySources();
    }

    #[\Override]
    public function getAdminPageSettings(): ?Mage_Eav_Model_Entity_Attribute_AdminPageSettings
    {
        $helper = Mage::helper('blog');
        [$title, $setsTitle] = match ($this->getEntityType()->getEntityTypeCode()) {
            Maho_Blog_Model_Post::ENTITY => [$helper->__('Blog Post Attributes'), $helper->__('Blog Post Attribute Sets')],
            Maho_Blog_Model_Category::ENTITY => [$helper->__('Blog Category Attributes'), $helper->__('Blog Category Attribute Sets')],
            default => [null, null],
        };
        if ($title === null) {
            return null;
        }
        return new Mage_Eav_Model_Entity_Attribute_AdminPageSettings(
            acl: 'system/attributes/' . $this->getEntityType()->getEntityTypeCode(),
            title: $title,
            setsTitle: $setsTitle,
            mainTab: 'blog/adminhtml_attribute_edit_tab_main',
            addToDefaultSet: true,
        );
    }

    #[\Override]
    public function getEditableFields(): array
    {
        return [...parent::getEditableFields(), 'is_wysiwyg_enabled', 'is_html_allowed_on_front', 'is_visible_on_front'];
    }

    /**
     * Processing object before save data
     *
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        $this->setData('modulePrefix', 'Maho_Blog');
        // The blog resources save every value for store 0
        $this->setData('is_global', self::SCOPE_GLOBAL);
        return parent::_beforeSave();
    }

    /**
     * Return is attribute global
     *
     * @return integer
     */
    public function getIsGlobal(): ?int
    {
        $value = $this->getData('is_global');
        return $value === null ? null : (int) $value;
    }

    /**
     * Retrieve attribute is global scope flag
     */
    public function isScopeGlobal(): bool
    {
        return $this->getIsGlobal() == self::SCOPE_GLOBAL;
    }

    /**
     * Retrieve attribute is website scope website
     */
    public function isScopeWebsite(): bool
    {
        return $this->getIsGlobal() == self::SCOPE_WEBSITE;
    }

    /**
     * Retrieve attribute is store scope flag
     */
    public function isScopeStore(): bool
    {
        return !$this->isScopeGlobal() && !$this->isScopeWebsite();
    }
}
