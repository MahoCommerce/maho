<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Rss
 */

declare(strict_types=1);

class Mage_Rss_Model_Observer
{
    protected Mage_Core_Model_App $_app;

    /**
     * @param array{app?: Mage_Core_Model_App} $args
     */
    public function __construct(array $args = [])
    {
        $this->_app = $args['app'] ?? Mage::app();
    }

    /**
     * Clean cache for catalog review rss
     */
    #[Maho\Config\Observer('review_save_after', area: 'frontend')]
    public function reviewSaveAfter(\Maho\Event\Observer $observer): void
    {
        $this->_cleanCache(Mage_Rss_Block_Catalog_Review::CACHE_TAG);
    }

    /**
     * Clean cache for notify stock rss
     */
    #[Maho\Config\Observer('sales_order_save_after', area: 'frontend', id: 'notifystock')]
    public function salesOrderItemSaveAfterNotifyStock(\Maho\Event\Observer $observer): void
    {
        $this->_cleanCache(Mage_Rss_Block_Catalog_NotifyStock::CACHE_TAG);
    }

    /**
     * Clean cache for catalog new orders rss
     */
    #[Maho\Config\Observer('sales_order_save_after', area: 'frontend', id: 'ordernew')]
    public function salesOrderItemSaveAfterOrderNew(\Maho\Event\Observer $observer): void
    {
        $this->_cleanCache(Mage_Rss_Block_Order_New::CACHE_TAG);
    }

    /**
     * Cleaning cache
     */
    protected function _cleanCache(string $tag): void
    {
        if (Mage::helper('rss')->isRssEnabled()) {
            $this->_app->cleanCache([$tag]);
        }
    }
}
