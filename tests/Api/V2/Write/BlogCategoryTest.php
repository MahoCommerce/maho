<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2 Blog Category CRUD Tests
 *
 * End-to-end tests for blog category create, read, update, delete via REST,
 * including permission enforcement, tree validation and subtree delete.
 *
 * @group write
 */

const BLOG_CATEGORY_TEST_ENABLED = 'blog/general/enable_categories';

/**
 * Turn "Enable Categories" on or off for the store, for the API server too. It is off by default.
 */
function setBlogCategoriesEnabled(bool $enabled): void
{
    \Mage::getModel('core/config')->saveConfig(BLOG_CATEGORY_TEST_ENABLED, $enabled ? '1' : '0', 'default', 0);
    \Mage::app()->getCache()->cleanType('config');
}

beforeAll(function (): void {
    \Mage::app();
    // A read without a backend token follows the storefront switch, so the store must show the categories
    setBlogCategoriesEnabled(true);
});

afterAll(function (): void {
    \Mage::getModel('core/config')->deleteConfig(BLOG_CATEGORY_TEST_ENABLED, 'default', 0);
    \Mage::app()->getCache()->cleanType('config');
    foreach ($GLOBALS['_test_blog_categories'] ?? [] as $id) {
        try {
            $write = Mage::getSingleton('core/resource')->getConnection('core_write');
            $write->delete('blog_category_entity', ['entity_id = ?' => $id]);
        } catch (\Throwable) {
            // Ignore cleanup errors
        }
    }
});

function trackBlogCategory(int $id): void
{
    $GLOBALS['_test_blog_categories'][] = $id;
}

describe('Blog Category Permission Enforcement (REST)', function (): void {

    it('denies create without authentication', function (): void {
        $response = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'No Auth Category',
        ]);

        expect($response['status'])->toBe(401);
    });

    it('denies create with customer token (wrong role)', function (): void {
        $response = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Customer Category',
        ], customerToken());

        expect($response['status'])->toBeForbidden();
    });

    it('denies create without correct permission', function (): void {
        $response = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'No Permission Category',
        ], serviceToken(['blog-posts/write']));

        expect($response['status'])->toBeForbidden();
    });

});

