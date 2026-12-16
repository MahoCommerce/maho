<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

/*
 * A guest or a customer of the legacy REST API reads only the blog posts that the storefront shows: active, published,
 * and in the requested store view. An admin reads every post.
 */

function blogVisibilityPost(bool $isActive, string $publishDate): Maho_Blog_Model_Post
{
    $post = Mage::getModel('blog/post')
        ->setTitle('REST visibility post')
        ->setContent('Content')
        ->setUrlKey('rest-visibility-' . uniqid())
        ->setStores([0])
        ->setIsActive($isActive)
        ->setPublishDate($publishDate);
    $post->save();
    return $post;
}

/**
 * @param array<string, mixed> $params
 */
function blogVisibilityResource(string $userType, array $params = []): Maho_Blog_Model_Api2_Post
{
    $request = new Mage_Api2_Model_Request(SymfonyRequest::create('/api/rest/blog/posts', 'GET'));
    foreach ($params as $key => $value) {
        $request->setParam($key, $value);
    }
    $resource = new Maho_Blog_Model_Api2_Post();
    $resource->setRequest($request);
    $resource->setResourceType('blog_post');
    $resource->setUserType($userType);
    return $resource;
}

/**
 * Return the data of the post, or the code of the error.
 *
 * @return array<string, mixed>|int
 */
function blogVisibilityRetrieve(string $userType, Maho_Blog_Model_Post $post): array|int
{
    $resource = blogVisibilityResource($userType, ['id' => (int) $post->getId()]);
    try {
        return (fn(): array => $this->_retrieve())->call($resource);
    } catch (Mage_Api2_Exception $e) {
        return $e->getCode();
    }
}

/**
 * @return list<int>
 */
function blogVisibilityListedIds(string $userType): array
{
    $resource = blogVisibilityResource($userType);
    $rows = (fn(): array => $this->_retrieveCollection())->call($resource);
    return array_map(fn(array $row): int => (int) $row['entity_id'], $rows);
}

beforeEach(function (): void {
    $this->posts = [
        'live' => blogVisibilityPost(true, '2025-01-15'),
        'inactive' => blogVisibilityPost(false, '2025-01-15'),
        'future' => blogVisibilityPost(true, '2099-01-15'),
    ];
});

afterEach(function (): void {
    foreach ($this->posts as $post) {
        $post->delete();
    }
});

it('gives a guest or a customer a live post only', function (string $userType): void {
    expect(blogVisibilityRetrieve($userType, $this->posts['live']))->toBeArray()
        ->and(blogVisibilityRetrieve($userType, $this->posts['inactive']))->toBe(Mage_Api2_Model_Server::HTTP_NOT_FOUND)
        ->and(blogVisibilityRetrieve($userType, $this->posts['future']))->toBe(Mage_Api2_Model_Server::HTTP_NOT_FOUND);
})->with(['guest', 'customer']);

it('lists only the live posts to a guest or a customer', function (string $userType): void {
    $ids = blogVisibilityListedIds($userType);

    expect($ids)->toContain((int) $this->posts['live']->getId())
        ->and($ids)->not->toContain((int) $this->posts['inactive']->getId())
        ->and($ids)->not->toContain((int) $this->posts['future']->getId());
})->with(['guest', 'customer']);

it('gives an admin every post', function (): void {
    foreach ($this->posts as $post) {
        expect(blogVisibilityRetrieve('admin', $post))->toBeArray();
    }
});
