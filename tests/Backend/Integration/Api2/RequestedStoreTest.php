<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

/*
 * GHSA-w63g-3rf3-hfm5: the store parameter of the legacy REST API lets a guest or a customer read the admin store or
 * an inactive store view. The admin store gives the values of the default scope, so a guest sees a product or a
 * category that every store view hides. A guest or a customer reads only what the storefront of an active store
 * view shows. An admin reads any store.
 */

/**
 * @template T of Mage_Api2_Model_Resource
 * @param T $resource
 * @param array<string, mixed> $query
 * @return T
 */
function requestedStoreResource(Mage_Api2_Model_Resource $resource, string $userType, array $query = []): Mage_Api2_Model_Resource
{
    $resource->setRequest(new Mage_Api2_Model_Request(SymfonyRequest::create('/api/rest/products', 'GET', $query)));
    $resource->setResourceType('product');
    $resource->setUserType($userType);
    return $resource;
}

function requestedStoreCall(Mage_Api2_Model_Resource $resource, string $method, mixed ...$arguments): mixed
{
    return (fn(mixed ...$args): mixed => $this->{$method}(...$args))->call($resource, ...$arguments);
}

/**
 * Return the code of the error that _getStore() throws, or the ID of the store that it returns.
 *
 * @param array<string, mixed> $query
 */
function requestedStoreId(string $userType, array $query): int|string
{
    $resource = requestedStoreResource(new Mage_Catalog_Model_Api2_Product_Rest_Guest_V1(), $userType, $query);
    try {
        return (int) requestedStoreCall($resource, '_getStore')->getId();
    } catch (Mage_Api2_Exception $e) {
        return $e->getMessage() . ' ' . $e->getCode();
    }
}

/**
 * Return a store view that is active and is not the default store view, or skip the test.
 */
function requestedStoreOtherView(): Mage_Core_Model_Store
{
    $defaultId = (int) Mage::app()->getDefaultStoreView()?->getId();
    foreach (Mage::app()->getStores() as $store) {
        if ($store->getIsActive() && (int) $store->getId() !== $defaultId) {
            return $store;
        }
    }
    test()->markTestSkipped('The store has only one active store view');
}

/**
 * Return the ID of a product that the default store view shows, or skip the test.
 */
