<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Helpers\ApiV2Helper;

/**
 * PATCH changes only the fields in the body (RFC 7396) and PUT replaces the record (RFC 9110), so a PUT gives the
 * same product or category as a POST of the same body. In a store view, a field without a value shows the default value.
 */

const REPLACE_STORE_CODE = 'pest_replace_store';

beforeAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();
    if (!Mage::getModel('core/store')->load(REPLACE_STORE_CODE, 'code')->getId()) {
        $website = Mage::app()->getWebsite(1);
        Mage::getModel('core/store')->setCode(REPLACE_STORE_CODE)->setWebsiteId((int) $website->getId())
            ->setGroupId((int) $website->getDefaultGroupId())->setName('Pest Replace Store')->setIsActive()->setSortOrder(99)->save();
    }
});

afterAll(function (): void {
    cleanupTestData();
    $store = Mage::getModel('core/store')->load(REPLACE_STORE_CODE, 'code');
    if ($store->getId()) {
        Mage::register('isSecureArea', true);
        try {
            $store->delete();
        } finally {
            Mage::unregister('isSecureArea');
        }
    }
});

function replaceToken(): string
{
    return serviceToken(['products/write', 'products/read', 'products/delete', 'categories/write', 'categories/read', 'categories/delete', 'inventory/write']);
}

/** The fields that differ between two records with the same content */
function replaceComparable(array $record): array
{
    $record = array_diff_key($record, array_flip(['id', 'sku', 'urlKey', 'urlPath', 'path', 'position', 'createdAt', 'updatedAt', 'stockQty', 'stockItem', 'stockStatus', '@id']));
    ksort($record);
    return $record;
}

function replaceProduct(array $fields = []): array
{
    $create = apiPost('/api/rest/v2/products', $fields + ['sku' => 'PEST-REPLACE-' . substr(uniqid(), -8), 'name' => 'Pest Replace', 'price' => 10], replaceToken());
    expect($create['status'])->toBeIn([200, 201]);
    trackCreated('product', $create['json']['id']);
    return $create['json'];
}

function replaceCategory(array $fields = []): array
{
    $create = apiPost('/api/rest/v2/categories', $fields + ['name' => 'Pest Replace ' . substr(uniqid(), -8)], replaceToken());
    expect($create['status'])->toBeIn([200, 201]);
    trackCreated('category', $create['json']['id']);
    return $create['json'];
}

const REPLACE_PRODUCT = [
    'description' => 'Long', 'shortDescription' => 'Short', 'metaTitle' => 'Meta', 'isActive' => false, 'visibility' => 'search',
    'specialPrice' => 5, 'specialFromDate' => '2026-01-01', 'specialToDate' => '2026-02-01', 'newsFromDate' => '2026-01-01', 'newsToDate' => '2026-02-01', 'weight' => 2, 'websiteIds' => [1],
    'stockData' => ['qty' => 7, 'isInStock' => true],
];

it('changes only the fields of a product PATCH, and null resets a field', function (string $query): void {
    $product = replaceProduct(REPLACE_PRODUCT);
    $url = "/api/rest/v2/products/{$product['id']}";

    $patched = apiPatch($url . $query, ['name' => 'New', 'metaTitle' => null, 'visibility' => null, 'newsToDate' => null], replaceToken());

    $expected = ['name' => 'New', 'visibility' => 'catalog_search'] + $product;
    unset($expected['metaTitle'], $expected['newsToDate']);
    expect($patched['status'])->toBe(200)
        ->and(replaceComparable($patched['json']))->toEqual(replaceComparable($expected))
        ->and($patched['json']['stockQty'])->toEqual(7);
})->with(['saved' => '', 'fast' => '?fast=true']);

it('gives a product PUT the result of a POST, and keeps the stock and the type', function (string $query): void {
    $token = replaceToken();
    $product = replaceProduct(REPLACE_PRODUCT + ['categoryIds' => [replaceCategory()['id']]]);
    $url = "/api/rest/v2/products/{$product['id']}";
    $new = replaceProduct();

    $replaced = apiPut($url . $query, ['sku' => $product['sku'], 'name' => 'Pest Replace', 'price' => 10], $token);
    expect($replaced['status'])->toBe(200)
        ->and(replaceComparable($replaced['json']))->toEqual(replaceComparable($new))
        ->and($replaced['json']['stockQty'])->toEqual(7);

    $missing = apiPut($url . $query, ['price' => 10], $token);
    expect($missing['status'])->toBe(422)
        ->and($missing['json']['details']['errors'])->toBe(apiPost('/api/rest/v2/products', ['price' => 10], $token)['json']['details']['errors'])
        ->and(apiPatch($url . $query, ['type' => 'virtual'], $token)['status'])->toBe(422)
        ->and(apiPatch($url . $query, ['name' => ''], $token)['status'])->toBe(422);
})->with(['saved' => '', 'fast' => '?fast=true']);

