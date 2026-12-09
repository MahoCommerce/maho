<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

class Maho_Blog_Block_Adminhtml_Post_Grid_Renderer_Image extends Mage_Adminhtml_Block_Widget_Grid_Column_Renderer_Abstract
{
    #[\Override]
    public function render(\Maho\DataObject $row): string
    {
        $value = $row->getData($this->getColumn()->getIndex());

        if (!$value) {
            return '';
        }

        $storeId = (int) Mage::app()->getDefaultStoreView()?->getId();
        $imageUrl = Mage::helper('core/image')->init(Maho_Blog_Model_Post_Image::ENTITY, (string) $value, $storeId)?->getUrl(100)
            ?? Mage::getBaseUrl('media') . 'blog/' . $value;

        return sprintf(
            '<img src="%s" alt="%s" style="width: 50px; height: 50px; object-fit: cover;">',
            $this->escapeHtml($imageUrl),
            $this->escapeHtml($row->getTitle()),
        );
    }
}
