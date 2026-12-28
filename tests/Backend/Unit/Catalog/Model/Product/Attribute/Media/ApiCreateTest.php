<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('writes the decoded content, never a copy of the local file that the content names', function (): void {
    $localImage = tempnam(sys_get_temp_dir(), 'maho_api_local');
    file_put_contents($localImage, Maho::getImageManager()->createImage(40, 20)->fill('ff0000')
        ->encodeUsingFormat(\Intervention\Image\Format::PNG)->toString());
    $added = [];
    $backend = $this->createMock(Mage_Catalog_Model_Product_Attribute_Backend_Media::class);
    $backend->method('addImage')->willReturnCallback(function ($product, $file) use (&$added): string {
        $added[] = $file;
        return '/l/o/local.png';
    });
    $gallery = $this->createMock(Mage_Catalog_Model_Resource_Eav_Attribute::class);
    $gallery->method('getBackend')->willReturn($backend);
    $session = $this->createPartialMock(Mage_Api_Model_Session::class, ['getSessionId']);
    $session->method('getSessionId')->willReturn('pest_' . uniqid());
    $api = $this->createPartialMock(Mage_Catalog_Model_Product_Attribute_Media_Api::class, ['_initProduct', '_getGalleryAttribute', '_getSession']);
    $api->method('_initProduct')->willReturn($this->createPartialMock(Mage_Catalog_Model_Product::class, ['save']));
    $api->method('_getGalleryAttribute')->willReturn($gallery);
    $api->method('_getSession')->willReturn($session);

    try {
        expect(fn() => $api->create(1, ['file' => ['mime' => 'image/png', 'content' => base64_encode($localImage)]]))
            ->toThrow(Mage_Api_Exception::class)
            ->and($added)->toBe([]);
    } finally {
        @unlink($localImage);
    }
});
