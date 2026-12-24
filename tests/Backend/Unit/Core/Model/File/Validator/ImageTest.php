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

it('keeps the palette and the colors of an image, and drops the appended data', function (string $extension): void {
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

/**
 * A PNG with one row of 8 bit pixels.
 */
function validatorImagePng(int $colorType, string $row, string $chunkType, string $chunkData): string
{
    $chunk = fn(string $type, string $data) => pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', strlen($row), 1, 8, $colorType, 0, 0, 0))
        . $chunk($chunkType, $chunkData) . $chunk('IDAT', (string) gzcompress("\0" . $row)) . $chunk('IEND', '');
}

it('keeps the transparent color of a grayscale PNG', function (): void {
    $result = imagecreatefromstring(validatorImageResult(validatorImagePng(0, "\x00\x01\x7f\xff", 'tRNS', pack('n', 1))));

    expect(array_column(validatorImagePixels($result), 'alpha'))->toBe([0, 127, 0, 0]);
});

it('keeps the size of a GIF with a frame that is smaller than the image', function (): void {
    $image = imagecreate(2, 2);
    imagecolorallocate($image, 255, 0, 0);
    imagefill($image, 0, 0, imagecolorallocate($image, 0, 255, 0));
    imagecolortransparent($image, 0);
    ob_start();
    imagegif($image);
    // Bytes 6 to 9 of a GIF hold the width and the height of the image
    $bytes = substr_replace((string) ob_get_clean(), pack('vv', 4, 3), 6, 4);

    $result = imagecreatefromstring(validatorImageResult($bytes));

    expect([imagesx($result), imagesy($result)])->toBe([4, 3])
        ->and(imagecolorsforindex($result, imagecolorat($result, 1, 1)))->toBe(['red' => 0, 'green' => 255, 'blue' => 0, 'alpha' => 0])
        ->and(imagecolorat($result, 3, 2))->toBe(imagecolortransparent($result));
});

it('refuses a palette PNG with pixels outside its color table', function (): void {
    $bytes = validatorImagePng(3, "\x05\x05\x05\x05", 'PLTE', "\xff\x00\x00\x00\xff\x00");

    // GD reports the broken color table as warnings
    set_error_handler(fn() => true);
    try {
        expect(fn() => validatorImageResult($bytes))->toThrow(Mage_Core_Exception::class, 'Invalid image.');
    } finally {
        restore_error_handler();
    }
});
