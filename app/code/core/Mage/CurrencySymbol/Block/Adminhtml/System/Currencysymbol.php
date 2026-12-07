<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CurrencySymbol
 */

declare(strict_types=1);

/**
 * @phpstan-import-type SymbolRow from Mage_CurrencySymbol_Model_System_Currencysymbol
 */
class Mage_CurrencySymbol_Block_Adminhtml_System_Currencysymbol extends Mage_Adminhtml_Block_Widget_Form
{
    /**
     * Custom currency symbol properties
     *
     * @var array<string, SymbolRow>
     */
    protected array $_symbolsData = [];

    /**
     * Prepares layout
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        return parent::_prepareLayout();
    }

    /**
     * Returns page header
     */
    public function getHeader(): string
    {
        return Mage::helper('adminhtml')->__('Manage Currency Symbols');
    }

    /**
     * Returns 'Save Currency Symbol' button's HTML code
     */
    public function getSaveButtonHtml(): string
    {
        $block = $this->getLayout()->createBlock('adminhtml/widget_button');
        $block->setData([
            'label'     => Mage::helper('currencysymbol')->__('Save'),
            'onclick'   => 'currencySymbolsForm.submit();',
            'class'     => 'save',
        ]);

        return $block->toHtml();
    }

    /**
     * Returns URL for save action
     */
    public function getFormActionUrl(): string
    {
        return $this->getUrl('*/*/save');
    }

    /**
     * Returns website id
     *
     * @return int
     */
    public function getWebsiteId(): ?int
    {
        return $this->getRequest()->getParam('website');
    }

    /**
     * Returns store id
     */
    public function getStoreId(): ?int
    {
        $storeId = $this->getRequest()->getParam('store');
        return $storeId === null || $storeId === '' ? null : (int) $storeId;
    }

    /**
     * Returns Custom currency symbol properties
     *
     * @return array<string, SymbolRow>
     */
    public function getCurrencySymbolsData(): array
    {
        if (!$this->_symbolsData) {
            $this->_symbolsData =  Mage::getModel('currencysymbol/system_currencysymbol')
                ->getCurrencySymbolsData();
        }
        return $this->_symbolsData;
    }

    /**
     * Returns inheritance text
     */
    public function getInheritText(): string
    {
        return Mage::helper('currencysymbol')->__('Use Standard');
    }
}
