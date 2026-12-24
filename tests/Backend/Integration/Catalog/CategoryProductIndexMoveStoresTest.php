<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A category move under a root category that is not an anchor rebuilds the index rows of that root category for each
 * store view of the root. The rows must be the ones that a full reindex writes. The position is left out: the
 * partial and the full reindex have always written different positions.
 *
 * In the sample data, store views 1 to 4 belong to website 1, and store view 5 belongs to website 2.
 */

const MOVE_STORES_ON = Mage_Catalog_Model_Product_Status::STATUS_ENABLED;
const MOVE_STORES_OFF = Mage_Catalog_Model_Product_Status::STATUS_DISABLED;
const MOVE_STORES_HIDDEN = Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE;
const MOVE_STORES_CATALOG = Mage_Catalog_Model_Product_Visibility::VISIBILITY_IN_CATALOG;
const MOVE_STORES_BOTH = Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH;

function moveStoresCategory(int $parentId, int $isAnchor = 0): Mage_Catalog_Model_Category
{
    $parent = Mage::getModel('catalog/category')->load($parentId);
    return Mage::getModel('catalog/category')->setStoreId(0)
        ->setAttributeSetId($parent->getDefaultAttributeSetId())
        ->setPath($parent->getPath())
        ->setName('Move test ' . uniqid())
        ->setIsActive(1)
        ->setIsAnchor($isAnchor)
        ->save();
}

/**
 * Move a category as a new request does: with its path read from the database
 */
function moveStoresMove(int $categoryId, int $parentId): void
{
    Mage::getModel('catalog/category')->load($categoryId)->move($parentId, null);
}

/**
 * Delete the value of a product for all store views, so only the values of its own that a store view has remain
 */
function moveStoresDeleteDefault(int $productId, string $attributeCode): void
{
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, $attributeCode);
    Mage::getSingleton('core/resource')->getConnection('core_write')->delete(
        $attribute->getBackend()->getTable(),
        ['entity_id = ?' => $productId, 'attribute_id = ?' => (int) $attribute->getId(), 'store_id = ?' => 0],
    );
}

function moveStoresUnsetAnchor(int $categoryId): void
{
    $resource = Mage::getSingleton('core/resource');
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Category::ENTITY, 'is_anchor');
    $resource->getConnection('core_write')->update(
        $attribute->getBackend()->getTable(),
        ['value' => 0],
        ['entity_id = ?' => $categoryId, 'attribute_id = ?' => (int) $attribute->getId()],
    );
}

/**
 * Read the stores again, in the app and in the indexer, after a change of the root category of a store group
 */
function moveStoresReinit(): void
{
    Mage::app()->cleanCache([Mage_Core_Model_Store_Group::CACHE_TAG]);
    Mage::app()->reinitStores();
    Mage::unregister('_resource_singleton/catalog/category_indexer_product');
}

/**
 * @param array<string, int> $values
 * @param array<int, array<string, int>> $storeValues the values that a store view has of its own, by store ID
 * @param list<int> $categoryIds
 * @param list<int> $websiteIds
 */
function moveStoresProduct(array $values, array $storeValues, array $categoryIds, array $websiteIds = [1, 2]): int
{
    $productId = (int) Mage::getModel('catalog/product')->setStoreId(0)->setTypeId('simple')
        ->setAttributeSetId(Mage::getModel('catalog/product')->getDefaultAttributeSetId())
        ->setSku('move-stores-' . uniqid())->setName('Move test')->setPrice(10.0)->setWeight(1)
        ->setStatus($values['status'] ?? MOVE_STORES_ON)->setVisibility($values['visibility'] ?? MOVE_STORES_BOTH)
        ->setTaxClassId(0)->setWebsiteIds($websiteIds)->setCategoryIds($categoryIds)
        ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 100])
        ->save()
        ->getId();
    foreach ($storeValues as $storeId => $data) {
        Mage::getSingleton('catalog/product_action')->updateAttributes([$productId], $data, $storeId);
    }
    return $productId;
}

/**
 * @return array<string, string> the index rows of the root category of each store view, as "store/product" =>
 *                               "is_parent/visibility"
 */
function moveStoresRootRows(): array
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    $rows = [];
    foreach (Mage::app()->getStores() as $store) {
        $select = $adapter->select()
            ->from($resource->getTableName('catalog/category_product_index'), ['product_id', 'is_parent', 'visibility'])
            ->where('store_id = ?', (int) $store->getId())
            ->where('category_id = ?', (int) $store->getRootCategoryId());
        foreach ($adapter->fetchAll($select) as $row) {
            $rows["{$store->getId()}/{$row['product_id']}"] = "{$row['is_parent']}/{$row['visibility']}";
        }
    }
    ksort($rows);
    return $rows;
}

function moveStoresIndexer(): Mage_Catalog_Model_Resource_Category_Indexer_Product
{
    return Mage::getResourceSingleton('catalog/category_indexer_product');
}

