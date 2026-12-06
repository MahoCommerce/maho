<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Newsletter_Subscriber_Grid_Filter_Website extends Mage_Adminhtml_Block_Widget_Grid_Column_Filter_Select
{
    /**
     * @var Mage_Core_Model_Resource_Website_Collection|null
     */
    protected $_websiteCollection = null;

    #[\Override]
    protected function _getOptions(): array
    {
        $result = [['label' => '', 'value' => null]];
        foreach ($this->getCollection() as $website) {
            $result[] = ['label' => $website->getName() ?? '', 'value' => $website->getWebsiteId()];
        }
        return $result;
    }

    /**
     * @throws Mage_Core_Exception
     * @return Mage_Core_Model_Resource_Website_Collection
     */
    public function getCollection()
    {
        $this->_websiteCollection ??= Mage::getResourceModel('core/website_collection')
            ->load();

        Mage::register('website_collection', $this->_websiteCollection);

        return $this->_websiteCollection;
    }

    /**
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function getCondition(): ?array
    {
        $id = $this->getValue();
        if (!$id) {
            return null;
        }

        $website = Mage::app()->getWebsite($id);

        return ['in' => $website->getStoreIds()];
    }
}
