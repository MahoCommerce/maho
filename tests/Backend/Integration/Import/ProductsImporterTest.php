<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho
 */

declare(strict_types=1);

use Maho\Import\Importer\Products;
use Maho\Import\RowException;

uses(Tests\MahoBackendTestCase::class);

/**
 * @param list<list<string>> $rows
 */
function productsCsv(array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'products') . '.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row, escape: '\\');
    }
    fclose($handle);
    return $path;
}

function productsCleanup(): void
{
    $collection = Mage::getResourceModel('catalog/product_collection')->addFieldToFilter('sku', ['like' => 'IMP-%']);
    foreach ($collection as $product) {
        Mage::getModel('catalog/product')->load($product->getId())->delete();
    }
    @unlink(Mage::getBaseDir('media') . '/catalog/product/i/m/imp-pic.png');
}

function productsRootName(): string
{
    return Mage::getModel('catalog/category')->load(Mage::app()->getStore(1)->getRootCategoryId())->getName();
}

/**
 * A PNG with a text chunk, so the security re-encode always changes its bytes.
 */
function productsTaggedPng(string $path): void
{
    $image = imagecreatetruecolor(4, 4);
    ob_start();
    imagepng($image);
    $png = ob_get_clean();
    $chunk = 'tEXt' . "Comment\0imported";
    $text = pack('N', strlen($chunk) - 4) . $chunk . pack('N', crc32($chunk));
    $iend = strrpos($png, 'IEND') - 4;
    file_put_contents($path, substr($png, 0, $iend) . $text . substr($png, $iend));
}

/**
 * @param array<string, mixed> $options
 */
function productsImportPicture(array $options): string
{
    $website = Mage::app()->getStore(1)->getWebsite()->getCode();
    $mediaDir = sys_get_temp_dir() . '/imp-products-' . uniqid();
    mkdir($mediaDir);
    productsTaggedPng($mediaDir . '/imp-pic.png');
    $path = productsCsv([
        ['sku', '_attribute_set', '_type', '_product_websites', '_root_category', 'name', 'price', 'status', 'visibility', 'tax_class_id', 'weight', 'description', 'short_description', 'qty', 'is_in_stock', '_media_image', 'image'],
        ['IMP-SIMPLE', 'Default', 'simple', $website, productsRootName(), 'Imp Simple', '1', '1', '4', '2', '1', 'Long', 'Short', '5', '1', 'imp-pic.png', 'imp-pic.png'],
    ]);
    $sourceHash = md5_file($mediaDir . '/imp-pic.png');
    (new Products())->import($path, [Products::OPTION_MEDIA_DIR => $mediaDir, ...$options]);
    unlink($path);
    unlink($mediaDir . '/imp-pic.png');
    rmdir($mediaDir);
    expect(is_file(Mage::getBaseDir('media') . '/catalog/product/i/m/imp-pic.png'))->toBeTrue();
    return $sourceHash;
}

beforeEach(fn() => productsCleanup());
afterEach(fn() => productsCleanup());

it('imports a simple product with a picture from the media folder and reruns without a second picture', function (): void {
    $website = Mage::app()->getStore(1)->getWebsite()->getCode();
    $mediaDir = sys_get_temp_dir() . '/imp-products-' . uniqid();
    mkdir($mediaDir);
    imagepng(imagecreatetruecolor(4, 4), $mediaDir . '/imp-pic.png');
    $path = productsCsv([
        ['sku', '_attribute_set', '_type', '_product_websites', '_root_category', 'name', 'price', 'status', 'visibility', 'tax_class_id', 'weight', 'description', 'short_description', 'qty', 'is_in_stock', '_media_image', 'image', 'small_image', 'thumbnail'],
        ['IMP-SIMPLE', 'Default', 'simple', $website, productsRootName(), 'Imp Simple', '12.50', '1', '4', '2', '1', 'Long', 'Short', '5', '1', 'imp-pic.png', 'imp-pic.png', 'imp-pic.png', 'imp-pic.png'],
    ]);
    $options = [Products::OPTION_MEDIA_DIR => $mediaDir];
    $source = file_get_contents($path);
    $pictureHash = md5_file($mediaDir . '/imp-pic.png');

    $result = (new Products())->import($path, $options);
    expect($result->created)->toBe(1);
    expect(file_get_contents($path))->toBe($source);
    expect(md5_file($mediaDir . '/imp-pic.png'))->toBe($pictureHash);

    $product = Mage::getModel('catalog/product')->load(Mage::getModel('catalog/product')->getIdBySku('IMP-SIMPLE'));
    expect($product->getName())->toBe('Imp Simple');
    expect((float) $product->getPrice())->toBe(12.5);
    expect($product->getImage())->toBe('/i/m/imp-pic.png');
    expect(is_file(Mage::getBaseDir('media') . '/catalog/product/i/m/imp-pic.png'))->toBeTrue();
    expect(array_map('intval', $product->getWebsiteIds()))->toContain((int) Mage::app()->getStore(1)->getWebsiteId());

    (new Products())->import($path, $options);
    $gallery = Mage::getModel('catalog/product')->load($product->getId())->getMediaGalleryImages();
    expect($gallery->count())->toBe(1);
    expect(is_file(Mage::getBaseDir('media') . '/catalog/product/i/m/imp-pic_1.png'))->toBeFalse();
    expect(Mage::getResourceModel('catalog/product_collection')->addFieldToFilter('sku', 'IMP-SIMPLE')->count())->toBe(1);

    unlink($path);
    unlink($mediaDir . '/imp-pic.png');
    rmdir($mediaDir);
});

