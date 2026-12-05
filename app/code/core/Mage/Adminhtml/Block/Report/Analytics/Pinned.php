<?php

/**
 * The reports that the administrator pinned in Reports > Analytics, as cards on the admin dashboard.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Report_Analytics_Pinned extends Mage_Adminhtml_Block_Report_Analytics
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('report/analytics/pinned.phtml');
    }

    #[\Override]
    public function getConfig(): array
    {
        return ['mode' => 'dashboard'] + parent::getConfig();
    }

    #[\Override]
    protected function _toHtml(): string
    {
        $adminUserId = (int) Mage::helper('adminnotification')->getCurrentAdminUserId();
        if (!Mage::getSingleton('admin/session')->isAllowed('report/analytics')
            || Mage::getService('reports/savedReport')->pinnedIds($adminUserId) === []
        ) {
            return '';
        }
        return parent::_toHtml();
    }
}
