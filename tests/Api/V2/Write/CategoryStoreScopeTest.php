<?php

/**
 * SPDX-FileCopyrightText: 2026-2027 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Tests\Helpers\ApiV2Helper;

/**
 * API v2 store-scoped category write tests.
 *
 * Verifies that category updates follow the same EAV write-scope contract as
 * products: global writes without ?store=, store-view overrides with it, and
 * useDefault to drop an override.
 *
 * @group write
 */

const CAT_SCOPE_STORE_CODE = 'apitest_scope_cat';
const CAT_RESTRICT_WEBSITE_CODE = 'apitest_cat_rw';
const CAT_RESTRICT_STORE_CODE = 'apitest_cat_rs';

function catScopeStoreId(): int
{
    return (int) ($GLOBALS['_cat_scope_store_id'] ?? 0);
}

function catRestrictStoreId(): int
{
    return (int) ($GLOBALS['_cat_restrict_store_id'] ?? 0);
}

function catRestrictRootId(): int
{
    return (int) ($GLOBALS['_cat_restrict_root_id'] ?? 0);
}

/** Read the raw name rows for a category keyed by store_id, straight from EAV. */
function categoryNameRowsByStore(int $categoryId): array
{
    ApiV2Helper::ensureMahoBootstrapped();
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_read');
    $attributeId = (int) Mage::getSingleton('eav/config')
        ->getAttribute(Mage_Catalog_Model_Category::ENTITY, 'name')
        ->getId();

    $select = $adapter->select()
        ->from($resource->getTableName('catalog_category_entity_varchar'), ['store_id', 'value'])
        ->where('entity_id = ?', $categoryId)
        ->where('attribute_id = ?', $attributeId);

    $rows = [];
    foreach ($adapter->fetchAll($select) as $row) {
        $rows[(int) $row['store_id']] = $row['value'];
    }
    return $rows;
}

/** Codes of the attributes that have a value row for a category in one store, from every EAV value table. */
function categoryStoreValueCodes(int $categoryId, int $storeId): array
{
    ApiV2Helper::ensureMahoBootstrapped();
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_read');

    $codes = [];
    foreach (['varchar', 'text', 'int', 'decimal', 'datetime'] as $type) {
        $select = $adapter->select()
            ->from(['v' => $resource->getTableName("catalog_category_entity_{$type}")], [])
            ->join(['a' => $resource->getTableName('eav_attribute')], 'a.attribute_id = v.attribute_id', ['attribute_code'])
            ->where('v.entity_id = ?', $categoryId)
            ->where('v.store_id = ?', $storeId);
        $codes = array_merge($codes, $adapter->fetchCol($select));
    }
    sort($codes);
    return $codes;
}

beforeAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();

    $existing = Mage::getModel('core/store')->load(CAT_SCOPE_STORE_CODE, 'code');
    if ($existing->getId()) {
        $GLOBALS['_cat_scope_store_id'] = (int) $existing->getId();
    } else {
        $website = Mage::app()->getWebsite(1);
        $store = Mage::getModel('core/store');
        $store->setCode(CAT_SCOPE_STORE_CODE)
            ->setWebsiteId((int) $website->getId())
            ->setGroupId((int) $website->getDefaultGroupId())
            ->setName('API Category Scope Test Store')
            ->setIsActive()
            ->setSortOrder(98)
            ->save();
        $GLOBALS['_cat_scope_store_id'] = (int) $store->getId();
    }

    // A store whose group points at its OWN root category, so a token
    // restricted to it has a category tree disjoint from the default store's.
    $restrictStore = Mage::getModel('core/store')->load(CAT_RESTRICT_STORE_CODE, 'code');
    if (!$restrictStore->getId()) {
        $rootCategory = Mage::getModel('catalog/category');
        $rootCategory->setStoreId(0)
            ->setName('API Cat Restrict Root')
            ->setIsActive(1)
            ->setPath('1')
            ->save();

        $restrictWebsite = Mage::getModel('core/website')
            ->setCode(CAT_RESTRICT_WEBSITE_CODE)
            ->setName('API Cat Restrict Website')
            ->setSortOrder(97)
            ->save();
        $restrictGroup = Mage::getModel('core/store_group')
            ->setWebsiteId((int) $restrictWebsite->getId())
            ->setName('API Cat Restrict Group')
            ->setRootCategoryId((int) $rootCategory->getId())
            ->save();
        $restrictStore = Mage::getModel('core/store')
            ->setCode(CAT_RESTRICT_STORE_CODE)
            ->setWebsiteId((int) $restrictWebsite->getId())
            ->setGroupId((int) $restrictGroup->getId())
            ->setName('API Cat Restrict Store')
            ->setIsActive()
            ->setSortOrder(97)
            ->save();
        $restrictWebsite->setDefaultGroupId((int) $restrictGroup->getId())->save();
        $restrictGroup->setDefaultStoreId((int) $restrictStore->getId())->save();
        $GLOBALS['_cat_restrict_root_id'] = (int) $rootCategory->getId();
    } else {
        $GLOBALS['_cat_restrict_root_id'] = Mage::app()
            ->getStore(CAT_RESTRICT_STORE_CODE)->getRootCategoryId();
    }
    $GLOBALS['_cat_restrict_store_id'] = (int) Mage::getModel('core/store')
        ->load(CAT_RESTRICT_STORE_CODE, 'code')->getId();

    // A category under the root of the restricted store only, for the scope=all tests.
    $child = Mage::getModel('catalog/category')->getCollection()
        ->addAttributeToFilter('name', 'API Scope All Child')->getFirstItem();
    if (!$child->getId()) {
        Mage::getModel('catalog/category')->setStoreId(0)->setName('API Scope All Child')->setIsActive(1)
            ->setPath('1/' . catRestrictRootId())->save();
    }

    Mage::app()->cleanCache();
});

afterAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();
    Mage::register('isSecureArea', true);
    try {
        $store = Mage::getModel('core/store')->load(CAT_SCOPE_STORE_CODE, 'code');
        if ($store->getId()) {
            $store->delete();
        }
        foreach (['core/store' => CAT_RESTRICT_STORE_CODE, 'core/website' => CAT_RESTRICT_WEBSITE_CODE] as $model => $code) {
            $entity = Mage::getModel($model)->load($code, 'code');
            if ($entity->getId()) {
                $entity->delete();
            }
        }
        $group = Mage::getModel('core/store_group')->load('API Cat Restrict Group', 'name');
        if ($group->getId()) {
            $group->delete();
        }
        $rootId = catRestrictRootId();
        if ($rootId) {
            $root = Mage::getModel('catalog/category')->load($rootId);
            if ($root->getId()) {
                $root->delete();
            }
        }
    } catch (\Throwable) {
        // Ignore cleanup errors
    } finally {
        Mage::unregister('isSecureArea');
    }
    Mage::app()->cleanCache();
    cleanupTestData();
});

describe('Category write scope (REST)', function (): void {

    it('writes the global scope on a plain update', function (): void {
        $token = serviceToken(['categories/write', 'categories/delete']);
        $suffix = substr(uniqid(), -8);

        $create = apiPost('/api/rest/v2/categories', [
            'name' => "Scope Category {$suffix}",
            'isActive' => true,
            // Default values for the sort-by attributes, whose backend changes the value on save.
            'availableSortBy' => ['name', 'price'],
            'defaultSortBy' => 'name',
        ], $token);
        expect($create['status'])->toBeIn([200, 201]);
        $categoryId = (int) $create['json']['id'];
        trackCreated('category', $categoryId);
        $GLOBALS['_cat_scope_category_id'] = $categoryId;

        $update = apiPatch("/api/rest/v2/categories/{$categoryId}", [
            'name' => 'Scope Category Global Name',
        ], $token);
        expect($update['status'])->toBe(200);

        $rows = categoryNameRowsByStore($categoryId);
        expect($rows[0] ?? null)->toBe('Scope Category Global Name');
        expect($rows)->not->toHaveKey(catScopeStoreId());
    });

    it('writes a store override with ?store= and reverts it with useDefault', function (): void {
        $categoryId = (int) $GLOBALS['_cat_scope_category_id'];
        $token = serviceToken(['categories/write', 'categories/delete']);

        $update = apiPatch('/api/rest/v2/categories/' . $categoryId . '?store=' . CAT_SCOPE_STORE_CODE, [
            'name' => 'Scope Category Store Name',
        ], $token);
        expect($update['status'])->toBe(200);

        $rows = categoryNameRowsByStore($categoryId);
        expect($rows[0] ?? null)->toBe('Scope Category Global Name');
        expect($rows[catScopeStoreId()] ?? null)->toBe('Scope Category Store Name');

        $revert = apiPatch('/api/rest/v2/categories/' . $categoryId . '?store=' . CAT_SCOPE_STORE_CODE, [
            'useDefault' => ['name'],
        ], $token);
        expect($revert['status'])->toBe(200);

        $rows = categoryNameRowsByStore($categoryId);
        expect($rows)->not->toHaveKey(catScopeStoreId());
        expect($rows[0] ?? null)->toBe('Scope Category Global Name');
    });

    it('rejects useDefault without a store context', function (): void {
        $categoryId = (int) $GLOBALS['_cat_scope_category_id'];
        $token = serviceToken(['categories/write']);

        $update = apiPatch("/api/rest/v2/categories/{$categoryId}", [
            'useDefault' => ['name'],
        ], $token);
        expect($update['status'])->toBe(422);
    });

});

