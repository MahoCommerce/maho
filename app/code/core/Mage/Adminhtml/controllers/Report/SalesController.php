<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Report_SalesController extends Mage_Adminhtml_Controller_Report_Abstract
{
    /**
     * Add report/sales breadcrumbs
     */
    #[\Override]
    #[Maho\Config\Route('/admin/report_sales/_init')]
    public function _initAction(): static
    {
        parent::_initAction();
        $this->_addBreadcrumb(Mage::helper('reports')->__('Sales'), Mage::helper('reports')->__('Sales'));
        return $this;
    }

    #[Maho\Config\Route('/admin/report_sales/sales')]
    public function salesAction(): void
    {
        $this->_title($this->__('Reports'))->_title($this->__('Sales'))->_title($this->__('Sales'));

        $this->_showLastExecutionTime(Mage_Reports_Model_Flag::REPORT_ORDER_FLAG_CODE, 'sales');

        $this->_initAction()
            ->_setActiveMenu('report/salesroot/sales')
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Sales Report'), Mage::helper('adminhtml')->__('Sales Report'));

        $gridBlock = $this->getLayout()->getBlock('report_sales_sales.grid');
        $filterFormBlock = $this->getLayout()->getBlock('grid.filter.form');

        $this->_initReportAction([
            $gridBlock,
            $filterFormBlock,
        ]);

        $this->renderLayout();
    }

    #[Maho\Config\Route('/admin/report_sales/bestsellers')]
    public function bestsellersAction(): void
    {
        $this->_title($this->__('Reports'))->_title($this->__('Products'))->_title($this->__('Bestsellers'));

        $this->_showLastExecutionTime(Mage_Reports_Model_Flag::REPORT_BESTSELLERS_FLAG_CODE, 'bestsellers');

        $this->_initAction()
            ->_setActiveMenu('report/products/bestsellers')
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Products Bestsellers Report'), Mage::helper('adminhtml')->__('Products Bestsellers Report'));

        $gridBlock = $this->getLayout()->getBlock('report_sales_bestsellers.grid');
        $filterFormBlock = $this->getLayout()->getBlock('grid.filter.form');

        $this->_initReportAction([
            $gridBlock,
            $filterFormBlock,
        ]);

        $this->renderLayout();
    }

    /**
     * Export bestsellers report grid to CSV format
     */
    #[Maho\Config\Route('/admin/report_sales/exportBestsellersCsv')]
    public function exportBestsellersCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_bestsellers_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getCsvFile('bestsellers.csv', -1));
    }

    /**
     * Export bestsellers report grid to Excel XML format
     */
    #[Maho\Config\Route('/admin/report_sales/exportBestsellersExcel')]
    public function exportBestsellersExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_bestsellers_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getExcelFile('bestsellers.xml', -1));
    }

    /**
     * Export sales report grid to CSV format
     */
    #[Maho\Config\Route('/admin/report_sales/exportSalesCsv')]
    public function exportSalesCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_sales_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getCsvFile('sales.csv', -1));
    }

    /**
     * Export sales report grid to Excel XML format
     */
    #[Maho\Config\Route('/admin/report_sales/exportSalesExcel')]
    public function exportSalesExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_sales_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getExcelFile('sales.xml', -1));
    }

    #[Maho\Config\Route('/admin/report_sales/tax')]
    public function taxAction(): void
    {
        $this->_title($this->__('Reports'))->_title($this->__('Sales'))->_title($this->__('Tax'));

        $this->_showLastExecutionTime(Mage_Reports_Model_Flag::REPORT_TAX_FLAG_CODE, 'tax');

        $this->_initAction()
            ->_setActiveMenu('report/salesroot/tax')
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Tax'), Mage::helper('adminhtml')->__('Tax'));

        $gridBlock = $this->getLayout()->getBlock('report_sales_tax.grid');
        $filterFormBlock = $this->getLayout()->getBlock('grid.filter.form');

        $this->_initReportAction([
            $gridBlock,
            $filterFormBlock,
        ]);

        $this->renderLayout();
    }

    /**
     * Export tax report grid to CSV format
     */
    #[Maho\Config\Route('/admin/report_sales/exportTaxCsv')]
    public function exportTaxCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_tax_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getCsvFile('tax.csv', -1));
    }

    /**
     * Export tax report grid to Excel XML format
     */
    #[Maho\Config\Route('/admin/report_sales/exportTaxExcel')]
    public function exportTaxExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_tax_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getExcelFile('tax.xml', -1));
    }

    #[Maho\Config\Route('/admin/report_sales/shipping')]
    public function shippingAction(): void
    {
        $this->_title($this->__('Reports'))->_title($this->__('Sales'))->_title($this->__('Shipping'));

        $this->_showLastExecutionTime(Mage_Reports_Model_Flag::REPORT_SHIPPING_FLAG_CODE, 'shipping');

        $this->_initAction()
            ->_setActiveMenu('report/salesroot/shipping')
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Shipping'), Mage::helper('adminhtml')->__('Shipping'));

        $gridBlock = $this->getLayout()->getBlock('report_sales_shipping.grid');
        $filterFormBlock = $this->getLayout()->getBlock('grid.filter.form');

        $this->_initReportAction([
            $gridBlock,
            $filterFormBlock,
        ]);

        $this->renderLayout();
    }

    /**
     * Export shipping report grid to CSV format
     */
    #[Maho\Config\Route('/admin/report_sales/exportShippingCsv')]
    public function exportShippingCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_shipping_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getCsvFile('shipping.csv', -1));
    }

    /**
     * Export shipping report grid to Excel XML format
     */
    #[Maho\Config\Route('/admin/report_sales/exportShippingExcel')]
    public function exportShippingExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_shipping_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getExcelFile('shipping.xml', -1));
    }

    #[Maho\Config\Route('/admin/report_sales/invoiced')]
    public function invoicedAction(): void
    {
        $this->_title($this->__('Reports'))->_title($this->__('Sales'))->_title($this->__('Total Invoiced'));

        $this->_showLastExecutionTime(Mage_Reports_Model_Flag::REPORT_INVOICE_FLAG_CODE, 'invoiced');

        $this->_initAction()
            ->_setActiveMenu('report/salesroot/invoiced')
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Total Invoiced'), Mage::helper('adminhtml')->__('Total Invoiced'));

        $gridBlock = $this->getLayout()->getBlock('report_sales_invoiced.grid');
        $filterFormBlock = $this->getLayout()->getBlock('grid.filter.form');

        $this->_initReportAction([
            $gridBlock,
            $filterFormBlock,
        ]);

        $this->renderLayout();
    }

    /**
     * Export invoiced report grid to CSV format
     */
    #[Maho\Config\Route('/admin/report_sales/exportInvoicedCsv')]
    public function exportInvoicedCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_invoiced_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getCsvFile('invoiced.csv', -1));
    }

    /**
     * Export invoiced report grid to Excel XML format
     */
    #[Maho\Config\Route('/admin/report_sales/exportInvoicedExcel')]
    public function exportInvoicedExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_invoiced_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getExcelFile('invoiced.xml', -1));
    }

    #[Maho\Config\Route('/admin/report_sales/refunded')]
    public function refundedAction(): void
    {
        $this->_title($this->__('Reports'))->_title($this->__('Sales'))->_title($this->__('Total Refunded'));

        $this->_showLastExecutionTime(Mage_Reports_Model_Flag::REPORT_REFUNDED_FLAG_CODE, 'refunded');

        $this->_initAction()
            ->_setActiveMenu('report/salesroot/refunded')
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Total Refunded'), Mage::helper('adminhtml')->__('Total Refunded'));

        $gridBlock = $this->getLayout()->getBlock('report_sales_refunded.grid');
        $filterFormBlock = $this->getLayout()->getBlock('grid.filter.form');

        $this->_initReportAction([
            $gridBlock,
            $filterFormBlock,
        ]);

        $this->renderLayout();
    }

    /**
     * Export refunded report grid to CSV format
     */
    #[Maho\Config\Route('/admin/report_sales/exportRefundedCsv')]
    public function exportRefundedCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_refunded_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getCsvFile('refunded.csv', -1));
    }

    /**
     * Export refunded report grid to Excel XML format
     */
    #[Maho\Config\Route('/admin/report_sales/exportRefundedExcel')]
    public function exportRefundedExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_refunded_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getExcelFile('refunded.xml', -1));
    }

    #[Maho\Config\Route('/admin/report_sales/coupons')]
    public function couponsAction(): void
    {
        $this->_title($this->__('Reports'))->_title($this->__('Sales'))->_title($this->__('Coupons'));

        $this->_showLastExecutionTime(Mage_Reports_Model_Flag::REPORT_COUPONS_FLAG_CODE, 'coupons');

        $this->_initAction()
            ->_setActiveMenu('report/salesroot/coupons')
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Coupons'), Mage::helper('adminhtml')->__('Coupons'));

        $gridBlock = $this->getLayout()->getBlock('report_sales_coupons.grid');
        $filterFormBlock = $this->getLayout()->getBlock('grid.filter.form');

        $this->_initReportAction([
            $gridBlock,
            $filterFormBlock,
        ]);

        $this->renderLayout();
    }

    /**
     * Export coupons report grid to CSV format
     */
    #[Maho\Config\Route('/admin/report_sales/exportCouponsCsv')]
    public function exportCouponsCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_coupons_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getCsvFile('coupons.csv', -1));
    }

    /**
     * Export coupons report grid to Excel XML format
     */
    #[Maho\Config\Route('/admin/report_sales/exportCouponsExcel')]
    public function exportCouponsExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_sales_coupons_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getExcelFile('coupons.xml', -1));
    }

    #[\Override]
    protected function _isAllowed(): bool
    {
        $action = strtolower((string) $this->getRequest()->getActionName());
        return match ($action) {
            'sales', 'exportsalescsv', 'exportsalesexcel' => $this->_getSession()->isAllowed('report/salesroot/sales'),
            'tax', 'exporttaxcsv', 'exporttaxexcel' => $this->_getSession()->isAllowed('report/salesroot/tax'),
            'shipping', 'exportshippingcsv', 'exportshippingexcel' => $this->_getSession()->isAllowed('report/salesroot/shipping'),
            'invoiced', 'exportinvoicedcsv', 'exportinvoicedexcel' => $this->_getSession()->isAllowed('report/salesroot/invoiced'),
            'refunded', 'exportrefundedcsv', 'exportrefundedexcel' => $this->_getSession()->isAllowed('report/salesroot/refunded'),
            'coupons', 'exportcouponscsv', 'exportcouponsexcel' => $this->_getSession()->isAllowed('report/salesroot/coupons'),
            'bestsellers', 'exportbestsellerscsv', 'exportbestsellersexcel' => $this->_getSession()->isAllowed('report/products/bestsellers'),
            default => $this->_getSession()->isAllowed('report/salesroot'),
        };
    }
}