describe('Blog Category CRUD Lifecycle (REST)', function (): void {

    it('creates → reads → updates → verifies → delete-denied → deletes → confirms gone', function (): void {
        $writeToken = serviceToken(['blog-categories/write']);
        $deleteToken = serviceToken(['blog-categories/delete']);

        $create = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Test CRUD Category',
            'urlKey' => 'test-pest-crud-category',
            'metaRobots' => 'noindex,nofollow',
            'stores' => ['all'],
        ], $writeToken);

        expect($create['status'])->toBeIn([200, 201]);
        expect($create['json'])->toHaveKey('id');
        $categoryId = (int) $create['json']['id'];
        trackBlogCategory($categoryId);

        expect($create['json']['name'])->toBe('Test CRUD Category');
        expect($create['json']['urlKey'])->toBe('test-pest-crud-category');
        expect($create['json']['metaRobots'])->toBe('noindex,nofollow');
        expect($create['json']['isActive'])->toBeTrue();
        expect($create['json']['stores'])->toBe([0]);
        expect($create['json']['createdAt'])->not->toBeEmpty();
        expect($create['json']['updatedAt'])->not->toBeEmpty();

        // Read (public, no auth)
        $read = apiGet("/api/rest/v2/blog-categories/{$categoryId}");
        expect($read['status'])->toBe(200);
        expect($read['json']['name'])->toBe('Test CRUD Category');
        expect($read['json']['metaRobots'])->toBe('noindex,nofollow');

        // Partial update
        $update = apiPatch("/api/rest/v2/blog-categories/{$categoryId}", [
            'name' => 'Test CRUD Category Updated',
            'metaRobots' => 'index,follow',
            'position' => 7,
        ], $writeToken);
        expect($update['status'])->toBe(200);
        expect($update['json']['name'])->toBe('Test CRUD Category Updated');
        expect($update['json']['metaRobots'])->toBe('index,follow');
        expect($update['json']['position'])->toBe(7);

        $verify = apiGet("/api/rest/v2/blog-categories/{$categoryId}");
        expect($verify['status'])->toBe(200);
        expect($verify['json']['name'])->toBe('Test CRUD Category Updated');
        // Untouched fields survive the partial update
        expect($verify['json']['urlKey'])->toBe('test-pest-crud-category');

        // Deny delete with only write permission
        $denyDelete = apiDelete("/api/rest/v2/blog-categories/{$categoryId}", $writeToken);
        expect($denyDelete['status'])->toBeForbidden();

        // Delete with correct permission
        $delete = apiDelete("/api/rest/v2/blog-categories/{$categoryId}", $deleteToken);
        expect($delete['status'])->toBeIn([200, 204]);

        $gone = apiGet("/api/rest/v2/blog-categories/{$categoryId}");
        expect($gone['status'])->toBeNotFound();
    });

    it('builds the tree from parentId and deletes descendants with the parent', function (): void {
        $token = serviceToken(['blog-categories/write', 'blog-categories/delete']);

        $parent = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Tree Parent',
            'urlKey' => 'test-pest-tree-parent',
        ], $token);
        expect($parent['status'])->toBeIn([200, 201]);
        $parentId = (int) $parent['json']['id'];
        trackBlogCategory($parentId);
        expect($parent['json']['level'])->toBe(1);

        $child = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Tree Child',
            'urlKey' => 'test-pest-tree-child',
            'parentId' => $parentId,
        ], $token);
        expect($child['status'])->toBeIn([200, 201]);
        $childId = (int) $child['json']['id'];
        trackBlogCategory($childId);
        expect($child['json']['level'])->toBe(2);
        expect($child['json']['path'])->toBe("{$parentId}/{$childId}");

        // Deleting the parent removes the child too
        $delete = apiDelete("/api/rest/v2/blog-categories/{$parentId}", $token);
        expect($delete['status'])->toBeIn([200, 204]);

        expect(apiGet("/api/rest/v2/blog-categories/{$childId}")['status'])->toBeNotFound();
    });

    it('filters the list by parentId and by date', function (): void {
        $token = serviceToken(['blog-categories/write', 'blog-categories/delete']);

        $parent = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Filter Parent',
            'urlKey' => 'test-pest-filter-parent',
        ], $token);
        $parentId = (int) $parent['json']['id'];
        trackBlogCategory($parentId);

        $child = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Filter Child',
            'urlKey' => 'test-pest-filter-child',
            'parentId' => $parentId,
        ], $token);
        $childId = (int) $child['json']['id'];
        trackBlogCategory($childId);

        $ids = static fn(array $response): array => array_map(
            static fn(array $category): int => (int) $category['id'],
            getItems($response),
        );

        $children = apiGet("/api/rest/v2/blog-categories?parentId={$parentId}", adminToken());
        expect($children['status'])->toBe(200);
        expect($ids($children))->toBe([$childId]);

        $topLevel = $ids(apiGet('/api/rest/v2/blog-categories?parentId=0', adminToken()));
        expect($topLevel)->toContain($parentId);
        expect($topLevel)->not->toContain($childId);

        expect(apiGet('/api/rest/v2/blog-categories?parentId=abc', adminToken())['status'])->toBe(400);

        expect($ids(apiGet("/api/rest/v2/blog-categories?parentId={$parentId}&createdFrom=2020-01-01&updatedSince=2020-01-01", adminToken())))->toBe([$childId])
            ->and($ids(apiGet("/api/rest/v2/blog-categories?parentId={$parentId}&createdTo=2020-01-01", adminToken())))->toBe([]);
    });

    it('repaths the whole subtree when a category moves', function (): void {
        $token = serviceToken(['blog-categories/write', 'blog-categories/delete']);
        $suffix = substr(uniqid(), -8);

        $a = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Move Grandparent',
            'urlKey' => "test-pest-move-a-{$suffix}",
        ], $token);
        expect($a['status'])->toBeIn([200, 201]);
        $aId = (int) $a['json']['id'];
        trackBlogCategory($aId);

        $b = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Move Parent',
            'urlKey' => "test-pest-move-b-{$suffix}",
            'parentId' => $aId,
        ], $token);
        expect($b['status'])->toBeIn([200, 201]);
        $bId = (int) $b['json']['id'];
        trackBlogCategory($bId);

        $c = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Move Child',
            'urlKey' => "test-pest-move-c-{$suffix}",
            'parentId' => $bId,
        ], $token);
        expect($c['status'])->toBeIn([200, 201]);
        $cId = (int) $c['json']['id'];
        trackBlogCategory($cId);
        expect($c['json']['path'])->toBe("{$aId}/{$bId}/{$cId}");
        expect($c['json']['level'])->toBe(3);

        // Move the middle category to the root: the child must follow it.
        $move = apiPatch("/api/rest/v2/blog-categories/{$bId}", [
            'parentId' => 0,
        ], $token);
        expect($move['status'])->toBe(200);
        expect($move['json']['path'])->toBe((string) $bId);
        expect($move['json']['level'])->toBe(1);

        $child = apiGet("/api/rest/v2/blog-categories/{$cId}");
        expect($child['status'])->toBe(200);
        expect($child['json']['path'])->toBe("{$bId}/{$cId}");
        expect($child['json']['level'])->toBe(2);

        // The old branch no longer owns the child: deleting it leaves the child alone.
        expect(apiDelete("/api/rest/v2/blog-categories/{$aId}", $token)['status'])->toBeIn([200, 204]);
        expect(apiGet("/api/rest/v2/blog-categories/{$cId}")['status'])->toBe(200);

        // The new branch does: deleting the moved category takes the child with it.
        expect(apiDelete("/api/rest/v2/blog-categories/{$bId}", $token)['status'])->toBeIn([200, 204]);
        expect(apiGet("/api/rest/v2/blog-categories/{$cId}")['status'])->toBeNotFound();
    });

    it('rejects an unknown parentId and a create without name', function (): void {
        $token = serviceToken(['blog-categories/write']);

        $badParent = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Orphan Category',
            'parentId' => 99999999,
        ], $token);
        expect($badParent['status'])->toBe(422);

        $noName = apiPost('/api/rest/v2/blog-categories', [
            'urlKey' => 'test-pest-no-name',
        ], $token);
        expect($noName['status'])->toBe(422);
    });

});