beforeEach(function (): void {
    Mage::getSingleton('core/resource')->getConnection('core_write')->beginTransaction();
    $this->rootId = (int) Mage::app()->getStore(1)->getRootCategoryId();
    $this->secondRootId = (int) Mage::app()->getStore(5)->getRootCategoryId();
    moveStoresUnsetAnchor($this->rootId);
    moveStoresUnsetAnchor($this->secondRootId);
});

afterEach(function (): void {
    Mage::getSingleton('core/resource')->getConnection('core_write')->rollBack();
    moveStoresReinit();
});

it('gives each store view its own rows after a category move when two websites share the root category', function (): void {
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->update(
        $resource->getTableName('core/store_group'),
        ['root_category_id' => $this->rootId],
        ['website_id = ?' => 2],
    );
    moveStoresReinit();
    $categoryId = (int) moveStoresCategory($this->rootId)->getId();
    // The values of the product, the values of one store view, the websites, and the expected visibility by store view
    $cases = [
        'the same in all store views' => [
            [], [], [1, 2], [1 => MOVE_STORES_BOTH, 2 => MOVE_STORES_BOTH, 5 => MOVE_STORES_BOTH],
        ],
        'hidden in the second store view' => [
            [], [2 => ['visibility' => MOVE_STORES_HIDDEN]], [1, 2],
            [1 => MOVE_STORES_BOTH, 2 => MOVE_STORES_HIDDEN, 5 => MOVE_STORES_BOTH],
        ],
        'visible in the second store view only' => [
            ['visibility' => MOVE_STORES_HIDDEN], [2 => ['visibility' => MOVE_STORES_CATALOG]], [1, 2],
            [1 => MOVE_STORES_HIDDEN, 2 => MOVE_STORES_CATALOG, 5 => MOVE_STORES_HIDDEN],
        ],
        'disabled in the second website' => [
            [], [5 => ['status' => MOVE_STORES_OFF]], [1, 2], [1 => MOVE_STORES_BOTH, 2 => MOVE_STORES_BOTH],
        ],
        'enabled in the second website only' => [
            ['status' => MOVE_STORES_OFF], [5 => ['status' => MOVE_STORES_ON]], [1, 2], [5 => MOVE_STORES_BOTH],
        ],
        'sold in the first website only' => [[], [], [1], [1 => MOVE_STORES_BOTH, 2 => MOVE_STORES_BOTH]],
        'sold in the second website only' => [[], [], [2], [5 => MOVE_STORES_BOTH]],
        'disabled everywhere' => [['status' => MOVE_STORES_OFF], [], [1, 2], []],
    ];
    $productIds = [];
    foreach ($cases as $name => [$values, $storeValues, $websiteIds]) {
        $productIds[$name] = moveStoresProduct($values, $storeValues, [$categoryId], $websiteIds);
    }
    moveStoresIndexer()->reindexAll();

    moveStoresMove($categoryId, $this->rootId);

    $rows = moveStoresRootRows();
    foreach ($cases as $name => [, , , $visibilities]) {
        foreach ([1, 2, 5] as $storeId) {
            $visibility = $visibilities[$storeId] ?? null;
            $isListed = Mage::getResourceModel('catalog/product_collection')->setStoreId($storeId)->addStoreFilter($storeId)
                ->setVisibility(Mage::getSingleton('catalog/product_visibility')->getVisibleInCatalogIds())
                ->addIdFilter([$productIds[$name]])
                ->getAllIds() !== [];
            expect($rows["{$storeId}/{$productIds[$name]}"] ?? null)
                ->toBe($visibility === null ? null : "0/{$visibility}", "{$name}, store view {$storeId}")
                ->and($isListed)
                ->toBe(in_array($visibility, [MOVE_STORES_CATALOG, MOVE_STORES_BOTH], true), "{$name}, store view {$storeId}");
        }
    }
});

