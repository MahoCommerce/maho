<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Product_Edit_Action_Attribute_Tab_Websites extends Mage_Adminhtml_Block_Widget implements Mage_Adminhtml_Block_Widget_Tab_Interface
{
    /**
     * @return array<int, Mage_Core_Model_Website>
     */
    public function getWebsiteCollection(): array
    {
        return Mage::app()->getWebsites();
    }

    /**
     * @return array<int, Mage_Core_Model_Store_Group>
     */
    public function getGroupCollection(Mage_Core_Model_Website $website): array
    {
        return $website->getGroups();
    }

    /**
     * @return array<int, Mage_Core_Model_Store>
     */
    public function getStoreCollection(Mage_Core_Model_Store_Group $group): array
    {
        return $group->getStores();
    }

    #[\Override]
    public function getTabLabel(): string
    {
        return Mage::helper('catalog')->__('Websites');
    }

    #[\Override]
    public function getTabTitle(): string
    {
        return Mage::helper('catalog')->__('Websites');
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
