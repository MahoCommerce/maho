<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * Every recorded price, the audit trail of the store.
 */
class Maho_PriceHistory_Block_Adminhtml_History_Grid extends Mage_Adminhtml_Block_Widget_Grid
{
    public function __construct()
    {
        parent::__construct();
        $this->setId('priceHistoryGrid');
        $this->setDefaultSort('recorded_at');
        $this->setDefaultDir('DESC');
        $this->setSaveParametersInSession(true);
        $this->setUseAjax(true);
    }

    #[\Override]
    protected function _prepareCollection(): static
    {
        $this->setCollection(Mage::getResourceModel('pricehistory/history_collection')->addProductData());
        return parent::_prepareCollection();
    }

    #[\Override]
    protected function _prepareColumns(): static
    {
        $helper = Mage::helper('pricehistory');
        $currency = (string) Mage::app()->getStore()->getBaseCurrencyCode();

        $this->addColumn('history_id', [
            'header' => $helper->__('ID'),
            'index' => 'history_id',
            'filter_index' => 'main_table.history_id',
            'type' => 'number',
            'width' => '60px',
        ]);
        $this->addColumn('recorded_at', [
            'header' => $helper->__('Price Since'),
            'index' => 'recorded_at',
            'filter_index' => 'main_table.recorded_at',
            'type' => 'datetime',
            'width' => '160px',
        ]);
        $this->addColumn('sku', [
            'header' => $helper->__('SKU'),
            'index' => 'sku',
            'filter_index' => 'product.sku',
        ]);
        $this->addColumn('name', [
            'header' => $helper->__('Name'),
            'index' => 'name',
            'filter_index' => 'product_name.value',
        ]);
        if (!Mage::app()->isSingleStoreMode()) {
            $this->addColumn('website_id', [
                'header' => $helper->__('Website'),
                'index' => 'website_id',
                'filter_index' => 'main_table.website_id',
                'type' => 'options',
                'options' => Mage::getSingleton('adminhtml/system_store')->getWebsiteOptionHash(),
            ]);
        }
        $this->addColumn('customer_group_id', [
            'header' => $helper->__('Customer Group'),
            'index' => 'customer_group_id',
            'filter_index' => 'main_table.customer_group_id',
            'type' => 'options',
            'options' => Mage::getResourceModel('customer/group_collection')->toOptionHash(),
        ]);
        foreach ([
            'price' => $helper->__('Regular Price'),
            'final_price' => $helper->__('Final Price'),
            'min_price' => $helper->__('Minimum Price'),
        ] as $column => $header) {
            $this->addColumn($column, [
                'header' => $header,
                'index' => $column,
                'filter_index' => 'main_table.' . $column,
                'type' => 'currency',
                'currency_code' => $currency,
            ]);
        }

        $this->addExportType('*/*/historyExportCsv', $helper->__('CSV'));
        $this->addExportType('*/*/historyExportExcel', $helper->__('Excel XML'));

        return parent::_prepareColumns();
    }

    #[\Override]
    public function getGridUrl(): ?string
    {
        return $this->getUrl('*/*/historyGrid', ['_current' => true]);
    }

    #[\Override]
    public function getRowUrl(\Maho\DataObject $row): string
    {
        return $this->getUrl('*/catalog_product/edit', ['id' => $row->getData('product_id'), 'active_tab' => 'price_history']);
    }
}
