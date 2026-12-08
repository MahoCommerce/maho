<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ContentVersion
 */

declare(strict_types=1);

class Maho_ContentVersion_Block_Adminhtml_Version_Tab extends Mage_Adminhtml_Block_Template implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    protected string $entityType;
    protected string $registryKey;

    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('contentversion/tab.phtml');
    }

    public function setEntityType(string $entityType): self
    {
        $this->entityType = $entityType;
        return $this;
    }

    public function setRegistryKey(string $key): self
    {
        $this->registryKey = $key;
        return $this;
    }

    public function getGridHtml(): string
    {
        $model = Mage::registry($this->registryKey);
        if (!$model || !$model->getId()) {
            return '';
        }

        /** @var Maho_ContentVersion_Block_Adminhtml_Version_Grid $grid */
        $grid = $this->getLayout()->createBlock('contentversion/adminhtml_version_grid');
        $grid->setEntityContext($this->entityType, (int) $model->getId());
        return $grid->toHtml();
    }

    public function hasVersions(): bool
    {
        $model = Mage::registry($this->registryKey);
        return $model && $model->getId();
    }

    #[\Override]
    public function getTabLabel(): string
    {
        return Mage::helper('contentversion')->__('Versions');
    }

    #[\Override]
    public function getTabTitle(): string
    {
        return Mage::helper('contentversion')->__('Content Version History');
    }

    #[\Override]
    public function canShowTab(): bool
    {
        $model = Mage::registry($this->registryKey);
        return $model && $model->getId();
    }

    #[\Override]
    public function isHidden(): bool
    {
        return !$this->canShowTab();
    }
}
