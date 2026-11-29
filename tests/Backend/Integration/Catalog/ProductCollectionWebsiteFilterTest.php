<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('sorts by an attribute a product list that is filtered on two websites', function () {
    $websiteIds = [(int) Mage::app()->getDefaultStoreView()->getWebsiteId(), 0];

    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_read');
    $expected = array_map(intval(...), $adapter->fetchCol(
        $adapter->select()
            ->distinct(true)
            ->from($resource->getTableName('catalog/product_website'), ['product_id'])
            ->where('website_id IN(?)', $websiteIds),
    ));
    sort($expected);

    $collection = Mage::getResourceModel('catalog/product_collection')
        ->addWebsiteFilter($websiteIds)
        ->addAttributeToSort('name');
    $ids = array_map(intval(...), array_keys($collection->getItems()));

    expect($collection->getSelect()->getPart(Maho\Db\Select::DISTINCT))->toBeFalse()
        ->and($collection->getSize())->toBe(count($expected));
    sort($ids);
    expect($ids)->toBe($expected);
});
