<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2 Price History Read Tests
 *
 * READ-ONLY (safe for synced database).
 *
 * @group read
 */

describe('GET /api/rest/v2/products/{id}/price-history', function (): void {

    it('lets an admin list the recorded prices of a product', function (): void {
        $response = apiGet('/api/rest/v2/products/' . fixtures('product_id') . '/price-history', adminToken());

        expect($response['status'])->toBeSuccessful();
        expect(getItems($response))->toBeArray();
    });

    it('forbids a customer', function (): void {
        $response = apiGet('/api/rest/v2/products/' . fixtures('product_id') . '/price-history', customerToken());

        expect($response['status'])->toBeForbidden();
    });

    it('answers 404 for a product that does not exist', function (): void {
        $response = apiGet('/api/rest/v2/products/999999999/price-history', adminToken());

        expect($response['status'])->toBe(404);
    });

    it('rejects a website filter that is not an integer', function (): void {
        $response = apiGet('/api/rest/v2/products/' . fixtures('product_id') . '/price-history?websiteId=abc', adminToken());

        expect($response['status'])->toBe(400);
    });

});

describe('GET /api/rest/v2/price-history/noncompliant-products', function (): void {

    it('lets an admin list the non-compliant products', function (): void {
        $response = apiGet('/api/rest/v2/price-history/noncompliant-products', adminToken());

        expect($response['status'])->toBeSuccessful();
        expect(getItems($response))->toBeArray();
    });

    it('forbids a customer', function (): void {
        $response = apiGet('/api/rest/v2/price-history/noncompliant-products', customerToken());

        expect($response['status'])->toBeForbidden();
    });

});

describe('GET /api/rest/v2/products/{id}', function (): void {

    it('crosses out the regular price while the price history is off', function (): void {
        $response = apiGet('/api/rest/v2/products/' . fixtures('product_id'));
        $product = $response['json'];

        // The API leaves out a null field. The test store does not enable the price history.
        expect($response['status'])->toBeSuccessful();
        expect($product)->not->toHaveKey('lowestPricePeriodDays');
        if (isset($product['price'], $product['finalPrice']) && $product['finalPrice'] < $product['price']) {
            expect($product['referencePrice'])->toBe($product['price']);
            expect($product['discountPercent'])->toBeInt();
        } else {
            expect($product)->not->toHaveKey('referencePrice');
        }
    });

});
