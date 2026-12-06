<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Log
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DeviceBreakdown from Mage_Log_Helper_Dashboard
 */
class Mage_Log_Block_Dashboard_Devices extends Mage_Adminhtml_Block_Dashboard_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('log/dashboard/devices.phtml');
    }

    /**
     * Get device and browser breakdown
     *
     * @return DeviceBreakdown
     */
    public function getBreakdown(): array
    {
        return Mage::helper('log/dashboard')->getDeviceBreakdown(7);
    }

    public function calculatePercentage(int $count, int $total): float
    {
        if ($total === 0) {
            return 0.0;
        }
        return round(($count / $total) * 100, 1);
    }

    public function getDeviceIcon(string $device): string
    {
        $icons = [
            'desktop' => 'device-desktop',
            'tablet' => 'device-tablet',
            'mobile' => 'device-mobile',
        ];
        $iconName = $icons[$device] ?? null;
        return $iconName ? $this->getIconSvg($iconName) : '';
    }

    public function getBrowserIcon(string $browser): string
    {
        $iconName = 'brand-' . strtolower(str_replace(' ', '', $browser));
        $icon = $this->getIconSvg($iconName);
        return $icon ?: $this->getIconSvg('browser');
    }
}
