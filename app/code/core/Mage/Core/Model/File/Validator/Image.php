<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Model_File_Validator_Image
{
    public const string NAME = 'isImage';

    protected ?string $_originalFileName = null;

    /** @var array<int, int> */
    protected array $_allowedImageTypes = [
        IMAGETYPE_WEBP,
        IMAGETYPE_AVIF,
        IMAGETYPE_JPEG,
        IMAGETYPE_GIF,
        IMAGETYPE_JPEG2000,
        IMAGETYPE_PNG,
        IMAGETYPE_TIFF_II,
        IMAGETYPE_TIFF_MM,
    ];

    /**
     * Setter for original filename
     */
    public function setOriginalFileName(?string $filename): static
    {
        $this->_originalFileName = $filename;
        return $this;
    }

    /**
     * @param list<string> $imageFileExtensions
     */
    public function setAllowedImageTypes(array $imageFileExtensions = []): static
    {
        $map = [
            'webp' => [IMAGETYPE_WEBP],
            'avif' => [IMAGETYPE_AVIF],
            'tif' => [IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM],
            'tiff' => [IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM],
            'jpg' => [IMAGETYPE_JPEG, IMAGETYPE_JPEG2000],
            'jpe' => [IMAGETYPE_JPEG, IMAGETYPE_JPEG2000],
            'jpeg' => [IMAGETYPE_JPEG, IMAGETYPE_JPEG2000],
            'gif' => [IMAGETYPE_GIF],
            'png' => [IMAGETYPE_PNG],
            'apng' => [IMAGETYPE_PNG],
            'svg' => [], // SVG is XML-based, not a raster format - handled by separate validator
        ];

        $this->_allowedImageTypes = [];

        foreach ($imageFileExtensions as $extension) {
            if (isset($map[$extension])) {
                foreach ($map[$extension] as $imageType) {
                    $this->_allowedImageTypes[$imageType] = $imageType;
                }
            }
        }

        return $this;
    }

    /**
     * Validation callback for checking if file is image
     * Destroy malicious code in image by reprocessing
     *
     * @param  string $filePath Path to temporary uploaded file
     * @throws Mage_Core_Exception
     */
    public function validate(string $filePath): void
    {
        // Skip SVG files - they are handled by Mage_Core_Model_File_Validator_Svg
        // Use original filename if available (temp files don't have extensions)
        $filenameToCheck = $this->_originalFileName ?: $filePath;
        $extension = strtolower(pathinfo($filenameToCheck, PATHINFO_EXTENSION));

        if ($extension === 'svg') {
            return;
        }

        [$imageWidth, $imageHeight, $fileType] = \Maho\Io::getImageSize($filePath);
        if ($fileType) {
            if ($this->isImageType((int) $fileType)) {
                $imageQuality = Mage::getStoreConfigAsInt('system/media_storage_configuration/image_quality');
                //replace tmp image with a re-encoded copy to exclude images with malicious data
                $image = imagecreatefromstring((string) file_get_contents($filePath));
                if ($image !== false) {
                    // A palette image keeps its pixels: a truecolor canvas enlarges a PNG and changes the colors of a GIF.
                    if (imageistruecolor($image)) {
                        $imageWidth = max(1, (int) $imageWidth);
                        $imageHeight = max(1, (int) $imageHeight);
                        $img = imagecreatetruecolor($imageWidth, $imageHeight);
                        imagealphablending($img, false);
                        imagecopyresampled($img, $image, 0, 0, 0, 0, $imageWidth, $imageHeight, $imageWidth, $imageHeight);
                        imagesavealpha($img, true);
                        $image = $img;
                    }

                    switch ($fileType) {
                        case IMAGETYPE_GIF:
                            imagegif($image, $filePath);
                            break;
                        case IMAGETYPE_JPEG:
                            imagejpeg($image, $filePath, $imageQuality);
                            break;
                        case IMAGETYPE_WEBP:
                            imagewebp($image, $filePath, $imageQuality);
                            break;
                        case IMAGETYPE_AVIF:
                            imageavif($image, $filePath, $imageQuality);
                            break;
                        case IMAGETYPE_PNG:
                            imagepng($image, $filePath);
                            break;
                        default:
                            break;
                    }

                    return;
                }
                throw Mage::exception('Mage_Core', Mage::helper('core')->__('Invalid image.'));
            }
        }
        throw Mage::exception('Mage_Core', Mage::helper('core')->__('Invalid MIME type.'));
    }

    /**
     * Returns is image by image type
     */
    protected function isImageType(?int $nImageType): bool
    {
        return in_array($nImageType, $this->_allowedImageTypes);
    }
}
