<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Log
 */

declare(strict_types=1);

/**
 * Entry and exit pages block for dashboard
 *
 * @phpstan-import-type EntryPages from Mage_Log_Helper_Dashboard
 * @phpstan-import-type ExitPages from Mage_Log_Helper_Dashboard
 */
class Mage_Log_Block_Dashboard_EntryExit extends Mage_Adminhtml_Block_Dashboard_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->setTemplate('log/dashboard/entry_exit.phtml');
    }

    /**
     * Get entry (landing) pages
     *
     * @return EntryPages
     */
    public function getEntryPages(): array
    {
        return Mage::helper('log/dashboard')->getEntryPages(7, 10);
    }

    /**
     * Get exit pages
     *
     * @return ExitPages
     */
    public function getExitPages(): array
    {
        return Mage::helper('log/dashboard')->getExitPages(7, 10);
    }

    /**
     * Get URL path for display
     */
    public function getDisplayPath(string $url): string
    {
        $parsedUrl = parse_url($url);
        $path = $parsedUrl['path'] ?? '/';

        // If it's already a friendly URL (not an internal route), return as-is
        if (!str_contains($path, '/catalog/') && !str_contains($path, '/customer/')) {
            return $path ?: '/';
        }

        // For old data with internal URLs, try to find the friendly version
        $internalPath = ltrim($path, '/');
        $adapter = Mage::getSingleton('core/resource')->getConnection('core_read');
        $select = $adapter->select()
            ->from(Mage::getSingleton('core/resource')->getTableName('core/url_rewrite'), ['request_path'])
            ->where('target_path = ?', $internalPath)
            ->where('store_id > 0')
            ->limit(1);

        $friendlyPath = $adapter->fetchOne($select);

        return $friendlyPath ? '/' . $friendlyPath : $path;
    }
}
