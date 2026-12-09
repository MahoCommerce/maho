<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Report_Shopcart_Abandoned_Grid extends Mage_Adminhtml_Block_Report_Grid_Shopcart
{
    public function __construct()
    {
        parent::__construct();
        $this->setId('gridAbandoned');
    }

    #[\Override]
    protected function _prepareCollection(): static
    {
        /** @var Mage_Reports_Model_Resource_Quote_Collection $collection */
        $collection = Mage::getResourceModel('reports/quote_collection');

        $filter = $this->getParam($this->getVarNameFilter(), []);
        $data = [];
        if ($filter && is_string($filter)) {
            parse_str(urldecode(base64_decode($filter)), $parsed);
            foreach (['customer_name', 'email'] as $key) {
                if (isset($parsed[$key]) && is_string($parsed[$key])) {
                    $data[$key] = $parsed[$key];
                }
            }
            if (isset($parsed['subtotal']) && is_array($parsed['subtotal'])) {
                foreach (['from', 'to'] as $key) {
                    if (isset($parsed['subtotal'][$key]) && is_string($parsed['subtotal'][$key])) {
                        $data['subtotal'][$key] = $parsed['subtotal'][$key];
                    }
                }
            }
        }

        if ($data !== []) {
            $collection->prepareForAbandonedReport($this->_storeIds, $data);
        } else {
            $collection->prepareForAbandonedReport($this->_storeIds);
        }

        $this->setCollection($collection);
        return parent::_prepareCollection();
    }

    #[\Override]
    protected function _addColumnFilterToCollection(Mage_Adminhtml_Block_Widget_Grid_Column $column): static
    {
        $field = $column->getFilterIndex() ?: $column->getIndex();
        $skip = ['subtotal', 'customer_name', 'email'/*, 'created_at', 'updated_at'*/];

        if (in_array($field, $skip)) {
            return $this;
        }

        parent::_addColumnFilterToCollection($column);
        return $this;
    }

    #[\Override]
    protected function _prepareColumns(): static
    {
        $this->addColumn('customer_name', [
            'header'    => Mage::helper('reports')->__('Customer Name'),
            'index'     => 'customer_name',
            'sortable'  => false,
        ]);

        $this->addColumn('email', [
            'header'    => Mage::helper('reports')->__('Email'),
            'index'     => 'email',
            'sortable'  => false,
        ]);

        $this->addColumn('items_count', [
            'header'    => Mage::helper('reports')->__('Number of Items'),
            'width'     => '80px',
            'index'     => 'items_count',
            'sortable'  => false,
            'type'      => 'number',
        ]);

        $this->addColumn('items_qty', [
            'header'    => Mage::helper('reports')->__('Quantity of Items'),
            'width'     => '80px',
            'index'     => 'items_qty',
            'sortable'  => false,
            'type'      => 'number',
        ]);

        if ($this->getRequest()->getParam('website')) {
            $storeIds = Mage::app()->getWebsite($this->getRequest()->getParam('website'))->getStoreIds();
        } elseif ($this->getRequest()->getParam('group')) {
            $storeIds = Mage::app()->getGroup($this->getRequest()->getParam('group'))->getStoreIds();
        } elseif ($this->getRequest()->getParam('store')) {
            $storeIds = [(int) $this->getRequest()->getParam('store')];
        } else {
            $storeIds = [];
        }
        $this->setStoreIds($storeIds);
        $currencyCode = $this->getCurrentCurrencyCode();

        $this->addColumn('subtotal', [
            'header'        => Mage::helper('reports')->__('Subtotal'),
            'width'         => '80px',
            'type'          => 'currency',
            'currency_code' => $currencyCode,
            'index'         => 'subtotal',
            'sortable'      => false,
            'renderer'      => 'adminhtml/report_grid_column_renderer_currency',
            'rate'          => $this->getRate($currencyCode),
        ]);

        $this->addColumn('coupon_code', [
            'header'    => Mage::helper('reports')->__('Applied Coupon'),
            'width'     => '80px',
            'index'     => 'coupon_code',
            'sortable'  => false,
        ]);

        $this->addColumn('created_at', [
            'header'    => Mage::helper('reports')->__('Created At'),
            'width'     => '170px',
            'type'      => 'datetime',
            'index'     => 'created_at',
            'filter_index' => 'main_table.created_at',
            'sortable'  => false,
        ]);

        $this->addColumn('updated_at', [
            'header'    => Mage::helper('reports')->__('Updated At'),
            'width'     => '170px',
            'type'      => 'datetime',
            'index'     => 'updated_at',
            'filter_index' => 'main_table.updated_at',
            'sortable'  => false,
        ]);

        $this->addColumn('remote_ip', [
            'header'    => Mage::helper('reports')->__('IP Address'),
            'width'     => '80px',
            'index'     => 'remote_ip',
            'sortable'  => false,
        ]);

        $this->addExportType('*/*/exportAbandonedCsv', Mage::helper('reports')->__('CSV'));
        $this->addExportType('*/*/exportAbandonedExcel', Mage::helper('reports')->__('Excel XML'));

        return parent::_prepareColumns();
    }

    #[\Override]
    public function getRowUrl(\Maho\DataObject $row): string
    {
        return $this->getUrl('*/customer/edit', ['id' => $row->getCustomerId(), 'active_tab' => 'cart']);
    }
}
