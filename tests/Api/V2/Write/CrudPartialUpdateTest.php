<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * PATCH changes only the fields in the body (RFC 7396), on each CRUD resource.
 *
 * @group write
 */

afterAll(function (): void {
    // The newest record first, because a tax rule uses its rate and its classes
    foreach (array_reverse(updateMethodPaths()) as $path) {
        apiDelete($path, adminToken());
    }
    cleanupTestData();
});

/**
 * @return list<string> the paths of the records that the tests create
 */
function &updateMethodPaths(): array
{
    static $paths = [];
    return $paths;
}

/**
 * @param array<string, mixed> $body
 * @return array<string, mixed>
 */
function updateMethodCreate(string $path, array $body): array
{
    $response = apiPost("/api/rest/v2/{$path}", $body, adminToken());
    expect($response['status'])->toBe(201, "POST {$path}: {$response['raw']}");
    updateMethodPaths()[] = "/api/rest/v2/{$path}/{$response['json']['id']}";
    return $response['json'];
}

/**
 * The record without the values that differ between two equal records: the ID, the times and the unique $key.
 *
 * @param array<string, mixed> $record
 * @return array<string, mixed>
 */
function updateMethodComparable(array $record, string $key): array
{
    $record = array_diff_key($record, array_flip(['id', 'path', 'createdAt', 'updatedAt', 'addedAt', 'modifiedAt', 'nextRunAt']));
    return json_decode(str_replace($key, 'KEY', (string) json_encode($record)), true);
}

function updateMethodTaxClass(string $type): int
{
    return (int) updateMethodCreate('tax-classes', ['className' => 'Pest ' . uniqid(), 'classType' => $type])['id'];
}

function updateMethodTaxRate(): int
{
    return (int) updateMethodCreate('tax-rates', ['code' => 'pest-' . uniqid(), 'taxCountryId' => 'US', 'taxPostcode' => '*', 'rate' => 5])['id'];
}

function updateMethodStoreId(): int
{
    return (int) Mage::app()->getDefaultStoreView()->getId();
}

