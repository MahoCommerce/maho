<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Log
 */

declare(strict_types=1);

/**
 * Engagement metrics block for dashboard (conversion, new vs returning)
 *
 * @phpstan-import-type CustomerConversion from Mage_Log_Helper_Dashboard
 * @phpstan-import-type NewVsReturning from Mage_Log_Helper_Dashboard
 */
class Mage_Log_Block_Dashboard_Engagement extends Mage_Adminhtml_Block_Dashboard_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('log/dashboard/engagement.phtml');
    }

    /**
     * Get customer conversion metrics
     *
     * @return CustomerConversion
     */
    public function getConversion(): array
    {
        return Mage::helper('log/dashboard')->getCustomerConversion(7);
    }

    /**
     * Get new vs returning visitors
     *
     * @return NewVsReturning
     */
    public function getNewVsReturning(): array
    {
        return Mage::helper('log/dashboard')->getNewVsReturning(7);
    }

    /**
     * Calculate percentage
     */
    public function calculatePercentage(int $count, int $total): float
    {
        if ($total === 0) {
            return 0.0;
        }
        return round(($count / $total) * 100, 1);
    }
}
