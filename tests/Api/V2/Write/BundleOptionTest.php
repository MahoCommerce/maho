<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2 Bundle Option Sub-Resource Tests
 *
 * @group write
 */

afterAll(function (): void {
    cleanupTestData();
});

describe('Bundle Options, CRUD Lifecycle', function (): void {

    it('creates a bundle product, adds option with selections, reads, deletes', function (): void {
        $token = serviceToken(['products/write', 'products/delete', 'products/read']);
        $suffix = substr(uniqid(), -6);

        // Create bundle product
        $bundle = apiPost('/api/rest/v2/products', [
            'sku' => "PEST-BUNDLE-{$suffix}",
            'name' => 'Pest Bundle Product',
            'type' => 'bundle',
            'price' => 0,
        ], $token);
        expect($bundle['status'])->toBeIn([200, 201]);
        $bundleId = $bundle['json']['id'];
        trackCreated('product', $bundleId);

        // Create two simple products for selections
        $child1 = apiPost('/api/rest/v2/products', [
            'sku' => "PEST-BSEL1-{$suffix}",
            'name' => 'Bundle Selection 1',
            'price' => 15,
        ], $token);
        expect($child1['status'])->toBeIn([200, 201]);
        $child1Id = $child1['json']['id'];
        trackCreated('product', $child1Id);

        $child2 = apiPost('/api/rest/v2/products', [
            'sku' => "PEST-BSEL2-{$suffix}",
            'name' => 'Bundle Selection 2',
            'price' => 25,
        ], $token);
        expect($child2['status'])->toBeIn([200, 201]);
        $child2Id = $child2['json']['id'];
        trackCreated('product', $child2Id);

        // Add bundle option with selections
        $addOption = apiPost("/api/rest/v2/products/{$bundleId}/bundle-options", [
            'title' => 'Choose Color',
            'type' => 'radio',
            'required' => true,
            'position' => 1,
            'selections' => [
                ['productId' => $child1Id, 'qty' => 1, 'isDefault' => true, 'position' => 1],
                ['productId' => $child2Id, 'qty' => 1, 'isDefault' => false, 'position' => 2],
            ],
        ], $token);
        expect($addOption['status'])->toBeIn([200, 201]);
        $optionId = $addOption['json']['id'] ?? null;
        expect($optionId)->not->toBeNull();

        // Read back options
        $read = apiGet("/api/rest/v2/products/{$bundleId}/bundle-options");
        expect($read['status'])->toBe(200);
        $options = getItems($read);
        expect(count($options))->toBeGreaterThanOrEqual(1);
        $option = $options[0];
        expect($option['title'])->toBe('Choose Color');
        expect($option['type'])->toBe('radio');
        expect($option['selections'])->toHaveCount(2);

        // Delete the option (RESTful path-param id, matching the PUT route)
        $delete = apiDelete("/api/rest/v2/products/{$bundleId}/bundle-options/{$optionId}", $token);
        expect($delete['status'])->toBeIn([200, 204]);

        // Verify empty
        $empty = apiGet("/api/rest/v2/products/{$bundleId}/bundle-options");
        expect($empty['status'])->toBe(200);
        $emptyOptions = getItems($empty);
        expect($emptyOptions)->toHaveCount(0);
    });

    it('takes an MCP selection that gives only the product', function (): void {
        // The MCP server checks the arguments against the input schema, and REST takes this same selection.
        if (!mcpPackagesInstalled()) {
            $this->markTestSkipped('MCP packages are not installed.');
        }
        $token = serviceToken(['products/write', 'products/delete', 'products/read']);
        $suffix = substr(uniqid(), -6);

        $bundle = apiPost('/api/rest/v2/products', [
            'sku' => "PEST-BUNDLE-MCP-{$suffix}",
            'name' => 'Pest Bundle MCP',
            'type' => 'bundle',
            'price' => 0,
        ], $token);
        expect($bundle['status'])->toBeIn([200, 201]);
        trackCreated('product', $bundle['json']['id']);

        $child = apiPost('/api/rest/v2/products', [
            'sku' => "PEST-BMCP-{$suffix}",
            'name' => 'Bundle MCP Selection',
            'price' => 15,
        ], $token);
        expect($child['status'])->toBeIn([200, 201]);
        trackCreated('product', $child['json']['id']);

        $created = mcpTool('catalog_products_bundle_options_create', [
            'productId' => $bundle['json']['id'],
            'title' => 'Choose Size',
            'selections' => [['productId' => $child['json']['id']]],
        ], $token, mcpSession($token));
        expect(mcpRefusal($created))->toBeNull();

        $options = getItems(apiGet("/api/rest/v2/products/{$bundle['json']['id']}/bundle-options"));
        expect(array_column($options[0]['selections'] ?? [], 'productId'))->toBe([$child['json']['id']]);
    });

    it('keeps no option when a selection is rejected', function (): void {
        $token = serviceToken(['products/write', 'products/delete', 'products/read']);
        $suffix = substr(uniqid(), -6);

        $bundle = apiPost('/api/rest/v2/products', [
            'sku' => "PEST-BUNDLE-REJ-{$suffix}",
            'name' => 'Pest Bundle Rejected',
            'type' => 'bundle',
            'price' => 0,
        ], $token);
        expect($bundle['status'])->toBeIn([200, 201]);
        $bundleId = $bundle['json']['id'];
        trackCreated('product', $bundleId);

        $child = apiPost('/api/rest/v2/products', [
            'sku' => "PEST-BREJ-{$suffix}",
            'name' => 'Bundle Rejected Selection',
            'price' => 15,
        ], $token);
        expect($child['status'])->toBeIn([200, 201]);
        $childId = $child['json']['id'];
        trackCreated('product', $childId);

        $response = apiPost("/api/rest/v2/products/{$bundleId}/bundle-options", [
            'title' => 'Pest rejected',
            'type' => 'radio',
            'selections' => [['productId' => $childId, 'price' => -1]],
        ], $token);
        expect($response['status'])->toBe(422);

        $read = apiGet("/api/rest/v2/products/{$bundleId}/bundle-options");
        expect($read['status'])->toBe(200);
        expect(getItems($read))->toBe([]);
    });

    it('rejects bundle operations on a simple product', function (): void {
        $token = serviceToken(['products/write', 'products/delete']);
        $suffix = substr(uniqid(), -6);
        $simple = apiPost('/api/rest/v2/products', [
            'sku' => "PEST-SIMPLE-BDL-{$suffix}",
            'name' => 'Simple For Bundle Test',
            'price' => 10,
        ], $token);
        expect($simple['status'])->toBeIn([200, 201]);
        $simpleId = $simple['json']['id'];
        trackCreated('product', $simpleId);

        $response = apiGet("/api/rest/v2/products/{$simpleId}/bundle-options");
        expect($response['status'])->toBe(404);
    });

});
