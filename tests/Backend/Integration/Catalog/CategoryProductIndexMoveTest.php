<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A category move deletes the index rows of the old and the new parent. When a parent is a root category that is
 * not an anchor, the indexer must put back the root rows of the products that no category holds.
 */
beforeEach(function (): void {
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();
});

afterEach(function (): void {
    $this->db->rollBack();
});

it('keeps the root category rows when a category moves directly under a root category that is not an anchor', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $db = $this->db;
    $store = Mage::app()->getDefaultStoreView();
    $storeId = (int) $store->getId();
    $rootId = (int) $store->getRootCategoryId();
    $categoryTable = $resource->getTableName('catalog/category');
    $productTable = $resource->getTableName('catalog/product');
    $indexTable = $resource->getTableName('catalog/category_product_index');

    $isAnchor = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Category::ENTITY, 'is_anchor');
    $db->delete($isAnchor->getBackend()->getTable(), [
        'entity_id = ?' => $rootId,
        'attribute_id = ?' => (int) $isAnchor->getId(),
    ]);
    $db->insert($isAnchor->getBackend()->getTable(), [
        'entity_type_id' => (int) $isAnchor->getEntityTypeId(),
        'attribute_id' => (int) $isAnchor->getId(),
        'store_id' => 0,
        'entity_id' => $rootId,
        'value' => 0,
    ]);

    $childId = (int) $db->fetchOne($db->select()
        ->from($categoryTable, ['entity_id'])
        ->where('parent_id = ?', $rootId)
        ->order('entity_id')
        ->limit(1));
    expect($childId)->toBeGreaterThan(0);

    $productType = Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Product::ENTITY);
    $db->insert($productTable, [
        'entity_type_id' => (int) $productType->getId(),
        'attribute_set_id' => (int) $productType->getDefaultAttributeSetId(),
        'type_id' => 'simple',
        'sku' => 'category-index-move-' . uniqid(),
    ]);
    $productId = (int) $db->lastInsertId($productTable);
    $db->insert($resource->getTableName('catalog/product_website'), [
        'product_id' => $productId,
        'website_id' => (int) $store->getWebsiteId(),
    ]);
    $values = [
        'status' => Mage_Catalog_Model_Product_Status::STATUS_ENABLED,
        'visibility' => Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH,
    ];
    foreach ($values as $code => $value) {
        $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, $code);
        $db->insert($attribute->getBackend()->getTable(), [
            'entity_type_id' => (int) $productType->getId(),
            'attribute_id' => (int) $attribute->getId(),
            'store_id' => 0,
            'entity_id' => $productId,
            'value' => $value,
        ]);
    }

    $event = Mage::getModel('index/event');
    $event->addNewData('affected_category_ids', [$childId, $rootId]);
    Mage::getResourceSingleton('catalog/category_indexer_product')->catalogCategorySave($event);

    $rows = (int) $db->fetchOne($db->select()
        ->from($indexTable, [new Maho\Db\Expr('COUNT(*)')])
        ->where('category_id = ?', $rootId)
        ->where('product_id = ?', $productId)
        ->where('store_id = ?', $storeId));
    expect($rows)->toBe(1);
});
