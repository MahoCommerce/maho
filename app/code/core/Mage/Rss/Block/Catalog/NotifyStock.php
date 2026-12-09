<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Rss
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Rss_Block_Catalog_NotifyStock extends Mage_Rss_Block_Abstract
{
    /**
     * Cache tag constant for feed notify stock
     */
    public const string CACHE_TAG = 'block_html_rss_catalog_notifystock';

    #[\Override]
    protected function _construct(): void
    {
        $this->setCacheTags([self::CACHE_TAG]);
        /*
        * setting cache to save the rss for 10 minutes
        */
        $this->setCacheKey('rss_catalog_notifystock');
        $this->setCacheLifetime(600);
    }

    /**
     * Render RSS
     */
    #[\Override]
    protected function _toHtml(): string
    {
        $newUrl = Mage::getUrl('rss/catalog/notifystock');
        $title = Mage::helper('rss')->__('Low Stock Products');

        $rssObj = Mage::getModel('rss/rss');
        $data = [
            'title'       => $title,
            'description' => $title,
            'link'        => $newUrl,
            'charset'     => 'UTF-8',
        ];
        $rssObj->_addHeader($data);

        $globalNotifyStockQty = Mage::getStoreConfigAsFloat(
            Mage_CatalogInventory_Model_Stock_Item::XML_PATH_NOTIFY_STOCK_QTY,
        );
        /** @var Mage_Catalog_Model_Product $product */
        $product = Mage::getModel('catalog/product');
        $collection = $product->getCollection();
        Mage::getResourceModel('cataloginventory/stock')->addLowStockFilter($collection, [
            'qty',
            'notify_stock_qty',
            'low_stock_date',
            'use_config' => 'use_config_notify_stock_qty',
        ]);
        $collection
            ->addAttributeToSelect('name', true)
            ->addAttributeToFilter(
                'status',
                ['in' => Mage::getSingleton('catalog/product_status')->getVisibleStatusIds()],
            )
            ->setOrder('low_stock_date');
        Mage::dispatchEvent('rss_catalog_notify_stock_collection_select', ['collection' => $collection]);

        /*
        using resource iterator to load the data one by one
        instead of loading all at the same time. loading all data at the same time can cause the big memory allocation.
        */
        Mage::getSingleton('core/resource_iterator')->walk(
            $collection->getSelect(),
            [$this->addNotifyItemXmlCallback(...)],
            ['rssObj' => $rssObj, 'product' => $product, 'globalQty' => $globalNotifyStockQty],
        );

        return $rssObj->createRssXml();
    }

    /**
     * Adds single product to feed
     *
     * @param array{rssObj: Mage_Rss_Model_Rss, product: Mage_Catalog_Model_Product, globalQty: float, row: array<string, DbValue>, idx: int} $args
     */
    public function addNotifyItemXmlCallback(array $args): void
    {
        $product = $args['product'];
        $product->setData($args['row']);
        $url = Mage::helper('adminhtml')->getUrl(
            'adminhtml/catalog_product/edit/',
            ['id' => $product->getId(), '_secure' => true, '_nosecret' => true],
        );
        $qty = 1 * $product->getQty();
        $description = Mage::helper('rss')->__('%s has reached a quantity of %s.', $this->escapeHtml($product->getName()), $qty);
        $rssObj = $args['rssObj'];
        $data = [
            'title'         => $product->getName(),
            'link'          => $url,
            'description'   => $description,
        ];
        $rssObj->_addEntry($data);
    }
}
