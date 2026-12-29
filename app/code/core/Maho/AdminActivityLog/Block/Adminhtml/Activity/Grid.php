<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_AdminActivityLog
 */

declare(strict_types=1);

class Maho_AdminActivityLog_Block_Adminhtml_Activity_Grid extends Mage_Adminhtml_Block_Widget_Grid
{
    public function __construct()
    {
        parent::__construct();
        $this->setId('adminActivityLogGrid');
        $this->setDefaultSort('created_at');
        $this->setSaveParametersInSession(true);
        $this->setUseAjax();
    }

    #[\Override]
    protected function _prepareCollection(): static
    {
        $collection = Mage::getResourceModel('adminactivitylog/activity_collection');

        // Show only one entry per action group. The dedup is deferred inside the
        // collection until load/count time (see addActionGroupDedup()), so grid
        // filters applied after this point are reflected in the representative
        // rows and activity_count values.
        $collection->addActionGroupDedup();
        $collection->addProductSkus();

        $this->setCollection($collection);
        return parent::_prepareCollection();
    }

    #[\Override]
    protected function _prepareColumns(): static
    {
        $this->addColumn('activity_id', [
            'header'    => Mage::helper('adminactivitylog')->__('ID'),
            'align'     => 'right',
            'width'     => '50px',
            'index'     => 'activity_id',
            'type'      => 'number',
        ]);

        $this->addColumn('created_at', [
            'header'    => Mage::helper('adminactivitylog')->__('Date/Time'),
            'align'     => 'left',
            'width'     => '160px',
            'index'     => 'created_at',
            'type'      => 'datetime',
        ]);

        $this->addColumn('username', [
            'header'    => Mage::helper('adminactivitylog')->__('Username'),
            'align'     => 'left',
            'index'     => 'username',
        ]);

        $this->addColumn('request_url', [
            'header'    => Mage::helper('adminactivitylog')->__('URL'),
            'align'     => 'left',
            'index'     => 'request_url',
        ]);

        $this->addColumn('product_sku', [
            'header'    => Mage::helper('adminactivitylog')->__('Product SKU'),
            'align'     => 'left',
            'index'     => 'product_sku',
            'type'      => 'longtext',
            'sortable'  => false,
            'filter_condition_callback' => $this->filterProductSku(...),
        ]);

        $this->addColumn('activity_count', [
            'header'    => Mage::helper('adminactivitylog')->__('Activities'),
            'align'     => 'center',
            'width'     => '80px',
            'index'     => 'activity_count',
            'type'      => 'number',
            'filter'    => false,
        ]);

        $this->addColumn('ip_address', [
            'header'    => Mage::helper('adminactivitylog')->__('IP Address'),
            'align'     => 'left',
            'width'     => '120px',
            'index'     => 'ip_address',
        ]);

        $this->addExportType('*/*/exportCsv', Mage::helper('adminactivitylog')->__('CSV'));
        $this->addExportType('*/*/exportXml', Mage::helper('adminactivitylog')->__('Excel XML'));

        return parent::_prepareColumns();
    }

    public function filterProductSku(Maho_AdminActivityLog_Model_Resource_Activity_Collection $collection, Mage_Adminhtml_Block_Widget_Grid_Column $column): void
    {
        $condition = $column->getFilter()->getCondition();
        if ($condition !== null) {
            $collection->addProductSkuFilter($condition);
        }
    }

    #[\Override]
    public function getRowUrl(\Maho\DataObject $row): string
    {
        return $this->getUrl('*/*/view', ['id' => $row->getId()]);
    }

    #[\Override]
    public function getGridUrl(): string
    {
        return $this->getUrl('*/*/grid', ['_current' => true]);
    }
}