it('takes the file of an old small_image column as the image of the product', function (): void {
    $website = Mage::app()->getStore(1)->getWebsite()->getCode();
    $mediaDir = sys_get_temp_dir() . '/imp-products-' . uniqid();
    mkdir($mediaDir);
    imagepng(imagecreatetruecolor(4, 4), $mediaDir . '/imp-pic.png');
    $path = productsCsv([
        ['sku', '_attribute_set', '_type', '_product_websites', '_root_category', 'name', 'price', 'status', 'visibility', 'tax_class_id', 'weight', 'description', 'short_description', 'qty', 'is_in_stock', '_media_image', 'small_image', 'thumbnail'],
        ['IMP-OLD', 'Default', 'simple', $website, productsRootName(), 'Imp Old', '12.50', '1', '4', '2', '1', 'Long', 'Short', '5', '1', 'imp-pic.png', 'imp-pic.png', 'imp-pic.png'],
    ]);

    (new Products())->import($path, [Products::OPTION_MEDIA_DIR => $mediaDir]);

    $product = Mage::getModel('catalog/product')->load(Mage::getModel('catalog/product')->getIdBySku('IMP-OLD'));
    expect($product->getImage())->toBe('/i/m/imp-pic.png')
        ->and($product->getSmallImage())->toBe('/i/m/imp-pic.png');

    unlink($path);
    unlink($mediaDir . '/imp-pic.png');
    rmdir($mediaDir);
});

it('rejects a missing picture, a category without a root and an entity error, with line numbers, and keeps an exported injected column', function (): void {
    $website = Mage::app()->getStore(1)->getWebsite()->getCode();
    $importer = new Products();
    $options = [Products::OPTION_MEDIA_DIR => sys_get_temp_dir()];
    $header = ['sku', '_attribute_set', '_type', '_product_websites', '_root_category', '_category', 'name', 'price', 'status', 'visibility', 'tax_class_id', 'weight', 'description', 'short_description', '_media_image'];
    $row = fn(string $rootCategory, string $category, string $price, string $mediaImage): array => ['IMP-A', 'Default', 'simple', $website, $rootCategory, $category, 'A', $price, '1', '4', '2', '1', 'Long', 'Short', $mediaImage];

    $path = productsCsv([$header, $row(productsRootName(), '', '1', 'nope.png')]);
    expect(fn() => $importer->validate($path, $options))->toThrow(RowException::class, "line 2: _media_image 'nope.png' not found");
    unlink($path);

    $outside = sys_get_temp_dir() . '/imp-outside-' . uniqid();
    mkdir($outside . '/media', 0777, true);
    mkdir($outside . '/other');
    productsTaggedPng($outside . '/other/imp-pic.png');
    $path = productsCsv([$header, $row(productsRootName(), '', '1', '../other/imp-pic.png')]);
    expect(fn() => $importer->validate($path, [Products::OPTION_MEDIA_DIR => $outside . '/media']))
        ->toThrow(RowException::class, "line 2: _media_image '../other/imp-pic.png' not found");
    unlink($path);
    unlink($outside . '/other/imp-pic.png');
    rmdir($outside . '/other');
    rmdir($outside . '/media');
    rmdir($outside);

    $path = productsCsv([$header, $row('', 'Some Cat', '1', '')]);
    expect(fn() => $importer->validate($path, $options))->toThrow(RowException::class, '_root_category is required');
    unlink($path);

    // Maho's own product export carries _media_attribute_id, so a round trip must not be refused
    $path = productsCsv([[...$header, '_media_attribute_id'], [...$row(productsRootName(), '', '1', ''), '88']]);
    $importer->validate($path, $options);
    unlink($path);

    $path = productsCsv([$header, $row(productsRootName(), '', 'free', '')]);
    $source = file_get_contents($path);
    expect(fn() => $importer->validate($path, $options))->toThrow(RowException::class, "line 2: Invalid value for 'price' (line 2)");
    expect(file_get_contents($path))->toBe($source);
    unlink($path);

    expect(Mage::getModel('catalog/product')->getIdBySku('IMP-A'))->toBeFalse();
});

it('stores a trusted picture byte for byte', function (): void {
    $sourceHash = productsImportPicture([Products::OPTION_TRUSTED_MEDIA => true]);
    expect(md5_file(Mage::getBaseDir('media') . '/catalog/product/i/m/imp-pic.png'))->toBe($sourceHash);
});

it('re-encodes an untrusted picture', function (): void {
    $sourceHash = productsImportPicture([]);
    expect(md5_file(Mage::getBaseDir('media') . '/catalog/product/i/m/imp-pic.png'))->not->toBe($sourceHash);
});