describe('Blog Category Backend Reads (REST)', function (): void {

    it('lets a backend token read a disabled category by id and list it with ?scope=all', function (): void {
        $token = serviceToken(['blog-categories/write']);

        $create = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Test Draft Category',
            'urlKey' => 'test-pest-draft-category',
            'isActive' => false,
        ], $token);
        expect($create['status'])->toBeIn([200, 201]);
        $categoryId = (int) $create['json']['id'];
        trackBlogCategory($categoryId);

        // Anonymous storefront readers must not see it; the creator must.
        expect(apiGet("/api/rest/v2/blog-categories/{$categoryId}")['status'])->toBe(404);
        $read = apiGet("/api/rest/v2/blog-categories/{$categoryId}", $token);
        expect($read['status'])->toBe(200);
        expect($read['json']['isActive'])->toBeFalse();

        $list = apiGet('/api/rest/v2/blog-categories?scope=all&pageSize=100', $token);
        expect($list['status'])->toBe(200);
        expect(array_column(getItems($list), 'id'))->toContain($categoryId);

        expect(apiGet('/api/rest/v2/blog-categories?scope=all')['status'])->toBe(401);
    });

    it('answers 404 to a read without a backend token when the store does not show the categories', function (): void {
        $token = serviceToken(['blog-categories/write']);
        $create = apiPost('/api/rest/v2/blog-categories', [
            'name' => 'Test Hidden Category',
            'urlKey' => 'test-pest-hidden-category',
        ], $token);
        expect($create['status'])->toBeIn([200, 201]);
        $categoryId = (int) $create['json']['id'];
        trackBlogCategory($categoryId);

        setBlogCategoriesEnabled(false);
        try {
            $public = apiGet("/api/rest/v2/blog-categories/{$categoryId}");
            $backend = apiGet("/api/rest/v2/blog-categories/{$categoryId}", $token);
        } finally {
            setBlogCategoriesEnabled(true);
        }

        expect($public['status'])->toBe(404)
            ->and($backend['status'])->toBe(200);
    });

});
