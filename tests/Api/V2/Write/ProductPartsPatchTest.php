<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Helpers\ApiV2Helper;

/**
 * PATCH changes only the fields in the body (RFC 7396) and PUT replaces the record (RFC 9110), so a PUT gives the
 * same record as a POST of the same body. This file checks the records below a product and the stock.
 */

const PARTS_STORE_CODE = 'pest_parts_store';

afterAll(function (): void {
    cleanupTestData();
    $store = Mage::getModel('core/store')->load(PARTS_STORE_CODE, 'code');
    if ($store->getId()) {
        Mage::register('isSecureArea', true);
        try {
            $store->delete();
        } finally {
            Mage::unregister('isSecureArea');
        }
    }
});

function partsToken(): string
{
    return serviceToken(['products/write', 'products/delete', 'products/read', 'inventory/write']);
}

function partsProduct(string $type = 'simple'): array
{
    $create = apiPost('/api/rest/v2/products', [
        'sku' => 'PEST-PARTS-' . substr(uniqid(), -8),
        'name' => 'Pest Parts',
        'type' => $type,
        'price' => 10,
    ], partsToken());
    expect($create['status'])->toBeIn([200, 201]);
    trackCreated('product', $create['json']['id']);
    return $create['json'];
}

function partsPng(): string
{
    $image = imagecreatetruecolor(1, 1);
    ob_start();
    imagepng($image);
    return base64_encode((string) ob_get_clean());
}

it('changes only the fields of a PATCH, and gives a PUT the result of a POST', function (
    string $path,
    string $type,
    array $full,
    array $patch,
    array $patched,
    array $minimal,
): void {
    $token = partsToken();
    $base = '/api/rest/v2/products/' . partsProduct($type)['id'] . "/{$path}";
    $created = apiPost($base, $full, $token);
    expect($created['status'])->toBeIn([200, 201]);
    $url = "{$base}/{$created['json']['id']}";

    $change = apiPatch($url, $patch, $token);
    $expected = array_filter($patched + $created['json'], fn(mixed $value): bool => $value !== null);
    expect($change['status'])->toBe(200)
        ->and($change['json'])->toEqual($expected);

    $new = apiPost('/api/rest/v2/products/' . partsProduct($type)['id'] . "/{$path}", $minimal, $token);
    $replace = apiPut($url, $minimal, $token);
    expect($new['status'])->toBeIn([200, 201])
        ->and($replace['status'])->toBe(200)
        ->and($replace['json'])->toEqual(['id' => $created['json']['id']] + $new['json']);

    $unknown = apiPatch($url, ['nope' => 1], $token);
    expect($unknown['status'])->toBe(400)
        ->and(apiDelete($url, $token)['status'])->toBeIn([200, 204])
        ->and(apiPatch($url, $patch, $token)['status'])->toBe(404);
})->with([
    'field option' => [
        'custom-options', 'simple',
        ['title' => 'Text', 'type' => 'field', 'required' => true, 'sortOrder' => 3, 'price' => 2.5, 'priceType' => 'percent', 'sku' => 'txt', 'maxCharacters' => 20],
        ['title' => 'New', 'maxCharacters' => null, 'sortOrder' => null],
        ['title' => 'New', 'maxCharacters' => null, 'sortOrder' => 0],
        ['title' => 'Text', 'type' => 'field'],
    ],
    'downloadable link' => [
        'downloadable-links', 'downloadable',
        ['title' => 'File', 'price' => 4.5, 'sortOrder' => 2, 'numberOfDownloads' => 5, 'isShareable' => 1, 'linkUrl' => 'https://example.com/a.zip', 'sampleType' => 'url', 'sampleUrl' => 'https://example.com/s.zip'],
        ['title' => 'New', 'numberOfDownloads' => null, 'sampleUrl' => null],
        ['title' => 'New', 'numberOfDownloads' => 0, 'sampleUrl' => null, 'sampleType' => null],
        ['title' => 'File', 'linkUrl' => 'https://example.com/a.zip'],
    ],
]);

it('changes only the fields of a PATCH of an image, and resets the others with a PUT', function (): void {
    $token = partsToken();
    $base = '/api/rest/v2/products/' . partsProduct()['id'] . '/media';
    $first = apiPost($base, ['base64' => partsPng(), 'filename' => 'one.png'], $token)['json'];
    $image = apiPost($base, ['base64' => partsPng(), 'filename' => 'two.png', 'label' => 'Two', 'position' => 7, 'types' => ['image'], 'disabled' => true], $token)['json'];

    $patched = apiPatch("{$base}/{$image['id']}", ['label' => 'New'], $token);
    expect($patched['status'])->toBe(200)
        ->and($patched['json'])->toEqual(['label' => 'New'] + $image);

    // A new image goes after the other images, is visible, and has no label and no role
    $replaced = apiPut("{$base}/{$image['id']}", [], $token);
    expect($replaced['status'])->toBe(200)
        ->and($replaced['json'])->toEqual(['position' => $first['position'] + 1, 'disabled' => false, 'types' => []] + array_diff_key($image, ['label' => 0]));

    expect(apiPut("{$base}/{$image['id']}", ['file' => '/x.png'], $token)['status'])->toBe(400);
});