describe('Category store override flags (storeOverrides)', function (): void {

    it('lists only the attribute that a one-field store write overrides', function (): void {
        $categoryId = (int) $GLOBALS['_cat_scope_category_id'];
        $token = serviceToken(['categories/write', 'categories/delete']);
        $store = '?store=' . CAT_SCOPE_STORE_CODE;
        expect(categoryStoreValueCodes($categoryId, catScopeStoreId()))->toBe([]);

        $update = apiPatch("/api/rest/v2/categories/{$categoryId}{$store}", [
            'name' => 'Scope Category Store Name',
        ], $token);
        expect($update['status'])->toBe(200);
        expect($update['json']['storeOverrides'])->toBe(['name']);
        expect(categoryStoreValueCodes($categoryId, catScopeStoreId()))->toBe(['name']);

        $read = apiGet("/api/rest/v2/categories/{$categoryId}{$store}", $token);
        expect($read['status'])->toBe(200);
        expect($read['json']['storeOverrides'])->toBe(['name']);
    });

    it('does not bring back an override that useDefault removed', function (): void {
        $categoryId = (int) $GLOBALS['_cat_scope_category_id'];
        $token = serviceToken(['categories/write', 'categories/delete']);
        $store = '?store=' . CAT_SCOPE_STORE_CODE;

        $revert = apiPatch("/api/rest/v2/categories/{$categoryId}{$store}", [
            'useDefault' => ['name'],
        ], $token);
        expect($revert['status'])->toBe(200);
        expect($revert['json']['storeOverrides'])->toBe([]);

        $update = apiPatch("/api/rest/v2/categories/{$categoryId}{$store}", [
            'metaTitle' => 'Scope Category Store Meta Title',
        ], $token);
        expect($update['status'])->toBe(200);
        expect($update['json']['storeOverrides'])->toBe(['meta_title']);
        expect($update['json']['name'])->toBe('Scope Category Global Name');
        expect(categoryStoreValueCodes($categoryId, catScopeStoreId()))->toBe(['meta_title']);

        $revert = apiPatch("/api/rest/v2/categories/{$categoryId}{$store}", [
            'useDefault' => ['meta_title'],
        ], $token);
        expect($revert['status'])->toBe(200);
        expect($revert['json']['storeOverrides'])->toBe([]);
        expect(categoryStoreValueCodes($categoryId, catScopeStoreId()))->toBe([]);
    });

    it('keeps a plain update on the global scope', function (): void {
        $categoryId = (int) $GLOBALS['_cat_scope_category_id'];
        $token = serviceToken(['categories/write']);

        $update = apiPatch("/api/rest/v2/categories/{$categoryId}", [
            'metaTitle' => 'Scope Category Global Meta Title',
        ], $token);
        expect($update['status'])->toBe(200);
        expect($update['json']['metaTitle'])->toBe('Scope Category Global Meta Title');
        expect(categoryStoreValueCodes($categoryId, catScopeStoreId()))->toBe([]);

        $read = apiGet("/api/rest/v2/categories/{$categoryId}?store=" . CAT_SCOPE_STORE_CODE, $token);
        expect($read['json']['metaTitle'])->toBe('Scope Category Global Meta Title');
        expect($read['json']['storeOverrides'])->toBe([]);
    });

    it('is null without a store view context', function (): void {
        $categoryId = (int) $GLOBALS['_cat_scope_category_id'];
        $token = serviceToken(['categories/write']);

        $read = apiGet("/api/rest/v2/categories/{$categoryId}", $token);
        expect($read['status'])->toBe(200);
        expect($read['json']['storeOverrides'] ?? null)->toBeNull();

        $admin = apiGet("/api/rest/v2/categories/{$categoryId}?store=admin", $token);
        expect($admin['status'])->toBe(200);
        expect($admin['json']['storeOverrides'] ?? null)->toBeNull();
    });

    it('is not given to guest and customer callers', function (): void {
        $categoryId = (int) $GLOBALS['_cat_scope_category_id'];
        $token = serviceToken(['categories/write']);
        $store = '?store=' . CAT_SCOPE_STORE_CODE;

        // An override exists, so only the caller decides whether the field is set.
        $update = apiPatch("/api/rest/v2/categories/{$categoryId}{$store}", [
            'name' => 'Scope Category Store Name',
        ], $token);
        expect($update['status'])->toBe(200);

        $guest = apiGet("/api/rest/v2/categories/{$categoryId}{$store}");
        expect($guest['status'])->toBe(200);
        expect($guest['json']['storeOverrides'] ?? null)->toBeNull();

        $customer = apiGet("/api/rest/v2/categories/{$categoryId}{$store}", customerToken());
        expect($customer['status'])->toBe(200);
        expect($customer['json']['storeOverrides'] ?? null)->toBeNull();

        $revert = apiPatch("/api/rest/v2/categories/{$categoryId}{$store}", [
            'useDefault' => ['name'],
        ], $token);
        expect($revert['status'])->toBe(200);
    });

});

