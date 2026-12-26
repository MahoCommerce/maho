<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * An anchor category sorts the products of its subcategories by a calculated position. The user guide page
 * category-product-order.md describes the order.
 */
beforeEach(function (): void {
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();

    $store = Mage::app()->getDefaultStoreView();
    $this->indexer = Mage::getResourceSingleton('catalog/category_indexer_product');

    $insertAttribute = function (string $entityType, string $code, int $entityId, int $value): void {
        $attribute = Mage::getSingleton('eav/config')->getAttribute($entityType, $code);
        $this->db->insert($attribute->getBackend()->getTable(), [
            'entity_type_id' => (int) $attribute->getEntityTypeId(),
            'attribute_id' => (int) $attribute->getId(),
            'store_id' => 0,
            'entity_id' => $entityId,
            'value' => $value,
        ]);
    };

    $this->createCategory = function (string $parentPath, int $position): string {
        $table = Mage::getSingleton('core/resource')->getTableName('catalog/category');
        $type = Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Category::ENTITY);
        $parentIds = explode('/', $parentPath);
        $this->db->insert($table, [
            'entity_type_id' => (int) $type->getId(),
            'attribute_set_id' => (int) $type->getDefaultAttributeSetId(),
            'parent_id' => (int) end($parentIds),
            'path' => $parentPath,
            'position' => $position,
            'level' => count($parentIds),
            'children_count' => 0,
        ]);
        $id = (int) $this->db->lastInsertId($table);
        $this->db->update($table, ['path' => "{$parentPath}/{$id}"], ['entity_id = ?' => $id]);

        return "{$parentPath}/{$id}";
    };

    $this->createProduct = function (string $categoryPath, int $position) use ($insertAttribute, $store): int {
        $resource = Mage::getSingleton('core/resource');
        $table = $resource->getTableName('catalog/product');
        $type = Mage::getSingleton('eav/config')->getEntityType(Mage_Catalog_Model_Product::ENTITY);
        $this->db->insert($table, [
            'entity_type_id' => (int) $type->getId(),
            'attribute_set_id' => (int) $type->getDefaultAttributeSetId(),
            'type_id' => 'simple',
            'sku' => 'category-index-position-' . uniqid(),
        ]);
        $id = (int) $this->db->lastInsertId($table);
        $this->db->insert($resource->getTableName('catalog/product_website'), [
            'product_id' => $id,
            'website_id' => (int) $store->getWebsiteId(),
        ]);
        $insertAttribute(Mage_Catalog_Model_Product::ENTITY, 'status', $id, Mage_Catalog_Model_Product_Status::STATUS_ENABLED);
        $insertAttribute(Mage_Catalog_Model_Product::ENTITY, 'visibility', $id, Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH);
        $this->db->insert($resource->getTableName('catalog/category_product'), [
            'category_id' => (int) basename($categoryPath),
            'product_id' => $id,
            'position' => $position,
        ]);

        return $id;
    };

    $rootPath = (string) Mage::getModel('catalog/category')->load($store->getRootCategoryId())->getPath();
    $this->anchorPath = ($this->createCategory)($rootPath, 1);
    $insertAttribute(Mage_Catalog_Model_Category::ENTITY, 'is_anchor', (int) basename($this->anchorPath), 1);

    // The position in the anchor category by product ID, in the order of the category page
    $this->readPositions = fn(): array => array_map(intval(...), $this->db->fetchPairs($this->db->select()
        ->from(Mage::getSingleton('core/resource')->getTableName('catalog/category_product_index'), ['product_id', 'position'])
        ->where('category_id = ?', (int) basename($this->anchorPath))
        ->where('store_id = ?', (int) $store->getId())
        ->order(['position', 'product_id'])));
});

afterEach(function (): void {
    $this->db->rollBack();
});

it('gives the products of the subcategories the same positions in a full and in a partial reindex', function (): void {
    $child = ($this->createCategory)($this->anchorPath, 3);
    $middle = ($this->createCategory)($this->anchorPath, 1);
    $descendant = ($this->createCategory)(($this->createCategory)($middle, 1), 2);
    $childProduct = ($this->createProduct)($child, 0);
    $descendantProduct = ($this->createProduct)($descendant, 0);

    $this->indexer->reindexAll();
    $full = ($this->readPositions)();
    $this->indexer->reindexProductIds([$childProduct, $descendantProduct]);
    $partial = ($this->readPositions)();

    expect($full)->toHaveCount(2)
        ->and($full)->toBe($partial);
});

it('keeps the products of one subcategory together after a full reindex', function (): void {
    $child = ($this->createCategory)($this->anchorPath, 1);
    $grandchild = ($this->createCategory)($child, 1);
    $childFirst = ($this->createProduct)($child, 0);
    $childLast = ($this->createProduct)($child, 9999);
    $grandchildFirst = ($this->createProduct)($grandchild, 0);
    $grandchildLast = ($this->createProduct)($grandchild, 9999);

    $this->indexer->reindexAll();

    expect(array_keys(($this->readPositions)()))->toBe([$childFirst, $childLast, $grandchildFirst, $grandchildLast]);
});
