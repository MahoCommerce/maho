<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

/**
 * @phpstan-import-type InputValue from Mage_Eav_Model_Attribute_Data_Abstract
 */
class Mage_Eav_Model_Attribute_Data_Image extends Mage_Eav_Model_Attribute_Data_File
{
    private const array ALLOWED_IMAGE_TYPES = [
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_AVIF => 'avif',
    ];

    /** @var array<string, array<int|string, mixed>|false> */
    private array $imageSizes = [];

    /**
     * Validate file by attribute validate rules
     * Return array of errors
     *
     * @param array<int|string, bool|int|string> $value An upload of $_FILES
     * @return list<string>
     */
    #[\Override]
    protected function _validateByRules(array $value): array
    {
        $label  = Mage::helper('eav')->__($this->getAttribute()->getStoreLabel());
        $rules  = $this->getAttribute()->getValidateRules();

        $imageProp = $this->readImageSize($value['tmp_name']);

        if (!is_uploaded_file($value['tmp_name']) || !$imageProp) {
            return [
                Mage::helper('eav')->__('"%s" is not a valid file', $label),
            ];
        }

        if (!isset(self::ALLOWED_IMAGE_TYPES[$imageProp[2]])) {
            return [
                Mage::helper('eav')->__('"%s" is not a valid image format', $label),
            ];
        }

        $errors = [];
        if (!empty($rules['max_file_size'])) {
            $size = $value['size'];
            if ($rules['max_file_size'] < $size) {
                $errors[] = Mage::helper('eav')->__('"%s" exceeds the allowed file size.', $label);
            }
        }

        if (!empty($rules['max_image_width'])) {
            if ($rules['max_image_width'] < $imageProp[0]) {
                $r = $rules['max_image_width'];
                $errors[] = Mage::helper('eav')->__('"%s" width exceeds allowed value of %s px.', $label, $r);
            }
        }
        if (!empty($rules['max_image_heght'])) {
            if ($rules['max_image_heght'] < $imageProp[1]) {
                $r = $rules['max_image_heght'];
                $errors[] = Mage::helper('eav')->__('"%s" height exceeds allowed value of %s px.', $label, $r);
            }
        }

        return $errors;
    }

    /**
     * @param InputValue $value
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function compactValue(array|string|int|float|bool|null $value): static
    {
        if (is_array($value) && !$this->getIsAjaxRequest()) {
            $value = $this->_setImageTypeExtension($value);
        }

        return parent::compactValue($value);
    }

    /**
     * Give the uploaded file the extension of its real image type.
     *
     * @param array<int|string, bool|int|string> $value An upload of $_FILES
     * @return array<int|string, bool|int|string>
     */
    protected function _setImageTypeExtension(array $value): array
    {
        if (empty($value['tmp_name']) || !isset($value['name'])) {
            return $value;
        }
        $imageProp = $this->readImageSize($value['tmp_name']);
        if ($imageProp && isset(self::ALLOWED_IMAGE_TYPES[$imageProp[2]])) {
            $value['name'] = pathinfo($value['name'], PATHINFO_FILENAME) . '.' . self::ALLOWED_IMAGE_TYPES[$imageProp[2]];
        }
        return $value;
    }

    /**
     * Read the image size of $tmpName once. Validation and the upload both need it.
     *
     * @return array<int|string, mixed>|false
     */
    private function readImageSize(string $tmpName): array|false
    {
        return $this->imageSizes[$tmpName] ??= \Maho\Io::getImageSize($tmpName);
    }
}
