<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use League\Flysystem\Local\LocalFilesystemAdapter;
use Maho\Storage\Mount;
use Maho\Storage\MountRegistry;
use Maho\Storage\Url\StoreBaseUrlGenerator;

uses(Tests\MahoBackendTestCase::class);

/**
 * The image names of an import file are joined onto the media folder of the import. A name with a parent
 * segment read any file of the server into the product media.
 */
describe('image names of an import outside its media folder', function (): void {
    beforeEach(function (): void {
        $this->root = sys_get_temp_dir() . '/maho_import_uploader_dir_' . uniqid();
        mkdir($this->root . '/import/sub', 0777, true);
        mkdir($this->root . '/private', 0777, true);
        $this->mount = new Mount('media', new LocalFilesystemAdapter($this->root . '/media'), null, new StoreBaseUrlGenerator('media'));
        MountRegistry::register($this->mount);

        $png = Maho::getImageManager()->createImage(10, 10)->fill('ff0000')
            ->encodeUsingFormat(\Intervention\Image\Format::PNG)->toString();
        file_put_contents($this->root . '/import/a.png', $png);
        file_put_contents($this->root . '/import/sub/b.png', $png);
        file_put_contents($this->root . '/private/secret.png', $png);
        @symlink($this->root . '/private/secret.png', $this->root . '/import/link.png');

        $this->uploader = new Mage_ImportExport_Model_Import_Uploader();
        $this->uploader->setTrustedMedia(true);
        $this->uploader->init();
        $this->uploader->setDestStoragePath('catalog/product');
        $this->uploader->setTmpDir($this->root . '/import');
    });

    afterEach(function (): void {
        MountRegistry::reset();
        \Maho\Io\File::rmdirRecursive($this->root, true);
    });

    it('stores a file inside the media folder', function (string $fileName, string $stored): void {
        expect($this->uploader->move($fileName)['file'])->toBe($stored);
    })->with([
        'file name' => ['a.png', '/a/_/a.png'],
        'leading slash' => ['/a.png', '/a/_/a.png'],
        'subfolder' => ['sub/b.png', '/b/_/b.png'],
        'parent segment that stays inside' => ['sub/../a.png', '/a/_/a.png'],
    ]);

    it('refuses a name that leaves the media folder', function (string $fileName): void {
        expect(fn() => $this->uploader->move($fileName))->toThrow(Mage_Core_Exception::class, 'was not found')
            ->and($this->mount->listFiles('catalog/product')->toArray())->toBe([]);
    })->with([
        'parent segments' => ['../private/secret.png'],
        'parent segments after a subfolder' => ['sub/../../private/secret.png'],
        'backslash parent segments' => ['..\\private\\secret.png'],
        'NUL byte' => ["a.png\0"],
        'symlink to a file outside' => ['link.png'],
        'the media folder itself' => ['.'],
        'missing file' => ['missing.png'],
    ]);
});

describe('category images of an import outside its media folder', function (): void {
    beforeEach(function (): void {
        $this->root = sys_get_temp_dir() . '/maho_import_category_image_' . uniqid();
        mkdir($this->root . '/media/sub', 0777, true);
        mkdir($this->root . '/private', 0777, true);
        touch($this->root . '/media/a.png');
        touch($this->root . '/private/secret.png');

        $this->entity = new class extends Mage_ImportExport_Model_Import_Entity_Category {
            public function __construct() {}

            public function source(string $mediaDir, string $image): ?string
            {
                $this->_parameters = [self::PARAM_MEDIA_DIR => $mediaDir];
                return $this->_getImageSource($image);
            }

            public function applyImage(string $image): mixed
            {
                $this->_parameters = [];
                $category = Mage::getModel('catalog/category');
                $this->_applyValues($category, ['image' => $image]);
                return $category->getData('image');
            }
        };
    });

    afterEach(function (): void {
        \Maho\Io\File::rmdirRecursive($this->root, true);
    });

    it('finds an image inside the media folder', function (): void {
        expect($this->entity->source($this->root . '/media', '/a.png'))->toBe($this->root . '/media/a.png');
    });

    it('refuses an image that leaves the media folder', function (string $image): void {
        expect($this->entity->source($this->root . '/media', $image))->toBeNull();
    })->with([
        'parent segments' => ['../private/secret.png'],
        'backslash parent segments' => ['..\\private\\secret.png'],
        'NUL byte' => ["a.png\0"],
    ]);

    it('imports the image name that the validation checked, without spaces around it', function (string $image, ?string $expected): void {
        expect($this->entity->applyImage($image))->toBe($expected);
    })->with([
        'spaces around the name' => [' a.png ', 'a.png'],
        'only spaces' => ['   ', null],
    ]);
});
