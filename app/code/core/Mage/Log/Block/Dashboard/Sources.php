<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Log
 */

declare(strict_types=1);

/**
 * Traffic sources block for dashboard
 */
class Mage_Log_Block_Dashboard_Sources extends Mage_Adminhtml_Block_Dashboard_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('log/dashboard/sources.phtml');
    }

    /**
     * Get traffic sources breakdown
     *
     * @return array<string, int> the number of visitors, by referrer domain or 'direct'
     */
    public function getSources(): array
    {
        return Mage::helper('log/dashboard')->getTrafficSources(7, 10);
    }

    /**
     * Calculate percentage for a source
     */
    public function calculatePercentage(int $count, int $total): float
    {
        if ($total === 0) {
            return 0.0;
        }
        return round(($count / $total) * 100, 1);
    }

    /**
     * Format domain for display
     */
    public function formatDomain(string $domain): string
    {
        if ($domain === 'direct') {
            return $this->__('Direct / No referrer');
        }
        return $domain;
    }
}
