<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Tests\Helpers\ApiV2Helper;

/**
 * A custom option write with ?store= or X-Store-Code saves the titles of that store view, as the admin product form
 * does in a store view. Without a store view, it writes the default values.
 *
 * @group write
 */

const OPTION_STORE_CODE = 'apitest_option_store';

beforeAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();
    $store = Mage::getModel('core/store')->load(OPTION_STORE_CODE, 'code');
    if (!$store->getId()) {
        $website = Mage::app()->getWebsite(1);
        $store->setCode(OPTION_STORE_CODE)
            ->setWebsiteId((int) $website->getId())
            ->setGroupId((int) $website->getDefaultGroupId())
            ->setName('API Option Store Test Store')
            ->setIsActive()
            ->setSortOrder(97)
            ->save();
    }
});

afterAll(function (): void {
    cleanupTestData();
});

/**
 * @return array<string, mixed>|null the option $optionId of product $productId as GET returns it
 */
function optionStoreRead(int $productId, int $optionId, array $headers = [], string $query = ''): ?array
{
    $read = apiGet("/api/rest/v2/products/{$productId}/custom-options{$query}", serviceToken(), $headers);
    expect($read['status'])->toBe(200);
    foreach (getItems($read) as $option) {
        if (($option['id'] ?? 0) === $optionId) {
            return $option;
        }
    }
    return null;
}

it('writes the title of a store view with ?store= or X-Store-Code', function (array $headers, string $query): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", [
        'title' => 'Size',
        'type' => 'drop_down',
        'values' => [['title' => 'Small'], ['title' => 'Large', 'price' => 2.0]],
    ], $token);
    expect($create['status'])->toBeIn([200, 201]);
    $optionId = $create['json']['id'];
    [$small, $large] = array_column($create['json']['values'], 'id');

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}{$query}", [
            'title' => 'Größe',
            'values' => [['id' => $small, 'title' => 'Klein']],
        ], $token, $headers);

        expect($update['status'])->toBe(200)
            ->and($update['json']['title'])->toBe('Größe')
            ->and(array_column($update['json']['values'], 'title'))->toBe(['Klein', 'Large']);

        $default = optionStoreRead($productId, $optionId);
        $store = optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE]);
        expect($default['title'])->toBe('Size')
            ->and(array_column($default['values'], 'title'))->toBe(['Small', 'Large'])
            ->and($store['title'])->toBe('Größe')
            ->and(array_column($store['values'], 'title'))->toBe(['Klein', 'Large'])
            ->and(array_column($store['values'], 'id'))->toBe([$small, $large]);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
})->with([
    'query' => [[], '?store=' . OPTION_STORE_CODE],
    'header' => [['X-Store-Code' => OPTION_STORE_CODE], ''],
]);