it('removes the store view value of a product field that is null in a PATCH or left out of a PUT', function (string $query): void {
    $token = replaceToken();
    $product = replaceProduct(['metaTitle' => 'Default', 'description' => 'Default', 'websiteIds' => [1]]);
    $url = "/api/rest/v2/products/{$product['id']}?store=" . REPLACE_STORE_CODE . $query;

    $set = apiPatch($url, ['name' => 'Nom', 'metaTitle' => 'Titre', 'description' => 'Texte'], $token);
    $reset = apiPatch($url, ['metaTitle' => null], $token);
    $replaced = apiPut($url, ['description' => 'Neuf'], $token);

    expect($set['json']['storeOverrides'])->toEqualCanonicalizing(['name', 'meta_title', 'description'])
        ->and($reset['status'])->toBe(200)
        ->and($reset['json']['metaTitle'])->toBe('Default')
        ->and($reset['json']['storeOverrides'])->toEqualCanonicalizing(['name', 'description'])
        ->and($replaced['status'])->toBe(200)
        ->and($replaced['json']['storeOverrides'])->toBe(['description'])
        ->and($replaced['json']['name'])->toBe('Pest Replace')
        ->and($replaced['json']['sku'])->toBe($product['sku']);

    $default = apiGet("/api/rest/v2/products/{$product['id']}", $token)['json'];
    expect($default['description'])->toBe('Default')
        ->and($default['websiteIds'])->toBe([1]);
})->with(['saved' => '', 'fast' => '&fast=true']);

it('changes only the fields of a category PATCH, and gives a PUT the result of a POST', function (): void {
    $token = replaceToken();
    $category = replaceCategory([
        'description' => 'Text', 'metaTitle' => 'Meta', 'isActive' => false, 'includeInMenu' => false, 'isAnchor' => true,
        'displayMode' => 'PAGE', 'availableSortBy' => ['name', 'price'], 'defaultSortBy' => 'name', 'filterPriceRange' => 20,
    ]);
    $url = "/api/rest/v2/categories/{$category['id']}";

    $patched = apiPatch($url, ['metaTitle' => null, 'includeInMenu' => null, 'description' => 'New'], $token);
    $expected = ['includeInMenu' => true, 'description' => 'New'] + $category;
    unset($expected['metaTitle']);
    expect($patched['status'])->toBe(200)
        ->and(replaceComparable($patched['json']))->toEqual(replaceComparable($expected));

    $new = replaceCategory(['name' => $category['name']]);
    $replaced = apiPut($url, ['name' => $category['name'], 'parentId' => $category['parentId']], $token);
    expect($replaced['status'])->toBe(200)
        ->and(replaceComparable($replaced['json']))->toEqual(replaceComparable($new))
        ->and($replaced['json']['position'])->toBe($category['position'])
        ->and(apiPut($url, ['name' => $category['name']], $token)['status'])->toBe(422);
});

it('removes the store view value of a category field that is null in a PATCH or left out of a PUT', function (): void {
    $token = replaceToken();
    $category = replaceCategory(['metaTitle' => 'Default', 'description' => 'Default']);
    $url = "/api/rest/v2/categories/{$category['id']}?store=" . REPLACE_STORE_CODE;

    $set = apiPatch($url, ['name' => 'Nom', 'metaTitle' => 'Titre', 'description' => 'Texte'], $token);
    $reset = apiPatch($url, ['metaTitle' => null], $token);
    $replaced = apiPut($url, ['description' => 'Neuf'], $token);

    expect($set['json']['storeOverrides'])->toEqualCanonicalizing(['name', 'meta_title', 'description'])
        ->and($reset['json']['metaTitle'])->toBe('Default')
        ->and($reset['json']['storeOverrides'])->toEqualCanonicalizing(['name', 'description'])
        ->and($replaced['status'])->toBe(200)
        ->and($replaced['json']['storeOverrides'])->toBe(['description'])
        ->and($replaced['json']['name'])->toBe($category['name']);
});