describe('Admin-scope category reads and writes (?store=admin)', function (): void {

    it('lists the children of a parent in any root tree to backend callers', function (): void {
        $token = serviceToken(['categories/write', 'categories/delete']);
        $suffix = substr(uniqid(), -8);

        // A child of the test root, which belongs to another website than the default store.
        $create = apiPost('/api/rest/v2/categories', [
            'name' => "Admin Scope Child {$suffix}",
            'parentId' => catRestrictRootId(),
            'isActive' => true,
        ], $token);
        expect($create['status'])->toBeIn([200, 201]);
        $childId = (int) $create['json']['id'];
        trackCreated('category', $childId);
        $GLOBALS['_cat_admin_scope_child_id'] = $childId;

        $childIds = fn(array $response): array => array_map(
            fn(array $item): int => (int) $item['id'],
            getItems($response),
        );

        $admin = apiGet('/api/rest/v2/categories?parentId=' . catRestrictRootId() . '&store=admin', $token);
        expect($admin['status'])->toBe(200);
        expect($childIds($admin))->toContain($childId);

        // Without a parent, the admin scope lists the roots of every store.
        $roots = apiGet('/api/rest/v2/categories?itemsPerPage=500&store=admin', $token);
        expect($roots['status'])->toBe(200);
        expect($childIds($roots))->toContain(catRestrictRootId());

        // The default store view keeps its own root tree.
        $defaultStore = apiGet('/api/rest/v2/categories?parentId=' . catRestrictRootId(), $token);
        expect($defaultStore['status'])->toBe(200);
        expect($childIds($defaultStore))->not->toContain($childId);
    });

    it('keeps the admin scope closed to guest and customer callers', function (): void {
        $path = '/api/rest/v2/categories?parentId=' . catRestrictRootId() . '&store=admin';

        expect(apiGet($path)['status'])->toBe(401);
        expect(apiGet($path, customerToken())['status'])->toBe(403);
    });

    it('writes the global value at the admin scope and gives no storeOverrides', function (): void {
        $childId = (int) $GLOBALS['_cat_admin_scope_child_id'];
        $token = serviceToken(['categories/write']);

        $update = apiPatch("/api/rest/v2/categories/{$childId}?store=admin", [
            'name' => 'Admin Scope Global Name',
        ], $token);
        expect($update['status'])->toBe(200);
        expect($update['json']['name'])->toBe('Admin Scope Global Name');
        expect($update['json']['storeOverrides'] ?? null)->toBeNull();

        expect(categoryNameRowsByStore($childId))->toBe([0 => 'Admin Scope Global Name']);
    });

});

