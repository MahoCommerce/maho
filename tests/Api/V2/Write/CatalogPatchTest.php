<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Helpers\ApiV2Helper;

/**
 * PATCH changes only the fields in the body, and null resets a field (RFC 7396). In a store view, a field that is null
 * shows the default value.
 */

const PATCH_STORE_CODE = 'pest_patch_store';

beforeAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();
    if (!Mage::getModel('core/store')->load(PATCH_STORE_CODE, 'code')->getId()) {
        $website = Mage::app()->getWebsite(1);
        Mage::getModel('core/store')->setCode(PATCH_STORE_CODE)->setWebsiteId((int) $website->getId())
            ->setGroupId((int) $website->getDefaultGroupId())->setName('Pest Patch Store')->setIsActive()->setSortOrder(99)->save();
    }
});

afterAll(function (): void {
    cleanupTestData();
    $store = Mage::getModel('core/store')->load(PATCH_STORE_CODE, 'code');
    if ($store->getId()) {
        Mage::register('isSecureArea', true);
        try {
            $store->delete();
        } finally {
            Mage::unregister('isSecureArea');
        }
    }
});

function patchToken(): string
{
    return serviceToken(['products/write', 'products/read', 'products/delete', 'categories/write', 'categories/read', 'categories/delete', 'inventory/write']);
}

/** The fields that differ between two records with the same content */
function patchComparable(array $record): array
{
    $record = array_diff_key($record, array_flip(['id', 'sku', 'urlKey', 'urlPath', 'path', 'position', 'createdAt', 'updatedAt', 'stockQty', 'stockItem', 'stockStatus', '@id']));
    ksort($record);
    return $record;
}

function patchProduct(array $fields = []): array
{
    $create = apiPost('/api/rest/v2/products', $fields + ['sku' => 'PEST-PATCH-' . substr(uniqid(), -8), 'name' => 'Pest Patch', 'price' => 10], patchToken());
    expect($create['status'])->toBeIn([200, 201]);
    trackCreated('product', $create['json']['id']);
    return $create['json'];
}

function patchCategory(array $fields = []): array
{
    $create = apiPost('/api/rest/v2/categories', $fields + ['name' => 'Pest Patch ' . substr(uniqid(), -8)], patchToken());
    expect($create['status'])->toBeIn([200, 201]);
    trackCreated('category', $create['json']['id']);
    return $create['json'];
}

const PATCH_PRODUCT = [
    'description' => 'Long', 'shortDescription' => 'Short', 'metaTitle' => 'Meta', 'isActive' => false, 'visibility' => 'search',
    'specialPrice' => 5, 'specialFromDate' => '2026-01-01', 'specialToDate' => '2026-02-01', 'newsFromDate' => '2026-01-01', 'newsToDate' => '2026-02-01', 'weight' => 2, 'websiteIds' => [1],
    'stockData' => ['qty' => 7, 'isInStock' => true],
];

it('changes only the fields of a product PATCH, and null resets a field', function (string $query): void {
    $product = patchProduct(PATCH_PRODUCT);
    $url = "/api/rest/v2/products/{$product['id']}";

    $patched = apiPatch($url . $query, ['name' => 'New', 'metaTitle' => null, 'visibility' => null, 'newsToDate' => null], patchToken());

    $expected = ['name' => 'New', 'visibility' => 'catalog_search'] + $product;
    unset($expected['metaTitle'], $expected['newsToDate']);
    expect($patched['status'])->toBe(200)
        ->and(patchComparable($patched['json']))->toEqual(patchComparable($expected))
        ->and($patched['json']['stockQty'])->toEqual(7);
})->with(['saved' => '', 'fast' => '?fast=true']);

it('refuses another type and an empty name', function (string $query): void {
    $token = patchToken();
    $url = '/api/rest/v2/products/' . patchProduct()['id'];

    expect(apiPatch($url . $query, ['type' => 'virtual'], $token)['status'])->toBe(422)
        ->and(apiPatch($url . $query, ['name' => ''], $token)['status'])->toBe(422);
})->with(['saved' => '', 'fast' => '?fast=true']);

it('removes the store view value of a product field that is null in a PATCH', function (string $query): void {
    $token = patchToken();
    $product = patchProduct(['metaTitle' => 'Default', 'description' => 'Default', 'websiteIds' => [1]]);
    $url = "/api/rest/v2/products/{$product['id']}?store=" . PATCH_STORE_CODE . $query;

    $set = apiPatch($url, ['name' => 'Nom', 'metaTitle' => 'Titre', 'description' => 'Texte'], $token);
    $reset = apiPatch($url, ['metaTitle' => null], $token);

    expect($set['json']['storeOverrides'])->toEqualCanonicalizing(['name', 'meta_title', 'description'])
        ->and($reset['status'])->toBe(200)
        ->and($reset['json']['metaTitle'])->toBe('Default')
        ->and($reset['json']['storeOverrides'])->toEqualCanonicalizing(['name', 'description']);

    $default = apiGet("/api/rest/v2/products/{$product['id']}", $token)['json'];
    expect($default['description'])->toBe('Default')
        ->and($default['websiteIds'])->toBe([1]);
})->with(['saved' => '', 'fast' => '&fast=true']);

it('changes only the fields of a category PATCH, and null resets a field', function (): void {
    $token = patchToken();
    $category = patchCategory([
        'description' => 'Text', 'metaTitle' => 'Meta', 'isActive' => false, 'includeInMenu' => false, 'isAnchor' => true,
        'displayMode' => 'PAGE', 'availableSortBy' => ['name', 'price'], 'defaultSortBy' => 'name', 'filterPriceRange' => 20,
    ]);
    $url = "/api/rest/v2/categories/{$category['id']}";

    $patched = apiPatch($url, ['metaTitle' => null, 'includeInMenu' => null, 'description' => 'New'], $token);
    $expected = ['includeInMenu' => true, 'description' => 'New'] + $category;
    unset($expected['metaTitle']);
    expect($patched['status'])->toBe(200)
        ->and(patchComparable($patched['json']))->toEqual(patchComparable($expected));
    expect(apiPatch($url, ['parentId' => null], $token)['status'])->toBe(422);
});

it('removes the store view value of a category field that is null in a PATCH', function (): void {
    $token = patchToken();
    $category = patchCategory(['metaTitle' => 'Default', 'description' => 'Default']);
    $url = "/api/rest/v2/categories/{$category['id']}?store=" . PATCH_STORE_CODE;

    $set = apiPatch($url, ['name' => 'Nom', 'metaTitle' => 'Titre', 'description' => 'Texte'], $token);
    $reset = apiPatch($url, ['metaTitle' => null], $token);

    expect($set['json']['storeOverrides'])->toEqualCanonicalizing(['name', 'meta_title', 'description'])
        ->and($reset['json']['metaTitle'])->toBe('Default')
        ->and($reset['json']['storeOverrides'])->toEqualCanonicalizing(['name', 'description']);
});