function requestedStoreShownProductId(): int
{
    $store = Mage::app()->getDefaultStoreView();
    $productId = (int) Mage::getResourceModel('catalog/product_collection')
        ->setStoreId($store->getId())
        ->addStoreFilter($store->getId())
        ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->addAttributeToFilter('visibility', Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setOrder('entity_id', 'ASC')
        ->setPageSize(1)
        ->getFirstItem()
        ->getId();
    if ($productId === 0) {
        test()->markTestSkipped('The default store view shows no product');
    }
    return $productId;
}

const REQUESTED_STORE_INVALID = 'Requested store is invalid 400';

describe('the store of a guest or a customer', function (): void {
    it('is the default store view when the request names no store', function (string $userType): void {
        $defaultId = (int) Mage::app()->getDefaultStoreView()->getId();

        expect(requestedStoreId($userType, []))->toBe($defaultId)
            ->and(requestedStoreId($userType, ['store' => '']))->toBe($defaultId)
            ->and(requestedStoreId($userType, ['store' => '0']))->toBe($defaultId);
    })->with(['guest', 'customer']);

    it('is the active store view that the request names', function (string $userType): void {
        $store = requestedStoreOtherView();

        expect(requestedStoreId($userType, ['store' => $store->getCode()]))->toBe((int) $store->getId())
            ->and(requestedStoreId($userType, ['store' => (string) $store->getId()]))->toBe((int) $store->getId());
    })->with(['guest', 'customer']);

    it('is never the admin store', function (string $userType): void {
        expect(requestedStoreId($userType, ['store' => 'admin']))->toBe(REQUESTED_STORE_INVALID);
    })->with(['guest', 'customer']);

    it('is never an inactive store view', function (string $userType): void {
        $store = requestedStoreOtherView();
        try {
            $store->setIsActive(false);
            expect(requestedStoreId($userType, ['store' => $store->getCode()]))->toBe(REQUESTED_STORE_INVALID);
        } finally {
            $store->setIsActive();
        }
    })->with(['guest', 'customer']);

    it('is never a store that does not exist', function (string $userType): void {
        expect(requestedStoreId($userType, ['store' => 'pest-no-such-store']))->toBe(REQUESTED_STORE_INVALID);
    })->with(['guest', 'customer', 'admin']);
});

describe('the store of an admin', function (): void {
    it('is the admin store when the request names no store or the admin store', function (): void {
        expect(requestedStoreId('admin', []))->toBe(Mage_Core_Model_App::ADMIN_STORE_ID)
            ->and(requestedStoreId('admin', ['store' => 'admin']))->toBe(Mage_Core_Model_App::ADMIN_STORE_ID);
    });

    it('is an inactive store view that the request names', function (): void {
        $store = requestedStoreOtherView();
        try {
            $store->setIsActive(false);
            expect(requestedStoreId('admin', ['store' => $store->getCode()]))->toBe((int) $store->getId());
        } finally {
            $store->setIsActive();
        }
    });
});

it('answers 400 to a store parameter that is a list, not a server error', function (string $userType): void {
    expect(requestedStoreId($userType, ['store' => ['1']]))->toBe(REQUESTED_STORE_INVALID);
})->with(['guest', 'customer', 'admin']);

it('refuses a product request of a guest for the admin store', function (): void {
    $resource = requestedStoreResource(new Mage_Catalog_Model_Api2_Product_Rest_Guest_V1(), 'guest', [
        'id' => (string) requestedStoreShownProductId(),
        'store' => 'admin',
    ]);

    expect(fn() => requestedStoreCall($resource, '_getProduct'))
        ->toThrow(Mage_Api2_Exception::class, 'Requested store is invalid');
});

it('reads the product list of a guest in the scope of the requested store view', function (): void {
    $store = requestedStoreOtherView();
    $resource = new class extends Mage_Catalog_Model_Api2_Product_Rest_Guest_V1 {
        public ?Mage_Catalog_Model_Resource_Product_Collection $collection = null;

        #[\Override]
        protected function _applyCategoryFilter(Mage_Catalog_Model_Resource_Product_Collection $collection): void
        {
            $this->collection = $collection;
            throw new LogicException('The test stops before the collection loads');
        }
    };
    requestedStoreResource($resource, 'guest', ['store' => $store->getCode()]);

    expect(fn() => requestedStoreCall($resource, '_retrieveCollection'))->toThrow(LogicException::class)
        ->and($resource->collection?->getStoreId())->toBe((int) $store->getId());
});

it('lists for a guest only the categories that the requested store view shows', function (): void {
    $store = Mage::app()->getDefaultStoreView();
    $other = requestedStoreOtherView();
    if ($other->getRootCategoryId() !== $store->getRootCategoryId()) {
        test()->markTestSkipped('The other store view has another root category');
    }
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Category::ENTITY, 'is_active');
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    // A category of the tree of the store that is active in both store views and has no value of its own in $other
    $row = $adapter->fetchRow($adapter->select()
        ->from(['cp' => $resource->getTableName('catalog/category_product')], ['product_id', 'category_id'])
        ->join(['c' => $resource->getTableName('catalog/category')], 'c.entity_id = cp.category_id', [])
        ->join(['a' => $attribute->getBackendTable()], 'a.entity_id = c.entity_id', [])
        ->joinLeft(['s' => $attribute->getBackendTable()], $adapter->quoteInto(
            's.entity_id = c.entity_id AND s.attribute_id = a.attribute_id AND s.store_id IN (?)',
            [(int) $store->getId(), (int) $other->getId()],
        ), [])
        ->where('c.path LIKE ?', Mage_Catalog_Model_Category::TREE_ROOT_ID . '/' . $store->getRootCategoryId() . '/%')
        ->where('a.attribute_id = ?', (int) $attribute->getId())
        ->where('a.store_id = ?', Mage_Core_Model_App::ADMIN_STORE_ID)
        ->where('a.value = ?', 1)
        ->where('s.value_id IS NULL')
        ->order('cp.category_id ASC')
        ->limit(1));
    if (!$row) {
        test()->markTestSkipped('The default store view has no active category with a product');
    }
    $categoryId = (int) $row['category_id'];
    $product = Mage::getModel('catalog/product')->load((int) $row['product_id']);
    $categoryIds = function (string $storeCode) use ($product): array {
        $resource = requestedStoreResource(new Mage_Catalog_Model_Api2_Product_Category_Rest_Guest_V1(), 'guest', ['store' => $storeCode]);
        requestedStoreCall($resource, '_setProduct', $product);
        return array_map(intval(...), requestedStoreCall($resource, '_getCategoryIds'));
    };

    /** @var Mage_Catalog_Model_Category $category */
    $category = Mage::getModel('catalog/category')->setStoreId((int) $other->getId())->load($categoryId);
    try {
        $category->setIsActive(0)->getResource()->saveAttribute($category, 'is_active');

        expect($categoryIds($store->getCode()))->toContain($categoryId)
            ->and($categoryIds($other->getCode()))->not->toContain($categoryId);
    } finally {
        $adapter->delete($attribute->getBackendTable(), [
            'entity_id = ?' => $categoryId,
            'attribute_id = ?' => (int) $attribute->getId(),
            'store_id = ?' => (int) $other->getId(),
        ]);
    }
});

