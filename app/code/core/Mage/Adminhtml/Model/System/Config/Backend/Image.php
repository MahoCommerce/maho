<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2021-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Model_System_Config_Backend_Image extends Mage_Adminhtml_Model_System_Config_Backend_File
{
    /**
     * @return list<string>
     */
    #[\Override]
    protected function _getAllowedExtensions(): array
    {
        return \Maho\Io\File::ALLOWED_IMAGES_EXTENSIONS;
    }

    #[\Override]
    protected function addValidators(Mage_Core_Model_File_Uploader $uploader): void
    {
        parent::addValidators($uploader);

        $allowedExtensions = $this->_getAllowedExtensions();

        $uploader->setValidMimeTypes(Mage::helper('core')->getMimeTypes($allowedExtensions));

        // Add image validator for raster images
        $validator = Mage::getModel('core/file_validator_image');
        $validator->setAllowedImageTypes($allowedExtensions);

        // Pass original filename to validator so it can check the extension
        // (temp files don't have extensions)
        $originalFileName = $_FILES['groups']['name'][$this->getGroupId()]['fields'][$this->getField()]['value'] ?? null;
        if ($originalFileName) {
            $validator->setOriginalFileName((string) $originalFileName);
        }

        $uploader->addValidateCallback(Mage_Core_Model_File_Validator_Image::NAME, $validator, 'validate');

        // Add SVG validator only if SVG is allowed and the uploaded file is actually an SVG
        if (in_array('svg', $allowedExtensions)) {
            if (strtolower(
                pathinfo((string) $originalFileName, PATHINFO_EXTENSION),
            ) === 'svg') {
                $svgValidator = Mage::getModel('core/file_validator_svg');
                $uploader->addValidateCallback(Mage_Core_Model_File_Validator_Svg::NAME, $svgValidator, 'validate');
            }
        }
    }
}
