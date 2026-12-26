<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A category move deletes the index rows of the old and the new parent. When a parent is a root category that is
 * not an anchor, the indexer must put back the root rows for each store view.
 */
beforeEach(function (): void {
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();

    $resource = Mage::getSingleton('core/resource');
    $store = Mage::app()->getDefaultStoreView();
    $this->rootId = (int) $store->getRootCategoryId();
    $categoryTable = $resource->getTableName('catalog/category');
    $productTable = $resource->getTableName('catalog/product');

    $isAnchor = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Category::ENTITY, 'is_anchor');
    $this->db->delete($isAnchor->getBackend()->getTable(), [
        'entity_id = ?' => $this->rootId,
        'attribute_id = ?' => (int) $isAnchor->getId(),
    ]);
    $this->db->insert($isAnchor->getBackend()->getTable(), [
        'entity_type_id' => (int) $isAnchor->getEntityTypeId(),
        'attribute_id' => (int) $isAnchor->getId(),
        'store_id' => 0,
        'entity_id' => $this->rootId,
        'value' => 0,
    ]);

    $this->childId = (int) $this->db->fetchOne($this->db->select()
        ->from($categoryTable, ['entity_id'])
        ->where('parent_id = ?', $this->rootId)
        ->order('entity_id')
        ->limit(1));
    expect($this->childId)->toBeGreaterThan(0);

    $productType = Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Product::ENTITY);
    $this->db->insert($productTable, [
        'entity_type_id' => (int) $productType->getId(),
        'attribute_set_id' => (int) $productType->getDefaultAttributeSetId(),
        'type_id' => 'simple',
        'sku' => 'category-index-move-' . uniqid(),
    ]);
    $this->productId = (int) $this->db->lastInsertId($productTable);
    $this->db->insert($resource->getTableName('catalog/product_website'), [
        'product_id' => $this->productId,
        'website_id' => (int) $store->getWebsiteId(),
    ]);
    $values = [
        'status' => Mage_Catalog_Model_Product_Status::STATUS_ENABLED,
        'visibility' => Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH,
    ];
    foreach ($values as $code => $value) {
        $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, $code);
        $this->db->insert($attribute->getBackend()->getTable(), [
            'entity_type_id' => (int) $productType->getId(),
            'attribute_id' => (int) $attribute->getId(),
            'store_id' => 0,
            'entity_id' => $this->productId,
            'value' => $value,
        ]);
    }

    // The visibility of the product in the root category, by store ID
    $this->moveAndReadRootRows = function (): array {
        $event = Mage::getModel('index/event');
        $event->addNewData('affected_category_ids', [$this->childId, $this->rootId]);
        Mage::getResourceSingleton('catalog/category_indexer_product')->catalogCategorySave($event);

        return array_map(intval(...), $this->db->fetchPairs($this->db->select()
            ->from(Mage::getSingleton('core/resource')->getTableName('catalog/category_product_index'), ['store_id', 'visibility'])
            ->where('category_id = ?', $this->rootId)
            ->where('product_id = ?', $this->productId)));
    };
});

afterEach(function (): void {
    $this->db->rollBack();
});

it('keeps the root category rows when a category moves directly under a root category that is not an anchor', function (): void {
    $storeId = (int) Mage::app()->getDefaultStoreView()->getId();

    expect(($this->moveAndReadRootRows)())->toHaveKey($storeId);
});

it('gives each store view its own visibility of a subcategory product after a category move', function (): void {
    $store = Mage::app()->getDefaultStoreView();
    $otherStoreId = (int) array_find(
        $store->getGroup()->getStores(),
        fn(Mage_Core_Model_Store $other): bool => $other->getId() !== $store->getId(),
    )?->getId();
    expect($otherStoreId)->toBeGreaterThan(0);

    $this->db->insert(Mage::getSingleton('core/resource')->getTableName('catalog/category_product'), [
        'category_id' => $this->childId,
        'product_id' => $this->productId,
        'position' => 0,
    ]);
    Mage::getSingleton('catalog/product_action')->updateAttributes(
        [$this->productId],
        ['visibility' => Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE],
        $otherStoreId,
    );

    $rows = ($this->moveAndReadRootRows)();

    expect($rows[(int) $store->getId()] ?? null)->toBe(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->and($rows[$otherStoreId] ?? null)->toBe(Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE);
});