describe('Store-restricted category writes (REST)', function (): void {

    it('denies writes outside the token store root tree and allows them inside', function (): void {
        $suffix = substr(uniqid(), -8);

        // A category in the DEFAULT store's tree, created by an unrestricted token.
        $create = apiPost('/api/rest/v2/categories', [
            'name' => "Foreign Tree Category {$suffix}",
            'isActive' => true,
        ], serviceToken(['categories/write', 'categories/delete']));
        expect($create['status'])->toBeIn([200, 201]);
        $foreignCategoryId = (int) $create['json']['id'];
        trackCreated('category', $foreignCategoryId);

        $restricted = serviceToken(['categories/write', 'categories/delete'], [catRestrictStoreId()]);
        $store = '?store=' . CAT_RESTRICT_STORE_CODE;

        // Update, move-in and delete of a category outside the allowed root tree.
        expect(apiPatch("/api/rest/v2/categories/{$foreignCategoryId}{$store}", [
            'name' => 'Hijacked',
        ], $restricted)['status'])->toBe(403);
        expect(apiDelete("/api/rest/v2/categories/{$foreignCategoryId}{$store}", $restricted)['status'])->toBe(403);

        // Create under the default store's root (outside the allowlist tree).
        $defaultRootId = Mage::app()->getStore(1)->getRootCategoryId();
        expect(apiPost("/api/rest/v2/categories{$store}", [
            'name' => "Denied Create {$suffix}",
            'parentId' => $defaultRootId,
        ], $restricted)['status'])->toBe(403);

        // Positive control: the same token can create under its own root.
        $allowed = apiPost("/api/rest/v2/categories{$store}", [
            'name' => "Allowed Create {$suffix}",
            'parentId' => catRestrictRootId(),
            'isActive' => true,
        ], $restricted);
        expect($allowed['status'])->toBeIn([200, 201]);
        $ownCategoryId = (int) $allowed['json']['id'];
        trackCreated('category', $ownCategoryId);

        // Moving its own category into the foreign tree is denied too.
        expect(apiPatch("/api/rest/v2/categories/{$ownCategoryId}{$store}", [
            'parentId' => $defaultRootId,
        ], $restricted)['status'])->toBe(403);

        // The unrestricted token remains able to update the foreign category.
        expect(apiPatch("/api/rest/v2/categories/{$foreignCategoryId}", [
            'name' => "Foreign Tree Category {$suffix}",
        ], serviceToken(['categories/write']))['status'])->toBe(200);
    });

});

describe('Category list of every root tree (?scope=all)', function (): void {

    $count = fn(array $response): ?int => $response['json']['totalItems'] ?? null;

    it('finds a category of another root tree only with scope=all', function () use ($count): void {
        $token = serviceToken(['categories/read']);

        expect($count(apiGet('/api/rest/v2/categories?search=API%20Scope%20All%20Child', $token)))->toBe(0);
        expect($count(apiGet('/api/rest/v2/categories?search=API%20Scope%20All%20Child&scope=all', $token)))->toBe(1);
        expect($count(apiGet('/api/rest/v2/categories?urlKey=api-scope-all-child&scope=all', $token)))->toBe(1);
    });

    it('keeps a store-restricted token in the root trees of its own store views', function () use ($count): void {
        $default = serviceToken(['categories/read'], [(int) Mage::app()->getDefaultStoreView()->getId()]);
        expect($count(apiGet('/api/rest/v2/categories?search=API%20Scope%20All%20Child&scope=all', $default)))->toBe(0);

        $restricted = serviceToken(['categories/read'], [catRestrictStoreId()]);
        expect($count(apiGet('/api/rest/v2/categories?search=API%20Scope%20All%20Child&scope=all&store=' . CAT_RESTRICT_STORE_CODE, $restricted)))->toBe(1);
    });

    it('refuses scope=all to a guest and to a customer', function (): void {
        expect(apiGet('/api/rest/v2/categories?scope=all')['status'])->toBe(401);
        expect(apiGet('/api/rest/v2/categories?scope=all', customerToken())['status'])->toBe(403);
    });
});

describe('Category read by ID in another root tree', function (): void {

    $childId = function (): int {
        ApiV2Helper::ensureMahoBootstrapped();

        return (int) Mage::getModel('catalog/category')->getCollection()
            ->addAttributeToFilter('name', 'API Scope All Child')->getFirstItem()->getId();
    };

    it('gives a backend caller the category without a store parameter', function () use ($childId): void {
        $read = apiGet('/api/rest/v2/categories/' . $childId(), serviceToken(['categories/write']));

        expect($read['status'])->toBe(200);
        expect($read['json']['name'])->toBe('API Scope All Child');
    });

    it('keeps the category of another root tree hidden from guests', function () use ($childId): void {
        expect(apiGet('/api/rest/v2/categories/' . $childId())['status'])->toBe(404);
    });

    it('gives a store-restricted token only the trees of its store views', function () use ($childId): void {
        $id = $childId();
        $defaultStoreId = (int) Mage::app()->getDefaultStoreView()->getId();
        // The request runs in the default store view, so each token must allow it.
        $own = serviceToken(['categories/write'], [$defaultStoreId, catRestrictStoreId()]);
        $other = serviceToken(['categories/write'], [$defaultStoreId]);

        expect(apiGet('/api/rest/v2/categories/' . $id, $own)['status'])->toBe(200);
        expect(apiGet('/api/rest/v2/categories/' . $id, $other)['status'])->toBe(404);
    });

});
