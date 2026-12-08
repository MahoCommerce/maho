<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_AdminActivityLog
 */

declare(strict_types=1);

class Maho_AdminActivityLog_Block_Adminhtml_Activity_Grid_Renderer_Url extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract
{
    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        $value = $row->getData($this->getColumn()->getIndex());
        if (!$value) {
            return '';
        }

        $parsedUrl = parse_url((string) $value);
        $path = $parsedUrl['path'] ?? '';
        $query = isset($parsedUrl['query']) ? '?' . $parsedUrl['query'] : '';

        $shortUrl = $path . $query;
        if (strlen($shortUrl) > 50) {
            $shortUrl = substr($shortUrl, 0, 47) . '...';
        }

        return '<span title="' . $this->escapeHtml($value) . '">' . $this->escapeHtml($shortUrl) . '</span>';
    }

    #[\Override]
    public function renderExport(\Maho\DataObject $row): string
    {
        $value = $row->getData($this->getColumn()->getIndex());
        if (!$value) {
            return '';
        }

        // Return the full URL for CSV export - no truncation, no HTML
        return (string) $value;
    }
}
