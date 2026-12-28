<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function validatorImageResult(string $bytes): string
{
    $path = Mage::getBaseDir('var') . '/validator-image.tmp';
    file_put_contents($path, $bytes);
    try {
        Mage::getModel('core/file_validator_image')->validate($path);
        return (string) file_get_contents($path);
    } finally {
        unlink($path);
    }
}

it('drops the data after the image', function (string $extension): void {
    $bytes = (string) Maho::getImageManager()->createImage(4, 4)->fill('c86432')->encodeUsingFileExtension($extension);

    $result = validatorImageResult($bytes . '<?php echo 1;');

    expect($result)->not->toContain('<?php')
        ->and(getimagesizefromstring($result)[2])->toBe(getimagesizefromstring($bytes)[2]);
})->with(['png', 'gif', 'jpg', 'webp']);

it('keeps the frames of an animated GIF', function (): void {
    $manager = Maho::getImageManager();
    $builder = Intervention\Gif\Builder::canvas(4, 4);
    foreach (['ff0000', '00ff00', '0000ff'] as $color) {
        $builder->addFrame((string) $manager->createImage(4, 4)->fill($color)->encodeUsingFileExtension('gif'), 0.1);
    }

    $result = $manager->decodeBinary(validatorImageResult($builder->encode()));

    expect($result->count())->toBe(3);
});

it('refuses a file that has only the header of an image', function (): void {
    $bytes = (string) Maho::getImageManager()->createImage(4, 4)->encodeUsingFileExtension('png');

    expect(fn(): string => validatorImageResult(substr($bytes, 0, 33)))->toThrow(Mage_Core_Exception::class, 'Invalid image.');
});

it('keeps the first frame of a GIF that the animation reader refuses', function (): void {
    $bytes = (string) Maho::getImageManager()->createImage(4, 4)->fill('c86432')->encodeUsingFileExtension('gif');

    // The last byte is the end marker of a GIF
    $result = validatorImageResult(substr($bytes, 0, -1) . '<?php echo 1;');

    expect($result)->not->toContain('<?php')
        ->and(getimagesizefromstring($result)[2])->toBe(IMAGETYPE_GIF);
});

it('accepts a WebP when the image quality is 101', function (): void {
    $bytes = (string) Maho::getImageManager()->createImage(4, 4)->fill('c86432')->encodeUsingFileExtension('webp');
    Mage::app()->getStore()->setConfig('system/media_storage_configuration/image_quality', '101');

    expect(getimagesizefromstring(validatorImageResult($bytes))[2])->toBe(IMAGETYPE_WEBP);
});

it('refuses an image when it cannot write the encoded file', function (): void {
    if (posix_geteuid() === 0) {
        $this->markTestSkipped('root writes every file');
    }
    $path = Mage::getBaseDir('var') . '/validator-image-readonly.tmp';
    file_put_contents($path, (string) Maho::getImageManager()->createImage(4, 4)->encodeUsingFileExtension('png'));
    chmod($path, 0444);
    // Outside developer mode, a failed write is only a warning in the log
    $developerMode = Mage::getIsDeveloperMode();
    Mage::setIsDeveloperMode(false);

    try {
        expect(fn() => Mage::getModel('core/file_validator_image')->validate($path))
            ->toThrow(Mage_Core_Exception::class, 'Could not write the image file.');
    } finally {
        Mage::setIsDeveloperMode($developerMode);
        unlink($path);
    }
});
