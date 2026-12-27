<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function urlCleanupAddRewrite(Maho\Db\Adapter\AdapterInterface $adapter, int $storeId, ?int $categoryId): int
{
    $table = Mage::getSingleton('core/resource')->getTableName('core/url_rewrite');
    $path = uniqid('url-cleanup-', true);
    $adapter->insert($table, [
        'store_id' => $storeId,
        'category_id' => $categoryId,
        'id_path' => $path,
        'request_path' => $path . '.html',
        'target_path' => 'catalog/category/view/id/' . (int) $categoryId,
        'is_system' => 1,
    ]);
    return (int) $adapter->lastInsertId($table);
}

test('deletes the rewrites of a store for the categories outside its tree, and keeps the others', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $resource = Mage::getResourceModel('catalog/url');
    $storeId = (int) Mage::app()->getDefaultStoreView()->getId();
    $otherStoreId = 0;
    foreach (Mage::app()->getStores() as $store) {
        if ((int) $store->getId() !== $storeId) {
            $otherStoreId = (int) $store->getId();
            break;
        }
    }
    $store = $resource->getStores($storeId);
    $rootId = (int) $store->getRootCategoryId();
    $childId = (int) $adapter->fetchOne($adapter->select()
        ->from(Mage::getSingleton('core/resource')->getTableName('catalog/category'), ['entity_id'])
        ->where('path LIKE ?', $store->getRootCategoryPath() . '/%')
        ->limit(1));
    expect($childId)->toBeGreaterThan(0);
    $table = Mage::getSingleton('core/resource')->getTableName('core/url_rewrite');

    $adapter->beginTransaction();
    try {
        $kept = [
            urlCleanupAddRewrite($adapter, $storeId, $rootId),
            urlCleanupAddRewrite($adapter, $storeId, $childId),
            urlCleanupAddRewrite($adapter, $storeId, null),
        ];
        // Category 1 is the root of every tree, so it is outside the tree of each store
        $deleted = [urlCleanupAddRewrite($adapter, $storeId, 1)];
        if ($otherStoreId) {
            $kept[] = urlCleanupAddRewrite($adapter, $otherStoreId, $childId);
        }

        $resource->clearStoreCategoriesInvalidRewrites($storeId);

        $left = array_map(intval(...), $adapter->fetchCol($adapter->select()
            ->from($table, ['url_rewrite_id'])
            ->where('url_rewrite_id IN (?)', [...$kept, ...$deleted])
            ->order('url_rewrite_id')));
        expect($left)->toBe($kept);
    } finally {
        $adapter->rollBack();
    }
});
