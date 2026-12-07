<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Report_ProductController extends Mage_Adminhtml_Controller_Report_Abstract
{
    /**
     * Add report/products breadcrumbs
     *
     * @return $this
     */
    #[\Override]
    #[Maho\Config\Route('/admin/report_product/_init')]
    public function _initAction(): static
    {
        parent::_initAction();
        $this->_addBreadcrumb(Mage::helper('reports')->__('Products'), Mage::helper('reports')->__('Products'));
        return $this;
    }

    /**
     * Sold Products Report Action
     */
    #[Maho\Config\Route('/admin/report_product/sold')]
    public function soldAction(): void
    {
        $this->_title($this->__('Reports'))
             ->_title($this->__('Products'))
             ->_title($this->__('Products Ordered'));

        $this->_initAction()
            ->_setActiveMenu('report/products/sold')
            ->_addBreadcrumb(Mage::helper('reports')->__('Products Ordered'), Mage::helper('reports')->__('Products Ordered'))
            ->_addContent($this->getLayout()->createBlock('adminhtml/report_product_sold'))
            ->renderLayout();
    }

    /**
     * Export Sold Products report to CSV format action
     */
    #[Maho\Config\Route('/admin/report_product/exportSoldCsv')]
    public function exportSoldCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_product_sold_grid');
        $this->_prepareDownloadResponse('products_ordered.csv', $grid->getCsv(), 'text/csv');
    }

    /**
     * Export Sold Products report to XML format action
     */
    #[Maho\Config\Route('/admin/report_product/exportSoldExcel')]
    public function exportSoldExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_product_sold_grid');
        $this->_prepareDownloadResponse('products_ordered.xml', $grid->getExcel('products_ordered.xml'), 'application/vnd.ms-excel');
    }

    /**
     * Most viewed products
     */
    #[Maho\Config\Route('/admin/report_product/viewed')]
    public function viewedAction(): void
    {
        $this->_title($this->__('Reports'))->_title($this->__('Products'))->_title($this->__('Most Viewed'));

        $this->_showLastExecutionTime(Mage_Reports_Model_Flag::REPORT_PRODUCT_VIEWED_FLAG_CODE, 'viewed');

        $this->_initAction()
            ->_setActiveMenu('report/products/viewed')
            ->_addBreadcrumb(Mage::helper('adminhtml')->__('Products Most Viewed Report'), Mage::helper('adminhtml')->__('Products Most Viewed Report'));

        $gridBlock = $this->getLayout()->getBlock('report_product_viewed.grid');
        $filterFormBlock = $this->getLayout()->getBlock('grid.filter.form');

        $this->_initReportAction([
            $gridBlock,
            $filterFormBlock,
        ]);

        $this->renderLayout();
    }

    /**
     * Export products most viewed report to CSV format
     */
    #[Maho\Config\Route('/admin/report_product/exportViewedCsv')]
    public function exportViewedCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_product_viewed_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getCsvFile('products_mostviewed.csv', -1));
    }

    /**
     * Export products most viewed report to XML format
     */
    #[Maho\Config\Route('/admin/report_product/exportViewedExcel')]
    public function exportViewedExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_product_viewed_grid');
        $this->_initReportAction($grid);
        $this->_prepareDownloadResponse(...$grid->getExcelFile('products_mostviewed.xml', -1));
    }

    /**
     * Low stock action
     */
    #[Maho\Config\Route('/admin/report_product/lowstock')]
    public function lowstockAction(): void
    {
        $this->_title($this->__('Reports'))
             ->_title($this->__('Products'))
             ->_title($this->__('Low Stock'));

        $this->_initAction()
            ->_setActiveMenu('report/products/lowstock')
            ->_addBreadcrumb(Mage::helper('reports')->__('Low Stock'), Mage::helper('reports')->__('Low Stock'))
            ->_addContent($this->getLayout()->createBlock('adminhtml/report_product_lowstock'))
            ->renderLayout();
    }

    /**
     * Export low stock products report to CSV format
     */
    #[Maho\Config\Route('/admin/report_product/exportLowstockCsv')]
    public function exportLowstockCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_product_lowstock_grid');
        $this->_prepareDownloadResponse(...$grid->getCsvFile('products_lowstock.csv', -1));
    }

    /**
     * Export low stock products report to XML format
     */
    #[Maho\Config\Route('/admin/report_product/exportLowstockExcel')]
    public function exportLowstockExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_product_lowstock_grid');
        $this->_prepareDownloadResponse(...$grid->getExcelFile('products_lowstock.xml', -1));
    }

    /**
     * Downloads action
     */
    #[Maho\Config\Route('/admin/report_product/downloads')]
    public function downloadsAction(): void
    {
        $this->_title($this->__('Reports'))
             ->_title($this->__('Products'))
             ->_title($this->__('Downloads'));

        $this->_initAction()
            ->_setActiveMenu('report/products/downloads')
            ->_addBreadcrumb(Mage::helper('reports')->__('Downloads'), Mage::helper('reports')->__('Downloads'))
            ->_addContent($this->getLayout()->createBlock('adminhtml/report_product_downloads'))
            ->renderLayout();
    }

    /**
     * Export products downloads report to CSV format
     */
    #[Maho\Config\Route('/admin/report_product/exportDownloadsCsv')]
    public function exportDownloadsCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_product_downloads_grid');
        $this->_prepareDownloadResponse(...$grid->getCsvFile('products_downloads.csv', -1));
    }

    /**
     * Export products downloads report to XLS format
     */
    #[Maho\Config\Route('/admin/report_product/exportDownloadsExcel')]
    public function exportDownloadsExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('adminhtml/report_product_downloads_grid');
        $this->_prepareDownloadResponse(...$grid->getExcelFile('products_downloads.xml', -1));
    }

    #[\Override]
    protected function _isAllowed(): bool
    {
        $action = strtolower($this->getRequest()->getActionName());
        return match ($action) {
            'sold', 'exportsoldcsv', 'exportsoldexcel' => Mage::getSingleton('admin/session')->isAllowed('report/products/sold'),
            'viewed', 'exportviewedcsv', 'exportviewedexcel' => Mage::getSingleton('admin/session')->isAllowed('report/products/viewed'),
            'lowstock', 'exportlowstockcsv', 'exportlowstockexcel' => Mage::getSingleton('admin/session')->isAllowed('report/products/lowstock'),
            'downloads', 'exportdownloadscsv', 'exportdownloadsexcel' => Mage::getSingleton('admin/session')->isAllowed('report/products/downloads'),
            default => Mage::getSingleton('admin/session')->isAllowed('report/products'),
        };
    }
}
