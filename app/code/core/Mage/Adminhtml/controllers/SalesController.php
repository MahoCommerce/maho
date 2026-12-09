<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_SalesController extends Mage_Adminhtml_Controller_Action
{
    public const string ADMIN_RESOURCE = 'sales';

    /**
     * Additional initialization
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->setUsedModuleName('Mage_Sales');
    }

    #[Maho\Config\Route('/admin/sales/index')]
    public function indexAction(): void
    {
        $this->loadLayout();
        $this->_setActiveMenu('sales');
        $this->_addBreadcrumb($this->__('Sales'), $this->__('Sales'));
        $this->_addBreadcrumb($this->__('Orders'), $this->__('Orders'));
        $this->renderLayout();
    }
}
