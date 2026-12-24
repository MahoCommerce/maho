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

    expect(fn() => validatorImageResult(substr($bytes, 0, 33)))->toThrow(Mage_Core_Exception::class, 'Invalid image.');
});
