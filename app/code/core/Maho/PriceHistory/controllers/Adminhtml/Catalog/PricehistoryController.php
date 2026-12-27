<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

class Maho_PriceHistory_Adminhtml_Catalog_PricehistoryController extends Mage_Adminhtml_Controller_Action
{
    public const string ADMIN_RESOURCE = 'report/products';

    #[Maho\Config\Route('/admin/catalog_pricehistory/index')]
    public function indexAction(): void
    {
        $this->_title($this->__('Reports'))->_title($this->__('Products'))->_title($this->__('Price Reductions'));
        $this->loadLayout()->_setActiveMenu('report/products/price_reductions');
        $this->_addContent($this->getLayout()->createBlock('pricehistory/adminhtml_report'));
        $this->renderLayout();
    }

    #[Maho\Config\Route('/admin/catalog_pricehistory/grid')]
    public function gridAction(): void
    {
        $this->getResponse()->setBody($this->getLayout()->createBlock('pricehistory/adminhtml_report_grid')->toHtml());
    }

    #[Maho\Config\Route('/admin/catalog_pricehistory/exportCsv')]
    public function exportCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('pricehistory/adminhtml_report_grid');
        $this->_prepareDownloadResponse('price_reductions.csv', $grid->getCsvFile());
    }

    #[Maho\Config\Route('/admin/catalog_pricehistory/exportExcel')]
    public function exportExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('pricehistory/adminhtml_report_grid');
        $this->_prepareDownloadResponse('price_reductions.xml', $grid->getExcelFile());
    }

    #[Maho\Config\Route('/admin/catalog_pricehistory/history')]
    public function historyAction(): void
    {
        $this->_title($this->__('Reports'))->_title($this->__('Products'))->_title($this->__('Price History'));
        $this->loadLayout()->_setActiveMenu('report/products/price_history');
        $this->_addContent($this->getLayout()->createBlock('pricehistory/adminhtml_history'));
        $this->renderLayout();
    }

    #[Maho\Config\Route('/admin/catalog_pricehistory/historyGrid')]
    public function historyGridAction(): void
    {
        $this->getResponse()->setBody($this->getLayout()->createBlock('pricehistory/adminhtml_history_grid')->toHtml());
    }

    #[Maho\Config\Route('/admin/catalog_pricehistory/historyProduct')]
    public function historyProductAction(): void
    {
        $this->getResponse()->setBody($this->getLayout()->createBlock('pricehistory/adminhtml_catalog_product_tab_history')->toHtml());
    }

    #[Maho\Config\Route('/admin/catalog_pricehistory/historyExportCsv')]
    public function historyExportCsvAction(): void
    {
        $grid = $this->getLayout()->createBlock('pricehistory/adminhtml_history_grid');
        $this->_prepareDownloadResponse('price_history.csv', $grid->getCsvFile());
    }

    #[Maho\Config\Route('/admin/catalog_pricehistory/historyExportExcel')]
    public function historyExportExcelAction(): void
    {
        $grid = $this->getLayout()->createBlock('pricehistory/adminhtml_history_grid');
        $this->_prepareDownloadResponse('price_history.xml', $grid->getExcelFile());
    }

    #[\Override]
    protected function _isAllowed(): bool
    {
        $action = strtolower($this->getRequest()->getActionName());
        $resource = str_starts_with($action, 'history') ? 'report/products/price_history' : 'report/products/price_reductions';
        return Mage::getSingleton('admin/session')->isAllowed($resource);
    }
}
