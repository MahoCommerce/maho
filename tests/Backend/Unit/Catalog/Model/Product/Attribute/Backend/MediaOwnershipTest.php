<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * A save of the gallery changes or deletes an image only when its value_id is an image of the product.
 */
it('ignores the images of another product', function (): void {
    $calls = [];
    $resource = $this->createMock(Mage_Catalog_Model_Resource_Product_Attribute_Backend_Media::class);
    $resource->method('getValueIds')->willReturn([7]);
    $resource->method('deleteGalleryValueInStore')->willReturnCallback(function ($valueId) use (&$calls, $resource) {
        $calls[] = ['store_value', (int) $valueId];
        return $resource;
    });
    $resource->method('insertGalleryValueInStore')->willReturnCallback(function (array $data) use (&$calls, $resource) {
        $calls[] = ['insert_value', (int) $data['value_id']];
        return $resource;
    });
    $resource->method('deleteGallery')->willReturnCallback(function ($valueIds) use (&$calls, $resource) {
        $calls[] = ['delete', $valueIds];
        return $resource;
    });

    $backend = $this->createPartialMock(Mage_Catalog_Model_Product_Attribute_Backend_Media::class, ['_getResource']);
    $backend->method('_getResource')->willReturn($resource);
    $backend->setAttribute(Mage::getModel('catalog/resource_eav_attribute')->setData(['attribute_id' => 88, 'attribute_code' => 'media_gallery']));

    $image = ['label' => 'Image', 'position' => 1, 'disabled' => 0, 'removed' => 0];
    $product = $this->getMockBuilder(Mage_Catalog_Model_Product::class)->onlyMethods(['getStoreIds'])->getMock();
    $product->method('getStoreIds')->willReturn([]);
    $product->setData(['entity_id' => 5, 'store_id' => 0, 'media_gallery' => ['images' => [
        ['value_id' => '7', 'file' => '/o/w/own.jpg'] + $image,
        ['value_id' => '12', 'file' => '/o/t/other.jpg'] + $image,
        ['value_id' => '13', 'file' => '/o/t/other2.jpg', 'removed' => 1] + $image,
    ]]]);

    $backend->afterSave($product);

    expect($calls)->toBe([['store_value', 7], ['insert_value', 7], ['delete', []]]);
});