// Each entry: the path, a body with a value in every kind of field, the smallest body of a POST, and a PATCH.
// A body takes a key that is unique, so that two records can exist at the same time.
dataset('crud resources', [
    'tax class' => ['tax-classes', fn(string $key): array => ['className' => $key, 'classType' => 'CUSTOMER'], fn(string $key): array => ['className' => $key], ['classType' => null]],
    'tax rate' => ['tax-rates',
        fn(string $key): array => ['code' => $key, 'taxCountryId' => 'US', 'taxRegionId' => 12, 'taxPostcode' => '10000-10010', 'rate' => 8.25, 'zipIsRange' => true, 'zipFrom' => '10000', 'zipTo' => '10010', 'titles' => [['storeId' => updateMethodStoreId(), 'title' => 'VAT']]],
        fn(string $key): array => ['code' => $key, 'taxCountryId' => 'US', 'rate' => 5],
        ['rate' => 9],
    ],
    'tax rule' => ['tax-rules',
        fn(string $key): array => ['code' => $key, 'priority' => 3, 'position' => 4, 'calculateSubtotal' => true, 'customerTaxClassIds' => [updateMethodTaxClass('CUSTOMER')], 'productTaxClassIds' => [updateMethodTaxClass('PRODUCT')], 'taxRateIds' => [updateMethodTaxRate()]],
        null,
        fn(): array => ['taxRateIds' => [updateMethodTaxRate()]],
    ],
    'cart price rule' => ['cart-price-rules',
        fn(string $key): array => ['name' => $key, 'websiteIds' => [1], 'customerGroupIds' => [1], 'isActive' => true, 'sortOrder' => 5, 'couponType' => 'specific', 'couponCode' => $key, 'simpleAction' => 'by_fixed', 'discountAmount' => 5],
        fn(string $key): array => ['name' => $key, 'websiteIds' => [1], 'customerGroupIds' => [1]],
        ['isActive' => null, 'sortOrder' => null, 'couponType' => null, 'couponCode' => null, 'simpleAction' => null, 'discountAmount' => null],
    ],
    'customer segment' => ['customer-segments',
        fn(string $key): array => ['name' => $key, 'websiteIds' => [1], 'customerGroupIds' => [1], 'isActive' => false, 'refreshMode' => 'manual', 'priority' => 5],
        fn(string $key): array => ['name' => $key, 'websiteIds' => [1]],
        ['isActive' => null, 'customerGroupIds' => null, 'refreshMode' => null, 'priority' => null],
    ],
    'product attribute' => ['attributes',
        fn(string $key): array => ['entityType' => 'catalog_product', 'attributeCode' => strtr($key, '-', '_'), 'frontendLabel' => 'Label', 'isSearchable' => true, 'position' => 4, 'scope' => 'store', 'storeLabels' => [updateMethodStoreId() => 'Text']],
        fn(string $key): array => ['entityType' => 'catalog_product', 'attributeCode' => strtr($key, '-', '_'), 'frontendLabel' => 'Label'],
        ['isSearchable' => null, 'position' => null, 'scope' => null, 'isGlobal' => null, 'storeLabels' => null],
    ],
    'customer group' => ['customer-groups',
        fn(string $key): array => ['code' => $key, 'taxClassId' => 3, 'customerAttributeSetId' => (int) Mage::getSingleton('eav/config')->getEntityType('customer')->getDefaultAttributeSetId()],
        fn(string $key): array => ['code' => $key, 'taxClassId' => 3],
        ['customerAttributeSetId' => null],
    ],
    'scheduled task' => ['scheduled-tasks',
        fn(string $key): array => ['title' => $key, 'instruction' => 'Count the orders', 'cronExpr' => '0 8 * * *', 'notify' => 'everyone', 'isActive' => false],
        fn(string $key): array => ['title' => $key, 'instruction' => 'Count the orders', 'cronExpr' => '0 8 * * *'],
        ['notify' => null],
    ],
    'email template' => ['email-templates',
        fn(string $key): array => ['templateCode' => $key, 'templateSubject' => 'Subject', 'templateText' => 'Text', 'templateStyles' => 'p { color: red }', 'templateType' => 'text', 'templateSenderName' => 'Pest', 'templateSenderEmail' => 'pest@example.com'],
        fn(string $key): array => ['templateCode' => $key, 'templateSubject' => 'Subject', 'templateText' => 'Text'],
        ['templateSenderName' => null],
    ],
    'URL rewrite' => ['url-rewrites',
        fn(string $key): array => ['storeId' => updateMethodStoreId(), 'requestPath' => $key, 'idPath' => $key, 'targetPath' => 'contacts', 'options' => 'RP', 'description' => 'Note'],
        fn(string $key): array => ['storeId' => updateMethodStoreId(), 'requestPath' => $key, 'idPath' => $key, 'targetPath' => 'contacts'],
        ['description' => null],
    ],
    'CMS page' => ['cms-pages',
        fn(string $key): array => ['identifier' => $key, 'title' => 'Page', 'contentHeading' => 'Heading', 'content' => '<p>Text</p>', 'metaKeywords' => 'a', 'metaDescription' => 'b', 'pageLayout' => 'one_column', 'sortOrder' => 7, 'customThemeFrom' => '2030-01-01', 'metaRobots' => 'NOINDEX,FOLLOW', 'isActive' => false, 'stores' => [updateMethodStoreId()]],
        fn(string $key): array => ['identifier' => $key, 'title' => 'Page'],
        ['contentHeading' => null, 'sortOrder' => null],
    ],
    'CMS block' => ['cms-blocks',
        fn(string $key): array => ['identifier' => $key, 'title' => 'Block', 'content' => '<p>Text</p>', 'isActive' => false, 'stores' => [updateMethodStoreId()]],
        fn(string $key): array => ['identifier' => $key, 'title' => 'Block'],
        ['isActive' => null],
    ],
    'blog post' => ['blog-posts',
        fn(string $key): array => ['title' => 'Post', 'urlKey' => $key, 'content' => '<p>Text</p>', 'shortContent' => 'Short', 'publishDate' => '2020-01-01', 'metaTitle' => 'a', 'metaRobots' => 'noindex,follow', 'isActive' => false, 'stores' => [updateMethodStoreId()], 'categoryIds' => [(int) updateMethodCreate('blog-categories', ['name' => $key, 'urlKey' => "{$key}-category"])['id']]],
        fn(string $key): array => ['title' => 'Post', 'urlKey' => $key],
        ['shortContent' => null, 'categoryIds' => null],
    ],
    'blog category' => ['blog-categories',
        fn(string $key): array => ['name' => 'Category', 'urlKey' => $key, 'position' => 7, 'metaTitle' => 'a', 'isActive' => false, 'stores' => [updateMethodStoreId()], 'parentId' => (int) updateMethodCreate('blog-categories', ['name' => $key, 'urlKey' => "{$key}-parent"])['id']],
        fn(string $key): array => ['name' => 'Category', 'urlKey' => $key],
        ['metaTitle' => null, 'position' => null],
    ],
]);

