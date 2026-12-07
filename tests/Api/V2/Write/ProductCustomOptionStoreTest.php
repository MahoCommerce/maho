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
const OPTION_OTHER_STORE_CODE = 'apitest_option_store_other';

beforeAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();
    foreach ([OPTION_STORE_CODE => 97, OPTION_OTHER_STORE_CODE => 98] as $code => $sortOrder) {
        $store = Mage::getModel('core/store')->load($code, 'code');
        if (!$store->getId()) {
            $website = Mage::app()->getWebsite(1);
            $store->setCode($code)
                ->setWebsiteId((int) $website->getId())
                ->setGroupId((int) $website->getDefaultGroupId())
                ->setName('API Option Store Test Store ' . $sortOrder)
                ->setIsActive()
                ->setSortOrder($sortOrder)
                ->save();
        }
    }
});

afterAll(function (): void {
    cleanupTestData();
    foreach ([OPTION_STORE_CODE, OPTION_OTHER_STORE_CODE] as $code) {
        $store = Mage::getModel('core/store')->load($code, 'code');
        if ($store->getId()) {
            Mage::register('isSecureArea', true);
            try {
                $store->delete();
            } finally {
                Mage::unregister('isSecureArea');
            }
        }
    }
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

/**
 * Create a drop-down option with the values Small and Large, with titles in the store view of the test and in the
 * other store view of the test.
 *
 * @return array{int, int, int} the IDs of the option, of Small and of Large
 */
function optionStoreUseDefaultFixture(int $productId, string $token): array
{
    $create = apiPost("/api/rest/v2/products/{$productId}/custom-options", [
        'title' => 'Size',
        'type' => 'drop_down',
        'values' => [['title' => 'Small'], ['title' => 'Large']],
    ], $token);
    expect($create['status'])->toBeIn([200, 201]);
    $optionId = $create['json']['id'];
    [$small, $large] = array_column($create['json']['values'], 'id');
    foreach ([OPTION_STORE_CODE => ['Größe', 'Klein', 'Groß'], OPTION_OTHER_STORE_CODE => ['Taille', 'Petit', 'Grand']] as $code => [$title, $smallTitle, $largeTitle]) {
        $write = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store={$code}", [
            'title' => $title,
            'values' => [['id' => $small, 'title' => $smallTitle], ['id' => $large, 'title' => $largeTitle]],
        ], $token);
        expect($write['status'])->toBe(200);
    }
    return [$optionId, $small, $large];
}