it('filters the product list of a guest only by a category that the store view shows', function (): void {
    $store = Mage::app()->getDefaultStoreView();
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Category::ENTITY, 'is_active');
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    // An active category of the tree of the store with no value of its own in the store view
    $categoryId = (int) $adapter->fetchOne($adapter->select()
        ->from(['c' => $resource->getTableName('catalog/category')], ['entity_id'])
        ->join(['a' => $attribute->getBackendTable()], 'a.entity_id = c.entity_id', [])
        ->joinLeft(['s' => $attribute->getBackendTable()], $adapter->quoteInto(
            's.entity_id = c.entity_id AND s.attribute_id = a.attribute_id AND s.store_id = ?',
            (int) $store->getId(),
        ), [])
        ->where('c.path LIKE ?', Mage_Catalog_Model_Category::TREE_ROOT_ID . '/' . $store->getRootCategoryId() . '/%')
        ->where('a.attribute_id = ?', (int) $attribute->getId())
        ->where('a.store_id = ?', Mage_Core_Model_App::ADMIN_STORE_ID)
        ->where('a.value = ?', 1)
        ->where('s.value_id IS NULL')
        ->order('c.entity_id ASC')
        ->limit(1));
    if ($categoryId === 0) {
        test()->markTestSkipped('The default store view has no active category');
    }
    // With one store view, saveAttribute() writes the admin value, which the test must not change
    if (Mage::app()->isSingleStoreMode()) {
        test()->markTestSkipped('The store has only one store view');
    }
    // The router gives the category ID as a string
    $filter = function (string $userType) use ($categoryId): void {
        $resource = requestedStoreResource(new Mage_Catalog_Model_Api2_Product_Rest_Guest_V1(), $userType, ['category_id' => (string) $categoryId]);
        requestedStoreCall($resource, '_applyCategoryFilter', Mage::getResourceModel('catalog/product_collection'));
    };

    expect(fn() => $filter('guest'))->not->toThrow(Throwable::class);

    /** @var Mage_Catalog_Model_Category $category */
    $category = Mage::getModel('catalog/category')->setStoreId((int) $store->getId())->load($categoryId);
    try {
        $category->setIsActive(0)->getResource()->saveAttribute($category, 'is_active');

        expect(fn() => $filter('guest'))->toThrow(Mage_Api2_Exception::class, 'Category not found.')
            ->and(fn() => $filter('admin'))->not->toThrow(Throwable::class);
    } finally {
        $adapter->delete($attribute->getBackendTable(), [
            'entity_id = ?' => $categoryId,
            'attribute_id = ?' => (int) $attribute->getId(),
            'store_id = ?' => (int) $store->getId(),
        ]);
    }
});

it('does not list for a guest a category of another root category', function (): void {
    $store = Mage::app()->getDefaultStoreView();
    $productId = requestedStoreShownProductId();
    $root = Mage::getModel('catalog/category')
        ->setStoreId(Mage_Core_Model_App::ADMIN_STORE_ID)
        ->setName('Pest Other Root')
        ->setPath((string) Mage_Catalog_Model_Category::TREE_ROOT_ID)
        ->setIsActive(1)
        ->setAttributeSetId(Mage::getModel('catalog/category')->getDefaultAttributeSetId())
        ->save();
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    try {
        $child = Mage::getModel('catalog/category')
            ->setStoreId(Mage_Core_Model_App::ADMIN_STORE_ID)
            ->setName('Pest Other Root Child')
            ->setPath($root->getPath())
            ->setIsActive(1)
            ->setAttributeSetId(Mage::getModel('catalog/category')->getDefaultAttributeSetId())
            ->save();
        $adapter->insert($resource->getTableName('catalog/category_product'), [
            'category_id' => (int) $child->getId(),
            'product_id' => $productId,
            'position' => 0,
        ]);
        $guest = requestedStoreResource(new Mage_Catalog_Model_Api2_Product_Category_Rest_Guest_V1(), 'guest', ['store' => $store->getCode()]);
        requestedStoreCall($guest, '_setProduct', Mage::getModel('catalog/product')->load($productId));

        expect(requestedStoreCall($guest, '_getCategoryIds'))->not->toContain((int) $child->getId());
    } finally {
        if (isset($child)) {
            $adapter->delete($resource->getTableName('catalog/category_product'), ['category_id = ?' => (int) $child->getId()]);
        }
        $root->delete();
    }
});

it('lists for a guest the root category of the store view', function (): void {
    $store = Mage::app()->getDefaultStoreView();
    $productId = requestedStoreShownProductId();
    $rootId = (int) $store->getRootCategoryId();
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_write');
    $table = $resource->getTableName('catalog/category_product');
    $link = ['category_id = ?' => $rootId, 'product_id = ?' => $productId];
    $inserted = !$adapter->fetchOne($adapter->select()->from($table, ['category_id'])
        ->where('category_id = ?', $rootId)->where('product_id = ?', $productId));
    if ($inserted) {
        $adapter->insert($table, ['category_id' => $rootId, 'product_id' => $productId, 'position' => 0]);
    }
    try {
        $guest = requestedStoreResource(new Mage_Catalog_Model_Api2_Product_Category_Rest_Guest_V1(), 'guest', ['store' => $store->getCode()]);
        requestedStoreCall($guest, '_setProduct', Mage::getModel('catalog/product')->load($productId));

        expect(requestedStoreCall($guest, '_getCategoryIds'))->toContain($rootId);
    } finally {
        if ($inserted) {
            $adapter->delete($table, $link);
        }
    }
});