it('changes only the fields of a PATCH, and resets a field that is null', function (string $path, Closure $full, ?Closure $minimal, array|Closure $patch): void {
    $key = 'pest-' . uniqid();
    $created = updateMethodCreate($path, $full($key));
    $patch = $patch instanceof Closure ? $patch() : $patch;
    // A field that is null takes the value that a new record has
    $defaults = $minimal === null ? [] : updateMethodCreate($path, $minimal('pest-' . uniqid()));
    $expected = $created;
    foreach ($patch as $field => $value) {
        $expected[$field] = $value ?? $defaults[$field] ?? null;
    }

    $response = apiPatch("/api/rest/v2/{$path}/{$created['id']}", $patch, adminToken());

    expect($response['status'])->toBe(200, $response['raw']);
    $derived = array_flip(['status', 'excerpt', 'couponCount', 'primaryCouponId']);
    expect(array_diff_key(updateMethodComparable($response['json'], $key), $derived))
        ->toEqual(array_diff_key(updateMethodComparable(array_filter($expected, fn(mixed $value): bool => $value !== null), $key), $derived));
})->with('crud resources');

it('refuses a null for a required field', function (string $path, array $body, string $field): void {
    $key = 'pest-' . uniqid();
    $created = updateMethodCreate($path, array_map(fn(mixed $value): mixed => $value === 'KEY' ? $key : $value, $body));

    expect(apiPatch("/api/rest/v2/{$path}/{$created['id']}", [$field => null], adminToken())['status'])->toBeIn([400, 422])
        ->and(apiGet("/api/rest/v2/{$path}/{$created['id']}", adminToken())['json'][$field])->toBe($created[$field]);
})->with([
    'tax class' => ['tax-classes', ['className' => 'KEY'], 'className'],
    'CMS page' => ['cms-pages', ['identifier' => 'KEY', 'title' => 'Page'], 'title'],
    'product attribute' => ['attributes', ['entityType' => 'catalog_product', 'attributeCode' => 'pest_null_label', 'frontendLabel' => 'Label'], 'frontendLabel'],
]);

it('refuses a reset of the stores from a token that is limited to one store view', function (string $path, array $body): void {
    $token = serviceToken(["{$path}/write"], [updateMethodStoreId()]);
    $key = 'pest-' . uniqid();
    $created = apiPost("/api/rest/v2/{$path}", $body + [$path === 'blog-posts' ? 'urlKey' : 'identifier' => $key, 'stores' => [updateMethodStoreId()]], $token);
    expect($created['status'])->toBe(201);
    updateMethodPaths()[] = "/api/rest/v2/{$path}/{$created['json']['id']}";

    // A new record belongs to every store view
    expect(apiPatch("/api/rest/v2/{$path}/{$created['json']['id']}", ['stores' => null], $token)['status'])->toBe(403)
        ->and(apiPatch("/api/rest/v2/{$path}/{$created['json']['id']}", $body, $token)['status'])->toBe(200);
})->with([
    'CMS block' => ['cms-blocks', ['title' => 'Block']],
    'blog post' => ['blog-posts', ['title' => 'Post']],
]);
