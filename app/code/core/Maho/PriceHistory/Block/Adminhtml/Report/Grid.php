<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * The products whose final price is below their regular price, and what the store shows for each reduction.
 */
class Maho_PriceHistory_Block_Adminhtml_Report_Grid extends Mage_Adminhtml_Block_Widget_Grid
{
    public function __construct()
    {
        parent::__construct();
        $this->setId('priceHistoryReportGrid');
        $this->setDefaultSort('reduction_started_at');
        $this->setDefaultDir('DESC');
        $this->setSaveParametersInSession(true);
        $this->setUseAjax(true);
    }

    #[\Override]
    protected function _prepareCollection(): static
    {
        $collection = Mage::getResourceModel('pricehistory/reference_collection')->addProductData();
        $collection->getSelect()
            ->where('main_table.is_reduced = 1')
            ->columns([
                'status' => Maho_PriceHistory_Model_Source_Status::getExpression(),
                // The index has no regular price for a configuration of a bundle
                'regular_price' => new Maho\Db\Expr("CASE WHEN product.type_id = 'bundle' THEN NULL ELSE main_table.price END"),
            ]);
        $this->setCollection($collection);
        return parent::_prepareCollection();
    }

    #[\Override]
    protected function _prepareColumns(): static
    {
        $helper = Mage::helper('pricehistory');

        $this->addColumn('product_id', [
            'header' => $helper->__('ID'),
            'index' => 'product_id',
            'filter_index' => 'main_table.product_id',
            'type' => 'number',
            'width' => '60px',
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
            'price' => [$helper->__('Regular Price'), 'regular_price'],
            'compared_price' => [$helper->__('Final Price'), 'compared_price'],
            'lowest_price' => [$helper->__('Lowest Price of the Period'), 'lowest_price'],
            'reference_price' => [$helper->__('Crossed-Out Price'), 'reference_price'],
        ] as $column => [$header, $index]) {
            $this->addColumn($column, [
                'header' => $header,
                'index' => $index,
                'filter_index' => 'main_table.' . $column,
                'type' => 'currency',
                'currency' => 'base_currency_code',
            ]);
        }
        $this->addColumn('discount_percent', [
            'header' => $helper->__('Discount (%)'),
            'index' => 'discount_percent',
            'filter_index' => 'main_table.discount_percent',
            'type' => 'number',
            'width' => '80px',
        ]);
        $this->addColumn('status', [
            'header' => $helper->__('Rule Result'),
            'index' => 'status',
            'type' => 'options',
            'options' => Mage::getModel('pricehistory/source_status')->toOptionHash(),
            'filter_condition_callback' => $this->filterStatus(...),
            'sortable' => false,
        ]);
        $this->addColumn('is_noncompliant', [
            'header' => $helper->__('Regular Price Above the Lowest Price'),
            'index' => 'is_noncompliant',
            'filter_index' => 'main_table.is_noncompliant',
            'type' => 'options',
            'options' => [0 => $helper->__('No'), 1 => $helper->__('Yes')],
            'width' => '100px',
        ]);
        $this->addColumn('reduction_started_at', [
            'header' => $helper->__('Price Since'),
            'index' => 'reduction_started_at',
            'filter_index' => 'main_table.reduction_started_at',
            'type' => 'datetime',
            'width' => '160px',
        ]);

        $this->addExportType('*/*/exportCsv', $helper->__('CSV'));
        $this->addExportType('*/*/exportExcel', $helper->__('Excel XML'));

        return parent::_prepareColumns();
    }

    public function filterStatus(Maho_PriceHistory_Model_Resource_Reference_Collection $collection, Mage_Adminhtml_Block_Widget_Grid_Column $column): void
    {
        $value = $column->getFilter()->getValue();
        if (is_string($value) && $value !== '') {
            $collection->getSelect()->where(Maho_PriceHistory_Model_Source_Status::getExpression() . ' = ?', $value);
        }
    }

    #[\Override]
    public function getGridUrl(): ?string
    {
        return $this->getUrl('*/*/grid', ['_current' => true]);
    }

    #[\Override]
    public function getRowUrl(\Maho\DataObject $row): string
    {
        return $this->getUrl('*/catalog_product/edit', ['id' => $row->getData('product_id'), 'active_tab' => 'price_history']);
    }
}
