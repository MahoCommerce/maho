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
 * @param list<int> $productIds the products to read, or an empty list for all products
 * @return array<string, string> the index rows of the root category of each store view, as "store/product" =>
 *                               "is_parent/visibility"
 */
function moveStoresRootRows(array $productIds = []): array
{
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    $rows = [];
    foreach (Mage::app()->getStores() as $store) {
        $select = $adapter->select()
            ->from($resource->getTableName('catalog/category_product_index'), ['product_id', 'is_parent', 'visibility'])
            ->where('store_id = ?', (int) $store->getId())
            ->where('category_id = ?', (int) $store->getRootCategoryId());
        if ($productIds !== []) {
            $select->where('product_id IN (?)', $productIds);
        }
        foreach ($adapter->fetchAll($select) as $row) {
            $rows["{$store->getId()}/{$row['product_id']}"] = "{$row['is_parent']}/{$row['visibility']}";
        }
    }
    ksort($rows);
    return $rows;
}

function moveStoresReindexAll(): void
{
    Mage::getResourceSingleton('catalog/category_indexer_product')->reindexAll();
}

function moveStoresIsListed(int $storeId, int $productId): bool
{
    return Mage::getResourceModel('catalog/product_collection')->setStoreId($storeId)->addStoreFilter($storeId)
        ->setVisibility(Mage::getSingleton('catalog/product_visibility')->getVisibleInCatalogIds())
        ->addIdFilter([$productId])
        ->getAllIds() !== [];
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

it('gives each store view its own rows after a category move when a product is', function (
    array $values,
    array $storeValues,
    array $websiteIds,
    array $visibilities,
): void {
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->update(
        $resource->getTableName('core/store_group'),
        ['root_category_id' => $this->rootId],
        ['website_id = ?' => 2],
    );
    moveStoresReinit();
    $category = moveStoresCategory($this->rootId);
    $productId = moveStoresProduct($values, $storeValues, [(int) $category->getId()], $websiteIds);
    $expected = [];
    foreach ([1, 2, 5] as $storeId) {
        if (isset($visibilities[$storeId])) {
            $expected["{$storeId}/{$productId}"] = "0/{$visibilities[$storeId]}";
        }
    }
    $rows = static fn(): array => array_diff_key(moveStoresRootRows([$productId]), ["3/{$productId}" => 1, "4/{$productId}" => 1]);
    moveStoresReindexAll();
    expect($rows())->toBe($expected);

    $category->move($this->rootId, null);

    expect($rows())->toBe($expected);
    foreach ([1, 2, 5] as $storeId) {
        expect(moveStoresIsListed($storeId, $productId))
            ->toBe(in_array($visibilities[$storeId] ?? null, [MOVE_STORES_CATALOG, MOVE_STORES_BOTH], true));
    }
})->with([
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
]);

it('writes the same rows as a full reindex after', function (Closure $move): void {
    $categories = [
        'first' => moveStoresCategory($this->rootId),
        'anchor' => moveStoresCategory($this->rootId, 1),
        'second' => moveStoresCategory($this->secondRootId),
    ];
    $categories['deep'] = moveStoresCategory((int) $categories['first']->getId());
    $ids = array_map(static fn(Mage_Catalog_Model_Category $category): int => (int) $category->getId(), $categories);
    foreach ([
        [[], []],
        [[], [5 => ['status' => MOVE_STORES_OFF]]],
        [['status' => MOVE_STORES_OFF], [5 => ['status' => MOVE_STORES_ON]]],
        [[], [2 => ['visibility' => MOVE_STORES_HIDDEN]]],
        [['visibility' => MOVE_STORES_HIDDEN], [2 => ['visibility' => MOVE_STORES_BOTH]]],
    ] as [$values, $storeValues]) {
        moveStoresProduct($values, $storeValues, [$ids['first'], $ids['second']]);
        moveStoresProduct($values, $storeValues, [$ids['deep']]);
        moveStoresProduct($values, $storeValues, [$ids['anchor'], $this->rootId]);
        moveStoresProduct($values, $storeValues, []);
    }
    moveStoresReindexAll();

    $move($categories, $this->rootId, $this->secondRootId);
    $partial = moveStoresRootRows();
    moveStoresReindexAll();
    $full = moveStoresRootRows();

    expect(array_diff_assoc($partial, $full))->toBe([])
        ->and(array_diff_assoc($full, $partial))->toBe([]);
})->with([
    'a move to the end of the root category' => [
        static fn(array $categories, int $rootId) => $categories['first']->move($rootId, null),
    ],
    'a move from a subcategory to the root category' => [
        static fn(array $categories, int $rootId) => $categories['deep']->move($rootId, null),
    ],
    'a move from the root category to a subcategory' => [
        static fn(array $categories) => $categories['first']->move((int) $categories['anchor']->getId(), null),
    ],
    'a move between two subcategories' => [
        static fn(array $categories) => $categories['deep']->move((int) $categories['anchor']->getId(), null),
    ],
    'a move to the end of the root category of the second website' => [
        static fn(array $categories, int $rootId, int $secondRootId) => $categories['second']->move($secondRootId, null),
    ],
    'a move from one root category to the other' => [
        static fn(array $categories, int $rootId, int $secondRootId) => $categories['first']->move($secondRootId, null),
    ],
]);