it('refuses a change of a field other than the title in a store view', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", ['title' => 'Engraving', 'type' => 'field'], $token);
    $optionId = $create['json']['id'];

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, [
            'title' => 'Gravur',
            'type' => 'area',
            'required' => true,
            'sortOrder' => 4,
            'price' => 5.0,
        ], $token);

        expect($update['status'])->toBe(422)
            ->and(array_column($update['json']['details']['errors'] ?? [], 'field'))->toBe(['type', 'required', 'sortOrder', 'price'])
            ->and(optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE])['title'])->toBe('Engraving');
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('accepts in a store view the body that GET returns, with a new title', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", ['title' => 'Engraving', 'type' => 'field', 'price' => 5.0], $token);
    $optionId = $create['json']['id'];

    try {
        $body = optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE]);
        unset($body['id'], $body['@id'], $body['@type']);
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", ['title' => 'Gravur'] + $body, $token, ['X-Store-Code' => OPTION_STORE_CODE]);

        expect($update['status'])->toBe(200)
            ->and($update['json']['title'])->toBe('Gravur')
            ->and(optionStoreRead($productId, $optionId)['title'])->toBe('Engraving');
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('writes the default title without a store view', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", ['title' => 'Engraving', 'type' => 'field'], $token);
    $optionId = $create['json']['id'];

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", ['title' => 'Monogram', 'required' => true], $token);

        expect($update['status'])->toBe(200)
            ->and($update['json']['title'])->toBe('Monogram')
            ->and($update['json']['required'])->toBeTrue()
            ->and(optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE])['title'])->toBe('Monogram');
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('accepts in a store view the body that GET returns for a select option, with new titles', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", [
        'title' => 'Size',
        'type' => 'drop_down',
        'values' => [['title' => 'Small'], ['title' => 'Large', 'price' => 2.0]],
    ], $token);
    $optionId = $create['json']['id'];

    try {
        $body = optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE]);
        unset($body['id'], $body['@id'], $body['@type']);
        $body['title'] = 'Größe';
        $body['values'][0]['title'] = 'Klein';
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $body, $token, ['X-Store-Code' => OPTION_STORE_CODE]);

        expect($update['status'])->toBe(200)
            ->and($update['json']['title'])->toBe('Größe')
            ->and(array_column($update['json']['values'], 'title'))->toBe(['Klein', 'Large'])
            ->and(optionStoreRead($productId, $optionId)['title'])->toBe('Size');
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('updates the values in place without a store view and keeps their store view titles', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", [
        'title' => 'Size',
        'type' => 'drop_down',
        'values' => [['title' => 'Small'], ['title' => 'Large', 'price' => 2.0], ['title' => 'Huge', 'price' => 3.0]],
    ], $token);
    $optionId = $create['json']['id'];
    [$small, $large, $huge] = array_column($create['json']['values'], 'id');

    try {
        $store = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, [
            'values' => [['id' => $small, 'title' => 'Klein']],
        ], $token);
        expect($store['status'])->toBe(200);

        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", [
            'values' => [['id' => $small, 'price' => 1.0], ['id' => $large], ['title' => 'Medium', 'sortOrder' => 5]],
        ], $token);

        expect($update['status'])->toBe(200)
            ->and(array_column($update['json']['values'], 'title'))->toBe(['Small', 'Large', 'Medium'])
            ->and(array_map(floatval(...), array_column($update['json']['values'], 'price')))->toBe([1.0, 2.0, 0.0])
            ->and(array_slice(array_column($update['json']['values'], 'id'), 0, 2))->toBe([$small, $large])
            ->and(array_column($update['json']['values'], 'id'))->not->toContain($huge);

        $read = optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE]);
        expect(array_column($read['values'], 'title'))->toBe(['Klein', 'Large', 'Medium']);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('refuses a value with an ID that is not a value of the option', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", [
        'title' => 'Size',
        'type' => 'drop_down',
        'values' => [['title' => 'Small']],
    ], $token);
    $optionId = $create['json']['id'];
    $small = $create['json']['values'][0]['id'];

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", [
            'values' => [['id' => $small + 100000, 'title' => 'Large']],
        ], $token);

        expect($update['status'])->toBe(422)
            ->and(array_column($update['json']['details']['errors'] ?? [], 'field'))->toBe(['values'])
            ->and(array_column(optionStoreRead($productId, $optionId)['values'], 'id'))->toBe([$small]);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('refuses a value ID that the list repeats', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", [
        'title' => 'Size',
        'type' => 'drop_down',
        'values' => [['title' => 'Small'], ['title' => 'Large']],
    ], $token);
    $optionId = $create['json']['id'];
    $ids = array_column($create['json']['values'], 'id');

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", [
            'values' => [['id' => $ids[0], 'title' => 'Klein'], ['id' => $ids[0], 'title' => 'Petit']],
        ], $token);

        expect($update['status'])->toBe(422)
            ->and(array_column($update['json']['details']['errors'] ?? [], 'field'))->toBe(['values'])
            ->and(array_column($update['json']['details']['errors'] ?? [], 'message'))->toBe(['Value at index 1 has the same ID as an earlier value'])
            ->and(array_column(optionStoreRead($productId, $optionId)['values'], 'title'))->toBe(['Small', 'Large']);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('refuses in a store view a value ID that the list repeats', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", [
        'title' => 'Size',
        'type' => 'drop_down',
        'values' => [['title' => 'Small'], ['title' => 'Large']],
    ], $token);
    $optionId = $create['json']['id'];
    $ids = array_column($create['json']['values'], 'id');

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, [
            'values' => [['id' => $ids[0], 'title' => 'Klein'], ['id' => $ids[0], 'title' => 'Petit']],
        ], $token);

        expect($update['status'])->toBe(422)
            ->and(array_column($update['json']['details']['errors'] ?? [], 'field'))->toBe(['values'])
            ->and(array_column($update['json']['details']['errors'] ?? [], 'message'))->toBe(['Value at index 1 has the same ID as an earlier value'])
            ->and(array_column(optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE])['values'], 'title'))->toBe(['Small', 'Large']);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('writes an option with a token limited to a store view only with that store view', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", ['title' => 'Engraving', 'type' => 'field'], $token);
    $optionId = $create['json']['id'];
    $storeId = (int) Mage::getModel('core/store')->load(OPTION_STORE_CODE, 'code')->getId();
    $limited = serviceToken(['products/write'], [$storeId]);

    try {
        $default = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", ['title' => 'Monogram'], $limited);
        $store = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, ['title' => 'Gravur'], $limited);

        expect($default['status'])->toBe(403)
            ->and($store['status'])->toBe(200)
            ->and(optionStoreRead($productId, $optionId)['title'])->toBe('Engraving')
            ->and(optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE])['title'])->toBe('Gravur');
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});