it('removes the store view titles of an option and of a value with useDefault', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    [$optionId, $small] = optionStoreUseDefaultFixture($productId, $token);

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, [
            'useDefault' => ['title'],
            'values' => [['id' => $small, 'useDefault' => ['title']]],
        ], $token);

        expect($update['status'])->toBe(200)
            ->and($update['json']['title'])->toBe('Size')
            ->and(array_column($update['json']['values'], 'title'))->toBe(['Small', 'Groß']);

        $store = optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE]);
        $default = optionStoreRead($productId, $optionId);
        $other = optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_OTHER_STORE_CODE]);
        expect($store['title'])->toBe('Size')
            ->and(array_column($store['values'], 'title'))->toBe(['Small', 'Groß'])
            ->and($default['title'])->toBe('Size')
            ->and(array_column($default['values'], 'title'))->toBe(['Small', 'Large'])
            ->and($other['title'])->toBe('Taille')
            ->and(array_column($other['values'], 'title'))->toBe(['Petit', 'Grand']);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('applies useDefault to its own object only', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    [$optionId, $small, $large] = optionStoreUseDefaultFixture($productId, $token);

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, [
            'values' => [['id' => $small, 'useDefault' => ['title']], ['id' => $large, 'title' => 'Riesig']],
        ], $token);

        expect($update['status'])->toBe(200)
            ->and($update['json']['title'])->toBe('Größe')
            ->and(array_column($update['json']['values'], 'title'))->toBe(['Small', 'Riesig']);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('refuses useDefault without a store view', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    [$optionId, $small] = optionStoreUseDefaultFixture($productId, $token);

    try {
        $option = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", ['useDefault' => ['title']], $token);
        $value = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", [
            'values' => [['id' => $small, 'useDefault' => ['title']]],
        ], $token);

        expect($option['status'])->toBe(422)
            ->and(array_column($option['json']['details']['errors'] ?? [], 'field'))->toBe(['useDefault'])
            ->and($value['status'])->toBe(422)
            ->and(array_column($value['json']['details']['errors'] ?? [], 'field'))->toBe(['values'])
            ->and(array_column($value['json']['details']['errors'] ?? [], 'message'))->toBe(['Value at index 0: only a store view can use the default value.'])
            ->and(optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE])['title'])->toBe('Größe');
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('refuses a useDefault code other than title and names it', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    [$optionId, $small] = optionStoreUseDefaultFixture($productId, $token);

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, [
            'useDefault' => ['title', 'price'],
            'values' => [['id' => $small, 'useDefault' => ['sku']]],
        ], $token);

        expect($update['status'])->toBe(422)
            ->and(array_column($update['json']['details']['errors'] ?? [], 'field'))->toBe(['useDefault', 'values'])
            ->and(array_column($update['json']['details']['errors'] ?? [], 'message'))->toBe([
                'Unknown field for the default value: price',
                'Value at index 0: unknown field for the default value: sku',
            ]);
        $store = optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE]);
        expect($store['title'])->toBe('Größe')
            ->and(array_column($store['values'], 'title'))->toBe(['Klein', 'Groß']);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('refuses an empty title of an option and of a value in a store view', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    [$optionId, $small] = optionStoreUseDefaultFixture($productId, $token);

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, [
            'title' => ' ',
            'values' => [['id' => $small, 'title' => '']],
        ], $token);

        expect($update['status'])->toBe(422)
            ->and(array_column($update['json']['details']['errors'] ?? [], 'field'))->toBe(['title', 'values'])
            ->and(array_column($update['json']['details']['errors'] ?? [], 'message'))->toBe([
                'Title is required',
                'Value at index 0 must have a title',
            ]);
        $store = optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE]);
        expect($store['title'])->toBe('Größe')
            ->and(array_column($store['values'], 'title'))->toBe(['Klein', 'Groß']);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('lets useDefault win over a title in the same object, as for a product', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    [$optionId, $small] = optionStoreUseDefaultFixture($productId, $token);

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, [
            'title' => 'Maß',
            'useDefault' => ['title'],
            'values' => [['id' => $small, 'title' => '', 'useDefault' => ['title']]],
        ], $token);

        expect($update['status'])->toBe(200)
            ->and($update['json']['title'])->toBe('Size')
            ->and(array_column($update['json']['values'], 'title'))->toBe(['Small', 'Groß']);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('refuses useDefault on a value without the ID of a value of the option', function (): void {
    $productId = fixtures('product_id');
    $token = serviceToken(['products/write', 'products/delete']);
    [$optionId, $small] = optionStoreUseDefaultFixture($productId, $token);

    try {
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, [
            'values' => [['useDefault' => ['title']], ['id' => $small + 100000, 'useDefault' => ['title']]],
        ], $token);

        expect($update['status'])->toBe(422)
            ->and(array_column($update['json']['details']['errors'] ?? [], 'message'))->toBe([
                'Value at index 0 must have the ID of a value of the option',
                'Value at index 1 must have the ID of a value of the option',
            ])
            ->and(array_column(optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE])['values'], 'title'))->toBe(['Klein', 'Groß']);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('accepts useDefault for a title that has no store view title', function (): void {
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
        $update = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}?store=" . OPTION_STORE_CODE, [
            'useDefault' => ['title'],
            'values' => [['id' => $small, 'useDefault' => ['title']]],
        ], $token);

        expect($update['status'])->toBe(200)
            ->and($update['json']['title'])->toBe('Size')
            ->and(array_column($update['json']['values'], 'title'))->toBe(['Small']);
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});

it('keeps the default title of an option in a store view when the body has no title', function (): void {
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
            'values' => [['id' => $small, 'title' => 'Klein']],
        ], $token, ['X-Store-Code' => OPTION_STORE_CODE]);
        $default = apiPut("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", ['title' => 'Dimension'], $token);

        expect($update['status'])->toBe(200)
            ->and($update['json']['title'])->toBe('Size')
            ->and($default['status'])->toBe(200)
            ->and(optionStoreRead($productId, $optionId, ['X-Store-Code' => OPTION_STORE_CODE])['title'])->toBe('Dimension');
    } finally {
        apiDelete("/api/rest/v2/products/{$productId}/custom-options/{$optionId}", $token);
    }
});
