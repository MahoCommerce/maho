<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * The resources under /products/{productId} have no GraphQL operations of their own. GraphQL reads them through
 * the fields of the product, and REST writes them.
 *
 * @group read
 */

afterAll(function (): void {
    cleanupTestData();
});

it('has no GraphQL query or mutation for a product sub-resource', function (): void {
    $response = gqlQuery('{ __schema { queryType { fields { name } } mutationType { fields { name } } } }', [], serviceToken());
    expect($response['status'])->toBe(200);

    $names = array_merge(
        array_column($response['json']['data']['__schema']['queryType']['fields'], 'name'),
        array_column($response['json']['data']['__schema']['mutationType']['fields'], 'name'),
    );
    $pattern = '/^(create|update|delete)?(bundleOption|configurableSetup|downloadableLink|groupedProductLink|productCustomOption|productGroupPrice|productLink|productMedia|productTierPrice)/i';

    expect(array_values(preg_grep($pattern, $names)))->toBe([]);
});

it('reads the custom options of a product through GraphQL', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $title = 'GraphQL option ' . uniqid();
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", ['title' => $title, 'type' => 'field'], $token);
    expect($create['status'])->toBeIn([200, 201]);

    try {
        $response = gqlQuery(
            'query ($id: ID!) { product(id: $id) { sku customOptions tierPrices mediaGallery } }',
            ['id' => "/api/rest/v2/products/{$productId}"],
            serviceToken(),
        );

        expect($response['status'])->toBe(200)
            ->and($response['json']['errors'] ?? [])->toBe([])
            ->and(array_column($response['json']['data']['product']['customOptions'], 'title'))->toContain($title);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$create['json']['id']}", $token);
    }
});