it('writes the same rows as a full reindex after', function (Closure $move): void {
    $ids = [
        'root' => $this->rootId,
        'first' => (int) moveStoresCategory($this->rootId)->getId(),
        'anchor' => (int) moveStoresCategory($this->rootId, 1)->getId(),
        'secondRoot' => $this->secondRootId,
        'second' => (int) moveStoresCategory($this->secondRootId)->getId(),
    ];
    $ids['deep'] = (int) moveStoresCategory($ids['first'])->getId();
    $productIds = [];
    foreach ([[], [2 => ['visibility' => MOVE_STORES_HIDDEN]], [5 => ['status' => MOVE_STORES_OFF]]] as $storeValues) {
        foreach ([[$ids['first'], $ids['second']], [$ids['deep']], [$ids['anchor'], $ids['root']], []] as $categoryIds) {
            $productIds[] = moveStoresProduct([], $storeValues, $categoryIds);
        }
    }
    moveStoresIndexer()->reindexAll();

    $move($ids, $productIds);
    $partial = moveStoresRootRows();
    moveStoresIndexer()->reindexAll();
    $full = moveStoresRootRows();

    expect(array_diff_assoc($partial, $full))->toBe([])
        ->and(array_diff_assoc($full, $partial))->toBe([]);
})->with([
    'a move within the root category' => [static fn(array $ids) => moveStoresMove($ids['first'], $ids['root'])],
    'a move from a subcategory to the root category' => [static fn(array $ids) => moveStoresMove($ids['deep'], $ids['root'])],
    'a move from the root category to a subcategory' => [static fn(array $ids) => moveStoresMove($ids['first'], $ids['anchor'])],
    'a move from one root category to the other' => [static fn(array $ids) => moveStoresMove($ids['first'], $ids['secondRoot'])],
    'a move of a subcategory, then of its parent to the other root category' => [
        static function (array $ids): void {
            moveStoresMove($ids['deep'], $ids['first']);
            moveStoresMove($ids['first'], $ids['secondRoot']);
        },
    ],
    'a save of the products, then a move to the other root category' => [
        static function (array $ids, array $productIds): void {
            moveStoresIndexer()->reindexProductIds($productIds);
            moveStoresMove($ids['first'], $ids['secondRoot']);
        },
    ],
]);

it('keeps a product that has values in the store views only, after a category move', function (string $attributeCode, int $value): void {
    $categoryId = (int) moveStoresCategory($this->rootId)->getId();
    $productId = moveStoresProduct([], array_fill_keys([1, 2, 3, 4], [$attributeCode => $value]), [$categoryId], [1]);
    moveStoresDeleteDefault($productId, $attributeCode);
    moveStoresIndexer()->reindexAll();

    moveStoresMove($categoryId, $this->rootId);

    $rows = moveStoresRootRows();
    foreach ([1, 2, 3, 4] as $storeId) {
        expect($rows["{$storeId}/{$productId}"] ?? null)->toBe('0/' . MOVE_STORES_BOTH, "store view {$storeId}");
    }
})->with([
    'visibility' => ['visibility', MOVE_STORES_BOTH],
    'status' => ['status', MOVE_STORES_ON],
]);

it('keeps a product that has values in the store views only, after a move to the other root category', function (string $attributeCode, int $value): void {
    $parentId = (int) moveStoresCategory($this->rootId)->getId();
    $categoryId = (int) moveStoresCategory($parentId)->getId();
    $productId = moveStoresProduct([], array_fill_keys([1, 2, 3, 4, 5], [$attributeCode => $value]), [$categoryId]);
    moveStoresDeleteDefault($productId, $attributeCode);
    moveStoresIndexer()->reindexAll();

    // The first move leaves the category without rows for store view 5
    moveStoresMove($categoryId, $parentId);
    moveStoresMove($parentId, $this->secondRootId);
    $partial = moveStoresRootRows();
    moveStoresIndexer()->reindexAll();

    expect($partial["5/{$productId}"] ?? null)->toBe('0/' . MOVE_STORES_BOTH)
        ->and($partial)->toBe(moveStoresRootRows());
})->with([
    'visibility' => ['visibility', MOVE_STORES_BOTH],
    'status' => ['status', MOVE_STORES_ON],
]);

it('rebuilds the rows of the other products when a product has no visibility value at all', function (): void {
    $categoryId = (int) moveStoresCategory($this->rootId)->getId();
    $otherId = moveStoresProduct([], [], [$categoryId], [1]);
    $productId = moveStoresProduct([], [], [], [1]);
    moveStoresDeleteDefault($productId, 'visibility');
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')
        ->delete($resource->getTableName('catalog/category_product_index'), ['product_id = ?' => $productId]);

    moveStoresMove($categoryId, $this->rootId);

    $rows = moveStoresRootRows();
    foreach ([1, 2, 3, 4] as $storeId) {
        expect($rows["{$storeId}/{$otherId}"] ?? null)->toBe('0/' . MOVE_STORES_BOTH, "store view {$storeId}")
            ->and($rows)->not->toHaveKey("{$storeId}/{$productId}");
    }
});

it('keeps the rows of the products of a root category for the store views of another root category', function (): void {
    $parentId = (int) moveStoresCategory($this->rootId)->getId();
    $categoryId = (int) moveStoresCategory($parentId)->getId();
    $productId = moveStoresProduct([], [], [$this->rootId]);
    moveStoresIndexer()->reindexAll();

    moveStoresMove($categoryId, $parentId);

    $products = Mage::getResourceModel('catalog/product_collection')->setStoreId(5)
        ->addCategoryFilter(Mage::getModel('catalog/category')->setStoreId(5)->load($this->rootId))
        ->addIdFilter([$productId]);
    expect($products->getAllIds())->toHaveCount(1);
});
