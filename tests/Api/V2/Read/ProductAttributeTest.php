<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2 Product Attribute / Attribute Set metadata Tests (READ)
 *
 * Covers /attributes and /attribute-sets for the products.
 * Attribute metadata is admin-or-grant only.
 *
 * @group read
 */

describe('GET /api/rest/v2/attributes', function (): void {

    it('rejects anonymous access', function (): void {
        expect(apiGet('/api/rest/v2/attributes?entityType=catalog_product')['status'])->toBeUnauthorized();
    });

    it('lists product attributes for an admin', function (): void {
        $response = apiGet('/api/rest/v2/attributes?entityType=catalog_product', adminToken());

        expect($response['status'])->toBe(200);
        $items = getItems($response);
        expect($items)->toBeArray()->not->toBeEmpty();
        expect($items[0])->toHaveKey('attributeCode');
        expect($items[0])->toHaveKey('frontendInput');
    });

    it('returns a single attribute with metadata fields', function (): void {
        $list = apiGet('/api/rest/v2/attributes?entityType=catalog_product', adminToken());
        $first = getItems($list)[0] ?? null;
        expect($first)->not->toBeNull();

        $response = apiGet('/api/rest/v2/attributes/' . (int) $first['id'], adminToken());

        expect($response['status'])->toBe(200);
        foreach (['attributeCode', 'frontendInput', 'backendType', 'isRequired', 'scope'] as $key) {
            expect($response['json'])->toHaveKey($key);
        }
    });

    it('returns 404 for a non-existent attribute', function (): void {
        expect(apiGet('/api/rest/v2/attributes/999999', adminToken())['status'])->toBeNotFound();
    });

});

describe('GET /api/rest/v2/attribute-sets', function (): void {

    it('rejects anonymous access', function (): void {
        expect(apiGet('/api/rest/v2/attribute-sets?entityType=catalog_product')['status'])->toBeUnauthorized();
    });

    it('lists product attribute sets and exposes attribute codes', function (): void {
        $response = apiGet('/api/rest/v2/attribute-sets?entityType=catalog_product', adminToken());

        expect($response['status'])->toBe(200);
        $items = getItems($response);
        expect($items)->toBeArray()->not->toBeEmpty();
        expect($items[0])->toHaveKey('attributeSetName');

        $detail = apiGet('/api/rest/v2/attribute-sets/' . (int) $items[0]['id'], adminToken());
        expect($detail['status'])->toBe(200);
        expect($detail['json'])->toHaveKey('attributeCodes');
        expect($detail['json']['attributeCodes'])->toBeArray();
    });

});

describe('GraphQL product attribute metadata', function (): void {

    it('resolves an attribute by code', function (): void {
        // `name` is a core product attribute present in every install.
        // Alternate-key lookup folded into the collection: attributes(entityType:, code:).
        $query = <<<'GRAPHQL'
        query GetAttr($code: String!) {
            attributes(entityType: "catalog_product", code: $code) {
                edges { node {
                    attributeCode
                    frontendInput
                    backendType
                } }
            }
        }
        GRAPHQL;

        $response = gqlQuery($query, ['code' => 'name'], adminToken());

        expect($response['status'])->toBe(200);
        expect($response['json'])->not->toHaveKey('errors');
        expect($response['json']['data']['attributes']['edges'][0]['node']['attributeCode'])->toBe('name');
    });

});
