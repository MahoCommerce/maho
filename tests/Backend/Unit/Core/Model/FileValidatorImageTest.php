<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * @return list<array<string, int>>
 */
function validatorImagePixels(GdImage $image): array
{
    $pixels = [];
    for ($y = 0; $y < imagesy($image); $y++) {
        for ($x = 0; $x < imagesx($image); $x++) {
            $pixels[] = imagecolorsforindex($image, imagecolorat($image, $x, $y));
        }
    }
    return $pixels;
}

it('keeps the palette and the colors of an image, and drops the appended data', function (string $extension) {
    $image = imagecreate(64, 64);
    imagecolorallocatealpha($image, 0, 0, 0, 127);
    imagecolorallocatealpha($image, 200, 100, 50, 64);
    for ($i = 2; $i < 256; $i++) {
        imagecolorallocate($image, $i, ($i * 37) % 256, ($i * 91) % 256);
    }
    for ($y = 0; $y < 64; $y++) {
        for ($x = 0; $x < 64; $x++) {
            imagesetpixel($image, $x, $y, ($x + $y * 64) % 256);
        }
    }
    imagecolortransparent($image, 0);
    $path = Mage::getBaseDir('var') . "/validator-palette.$extension";
    "image$extension"($image, $path);
    file_put_contents($path, '<?php echo 1;', FILE_APPEND);
    $expected = validatorImagePixels(imagecreatefromstring((string) file_get_contents($path)));

    Mage::getModel('core/file_validator_image')->validate($path);

    $content = (string) file_get_contents($path);
    unlink($path);
    $result = imagecreatefromstring($content);
    expect(imageistruecolor($result))->toBeFalse()
        ->and(validatorImagePixels($result))->toBe($expected)
        ->and($content)->not->toContain('<?php');
})->with(['png', 'gif']);
