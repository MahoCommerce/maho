<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Tax_Rate_Title extends Mage_Core_Block_Template
{
    /**
     * @var array<int, ?string>|null
     */
    protected ?array $_titles = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->setTemplate('tax/rate/title.phtml');
    }

    /**
     * @return array<int, ?string> the title of the tax rate by store ID
     */
    public function getTitles(): array
    {
        if (is_null($this->_titles)) {
            $this->_titles = [];
            $titles = Mage::getSingleton('tax/calculation_rate')->getTitles();
            foreach ($titles as $title) {
                $this->_titles[$title->getStoreId()] = $title->getValue();
            }
            foreach ($this->getStores() as $store) {
                $this->_titles[$store->getId()] ??= '';
            }
        }
        return $this->_titles;
    }

    public function getStores(): Mage_Core_Model_Resource_Store_Collection
    {
        $stores = $this->getData('stores');
        if (is_null($stores)) {
            $stores = Mage::getModel('core/store')
                ->getResourceCollection()
                ->setLoadDefault(false)
                ->load();
            $this->setData('stores', $stores);
        }
        return $stores;
    }
}