it('sets the list of bundle selections, and keeps the ID of a selection that stays', function (): void {
    $token = partsToken();
    $base = '/api/rest/v2/products/' . partsProduct('bundle')['id'] . '/bundle-options';
    [$one, $two, $three] = [partsProduct()['id'], partsProduct()['id'], partsProduct()['id']];
    $option = apiPost($base, [
        'title' => 'Color', 'type' => 'radio', 'required' => false, 'position' => 4,
        'selections' => [['productId' => $one, 'qty' => 2, 'canChangeQty' => false, 'position' => 1], ['productId' => $two, 'qty' => 3, 'position' => 2]],
    ], $token)['json'];
    [$first, $second] = $option['selections'];
    $url = "{$base}/{$option['id']}";

    $renamed = apiPatch($url, ['title' => 'Size'], $token);
    expect($renamed['status'])->toBe(200)
        ->and($renamed['json'])->toEqual(['title' => 'Size'] + $option);

    $changed = apiPatch($url, ['selections' => [['selectionId' => $first['selectionId'], 'position' => 1, 'qty' => 5], ['productId' => $three, 'position' => 3]]], $token);
    expect($changed['status'])->toBe(200)
        ->and($changed['json']['selections'])->toHaveCount(2)
        ->and($changed['json']['selections'][0])->toEqual(['qty' => 5] + $first)
        ->and($changed['json']['selections'][1]['productId'])->toBe($three);

    $foreign = apiPatch($url, ['selections' => [['selectionId' => $second['selectionId']]]], $token);
    expect($foreign['status'])->toBe(422);

    $replaced = apiPut($url, ['title' => 'Color', 'selections' => [['selectionId' => $first['selectionId'], 'productId' => $one]]], $token);
    expect($replaced['status'])->toBe(200)
        ->and($replaced['json'])->toEqual([
            'title' => 'Color', 'type' => 'select', 'required' => true, 'position' => 0,
            'selections' => [['qty' => 1, 'canChangeQty' => true, 'position' => 0] + $first],
        ] + $option)
        ->and(apiPut($url, ['title' => 'Color'], $token)['json']['selections'])->toBe([]);
});

it('replaces the values of a select option with a PUT, and only the titles in a store view', function (): void {
    ApiV2Helper::ensureMahoBootstrapped();
    if (!Mage::getModel('core/store')->load(PARTS_STORE_CODE, 'code')->getId()) {
        $website = Mage::app()->getWebsite(1);
        Mage::getModel('core/store')->setCode(PARTS_STORE_CODE)->setWebsiteId((int) $website->getId())
            ->setGroupId((int) $website->getDefaultGroupId())->setName('Pest Parts Store')->setIsActive()->setSortOrder(99)->save();
    }
    $token = partsToken();
    $base = '/api/rest/v2/products/' . partsProduct()['id'] . '/custom-options';
    $option = apiPost($base, ['title' => 'Size', 'type' => 'drop_down', 'required' => true, 'values' => [
        ['title' => 'Small', 'price' => 1, 'sku' => 's'], ['title' => 'Large', 'price' => 2, 'sku' => 'l'],
    ]], $token)['json'];
    [$small, $large] = $option['values'];
    $url = "{$base}/{$option['id']}";
    $storeUrl = $url . '?store=' . PARTS_STORE_CODE;

    $translated = apiPatch($storeUrl, ['title' => 'Taille', 'values' => [['id' => $small['id'], 'title' => 'Petit'], ['id' => $large['id'], 'title' => 'Grand']]], $token);
    expect($translated['status'])->toBe(200)
        ->and(array_column($translated['json']['values'], 'title'))->toBe(['Petit', 'Grand']);

    // A PUT in a store view replaces the titles of that store view: a left-out title shows the default one again
    $store = apiPut($storeUrl, ['values' => [['id' => $small['id'], 'title' => 'Mini']]], $token);
    expect($store['status'])->toBe(200)
        ->and($store['json'])->toEqual(['values' => [['title' => 'Mini'] + $small, $large]] + $option);

    $replaced = apiPut($url, ['title' => 'Size', 'type' => 'drop_down', 'values' => [['id' => $small['id'], 'title' => 'S']]], $token);
    expect($replaced['status'])->toBe(200)
        ->and($replaced['json']['required'])->toBeFalse()
        ->and($replaced['json']['values'])->toHaveCount(1)
        ->and($replaced['json']['values'][0]['id'])->toBe($small['id'])
        ->and((float) $replaced['json']['values'][0]['price'])->toBe(0.0);
});

it('changes the stock of the SKU in the URI, and null takes the store configuration', function (): void {
    $token = partsToken();
    $sku = partsProduct()['sku'];
    $url = "/api/rest/v2/inventory/{$sku}";

    $set = apiPatch($url, ['qty' => 5, 'minQty' => 2], $token);
    $reset = apiPatch($url, ['minQty' => null], $token);

    expect($set['status'])->toBe(200)
        ->and($set['json']['minQty'])->toEqual(2)
        ->and($reset['status'])->toBe(200)
        ->and($reset['json']['useConfigMinQty'])->toBeTrue()
        ->and($reset['json']['qty'])->toEqual(5)
        ->and(apiPatch($url, ['sku' => 'other', 'qty' => 1], $token)['status'])->toBe(400)
        ->and(apiPatch('/api/rest/v2/inventory/PEST/NONE.1', ['qty' => 1], $token)['json']['message'] ?? '')->toContain('PEST/NONE.1');
});
