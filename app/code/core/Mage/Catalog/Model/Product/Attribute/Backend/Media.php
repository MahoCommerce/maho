<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * One image of the gallery data, by key. It comes from the gallery table, from the JSON of the admin gallery or
 * from addImage().
 * - file: the path of the image below the media folder of the products
 * - value_id: the ID of the gallery row, not set for a new image
 * - removed: not empty when the admin removes the image
 * @phpstan-type GalleryImage array{file: string, ...<string, string|int|float|bool|null>}
 * @extends Mage_Eav_Model_Entity_Attribute_Backend_Abstract<Mage_Catalog_Model_Product>
 */
class Mage_Catalog_Model_Product_Attribute_Backend_Media extends Mage_Eav_Model_Entity_Attribute_Backend_Abstract
{
    /**
     * The new path of each image file that the save renamed, by the old path
     *
     * @var array<string, string>
     */
    protected array $_renamedImages = [];

    /**
     * Load attribute data after product loaded
     *
     * @param Mage_Catalog_Model_Product $object
     * @return $this
     */
    #[\Override]
    public function afterLoad($object)
    {
        $attrCode = $this->getAttribute()->getAttributeCode();
        $value = [];
        $value['images'] = [];
        $value['values'] = [];
        $localAttributes = ['label', 'position', 'disabled'];

        foreach ($this->_getResource()->loadGallery($object, $this) as $image) {
            foreach ($localAttributes as $localAttribute) {
                if (is_null($image[$localAttribute])) {
                    $image[$localAttribute . '_use_default'] = true;
                    $image[$localAttribute] = $this->_getDefaultValue($localAttribute, $image);
                } else {
                    $image[$localAttribute . '_use_default'] = false;
                }
            }
            $value['images'][] = $image;
        }

        $object->setData($attrCode, $value);
        return $this;
    }

    /**
     * @param array<string, DbValue> $image
     * @return DbValue
     */
    protected function _getDefaultValue(string $key, array &$image)
    {
        return $image[$key . '_default'] ?? '';
    }

    /**
     * Validate media_gallery attribute data
     *
     * @param Mage_Catalog_Model_Product $object
     * @throws Mage_Core_Exception
     * @return bool
     */
    #[\Override]
    public function validate($object)
    {
        if ($this->getAttribute()->getIsRequired()) {
            $value = $object->getData($this->getAttribute()->getAttributeCode());
            if ($this->getAttribute()->isValueEmpty($value)) {
                if (!(is_array($value) && count($value) > 0)) {
                    return false;
                }
            }
        }
        if ($this->getAttribute()->getIsUnique()) {
            if (!$this->getAttribute()->getEntity()->checkAttributeUniqueValue($this->getAttribute(), $object)) {
                $label = $this->getAttribute()->getFrontend()->getLabel();
                Mage::throwException(Mage::helper('eav')->__('The value of attribute "%s" must be unique.', $label));
            }
        }

        return true;
    }

    /**
     * @param Mage_Catalog_Model_Product $object
     * @return $this
     * @throws Exception
     */
    #[\Override]
    public function beforeSave($object)
    {
        $attrCode = $this->getAttribute()->getAttributeCode();
        $value = $object->getData($attrCode);
        if (!is_array($value) || !isset($value['images'])) {
            return $this;
        }

        if (!is_array($value['images']) && (string) $value['images'] !== '') {
            $value['images'] = Mage::helper('core')->jsonDecode($value['images']);
        }

        $value['values'] ??= [];

        if (!is_array($value['values']) && (string) $value['values'] !== '') {
            $value['values'] = Mage::helper('core')->jsonDecode($value['values']);
        }

        if (!is_array($value['images'])) {
            $value['images'] = [];
        }

        $clearImages = [];
        $newImages   = [];
        $existImages = [];
        if ($object->getIsDuplicate() != true) {
            foreach ($value['images'] as &$image) {
                if (!empty($image['removed'])) {
                    $clearImages[] = $image['file'];
                } elseif (!isset($image['value_id'])) {
                    $newFile = $this->_moveImageFromTmp($image['file']);
                    $image['new_file'] = $newFile;
                    $newImages[$image['file']] = $image;
                    $this->_renamedImages[$image['file']] = $newFile;
                    $image['file'] = $newFile;
                } else {
                    $existImages[$image['file']] = $image;
                }
            }
        } else {
            // For duplicating - only copy images if getDuplicateImages() is true
            if ($object->getDuplicateImages() === true) {
                $value['duplicate'] = [];
                foreach ($value['images'] as &$image) {
                    if (!isset($image['value_id'])) {
                        continue;
                    }
                    $newFile = $this->_copyImage($image['file']);
                    $newImages[$image['file']] = [
                        'new_file' => $newFile,
                        'label' => $image['label'],
                    ];
                    $value['duplicate'][$image['value_id']] = $newFile;
                }
            }
        }

        foreach ($object->getMediaAttributes() as $mediaAttribute) {
            $mediaAttrCode = $mediaAttribute->getAttributeCode();
            $attrData = $object->getData($mediaAttrCode);

            if (empty($attrData)) {
                continue;
            }

            if (in_array($attrData, $clearImages)) {
                $object->setData($mediaAttrCode, 'no_selection');
            }
        }

        foreach ($value['values'] as $mediaAttrCode => $attrData) {
            // Skip null keys - array_key_exists() doesn't accept null in PHP 8.1+
            if ($attrData === null) {
                continue;
            }

            if (array_key_exists($attrData, $newImages)) {
                $object->setData($mediaAttrCode, $newImages[$attrData]['new_file']);
                $label = $newImages[$attrData]['label'] === null || !empty($newImages[$attrData]['label_use_default']) ? $newImages[$attrData]['label_default'] : $newImages[$attrData]['label'];
                $object->setData($mediaAttrCode . '_label', $label);
            }

            if (array_key_exists($attrData, $existImages)) {
                $label = $existImages[$attrData]['label'] === null || !empty($existImages[$attrData]['label_use_default']) ? $existImages[$attrData]['label_default'] : $existImages[$attrData]['label'];
                $object->setData($mediaAttrCode . '_label', $label);
            }
        }

        Mage::dispatchEvent('catalog_product_media_save_before', ['product' => $object, 'images' => $value]);
        $object->setData($attrCode, $value);
        return $this;
    }

    /**
     * Retrieve renamed image name
     *
     * @param string $file
     * @return string
     */
    public function getRenamedImage($file)
    {
        return $this->_renamedImages[$file] ?? $file;
    }

    /**
     * @param Mage_Catalog_Model_Product $object
     * @return $this
     */
    #[\Override]
    public function afterSave($object)
    {
        if ($object->getIsDuplicate() == true) {
            if ($object->getDuplicateImages() === true) {
                $this->duplicate($object);
            }
            return $this;
        }

        $attrCode = $this->getAttribute()->getAttributeCode();
        $value = $object->getData($attrCode);
        if (!is_array($value) || !isset($value['images']) || $object->isLockedAttribute($attrCode)) {
            return $this;
        }

        $storeId = $object->getStoreId();
        $storeIds = $object->getStoreIds();
        $storeIds[] = Mage_Core_Model_App::ADMIN_STORE_ID;

        // remove current storeId
        $storeIds = array_flip($storeIds);
        unset($storeIds[$storeId]);
        $storeIds = array_keys($storeIds);

        $images = Mage::getResourceModel('catalog/product')
            ->getAssignedImages($object, $storeIds);

        $picturesInOtherStores = [];
        foreach ($images as $image) {
            $picturesInOtherStores[$image['filepath']] = true;
        }

        // A value_id that is not an image of this product is ignored, so a save never changes another product
        $ownValueIds = $this->_getResource()->getValueIds((int) $object->getId(), (int) $this->getAttribute()->getId());
        $toDelete = [];
        foreach ($value['images'] as &$image) {
            if (isset($image['value_id']) && !in_array((int) $image['value_id'], $ownValueIds, true)) {
                continue;
            }
            if (!empty($image['removed'])) {
                if (isset($image['value_id']) && !isset($picturesInOtherStores[$image['file']])) {
                    $toDelete[] = (int) $image['value_id'];
                }
                continue;
            }

            if (!isset($image['value_id'])) {
                $data = [];
                $data['entity_id']      = (int) $object->getId();
                $data['attribute_id']   = (int) $this->getAttribute()->getId();
                $data['value']          = $image['file'];
                $image['value_id']      = $this->_getResource()->insertGallery($data);
            }

            if ($storeId === 0) {
                $image['label_use_default'] = false;
                $image['position_use_default'] = false;
            } else {
                $image['label_use_default'] ??= null;
                $image['position_use_default'] ??= null;
            }

            $this->_getResource()->deleteGalleryValueInStore($image['value_id'], $object->getStoreId());

            // Add per store labels, position, disabled
            $data = [];
            $data['value_id'] = $image['value_id'];
            $data['label']    = ($image['label'] === null || $image['label_use_default']) ? null : $image['label'];
            $data['position'] = ($image['position'] === null || $image['position_use_default']) ? null : (int) $image['position'];
            $data['disabled'] = (int) $image['disabled'];
            $data['store_id'] = (int) $object->getStoreId();

            $this->_getResource()->insertGalleryValueInStore($data);
        }

        $this->_getResource()->deleteGallery($toDelete);
        return $this;
    }

    /**
     * Add image to media gallery and return new filename
     *
     * @param string                          $file              file path of image in file system
     * @param string|array<array-key, string>|null $mediaAttribute code of attribute with type 'media_image',
     *                                                           leave blank if image should be only in gallery
     * @param bool                            $move              if true, it will move source file
     * @param bool                            $exclude           mark image as disabled in product page view
     * @throws Mage_Core_Exception
     */
    public function addImage(
        Mage_Catalog_Model_Product $product,
        string $file,
        string|array|null $mediaAttribute = null,
        bool $move = false,
        bool $exclude = true,
    ): string {
        if (str_contains($file, chr(0))
            || preg_match('#(^|[\\\\/])\.\.($|[\\\\/])#', $file)
        ) {
            throw new Exception('Detected malicious path or filename input.');
        }

        $file = realpath($file);

        if (!$file || !file_exists($file)) {
            Mage::throwException(Mage::helper('catalog')->__('Image does not exist.'));
        }

        Mage::dispatchEvent('catalog_product_media_add_image', ['product' => $product, 'image' => $file]);

        $pathinfo = pathinfo($file);
        if (!isset($pathinfo['extension']) || !in_array(strtolower($pathinfo['extension']), \Maho\Io\File::ALLOWED_IMAGES_EXTENSIONS)) {
            Mage::throwException(Mage::helper('catalog')->__('Invalid image file type.'));
        }

        $fileName = $this->getStoredFileName($pathinfo['basename']);
        $fileName = $this->_getNotDuplicatedFilename($fileName, dirname($fileName));

        try {
            $this->_getMount()->copyFromLocalFile($file, $this->_getConfig()->getTmpMediaStoragePath($fileName));
            if ($move) {
                unlink($file);
            }
        } catch (Exception $e) {
            Mage::throwException(Mage::helper('catalog')->__('Failed to move file: %s', $e->getMessage()));
        }

        $attrCode = $this->getAttribute()->getAttributeCode();
        $mediaGalleryData = $product->getData($attrCode);
        $position = 0;
        if (!is_array($mediaGalleryData)) {
            $mediaGalleryData = [
                'images' => [],
            ];
        }

        foreach ($mediaGalleryData['images'] as &$image) {
            if (isset($image['position']) && $image['position'] > $position) {
                $position = $image['position'];
            }
        }

        $position++;
        $mediaGalleryData['images'][] = [
            'file'     => $fileName,
            'position' => $position,
            'label'    => '',
            'disabled' => (int) $exclude,
        ];

        $product->setData($attrCode, $mediaGalleryData);

        if (!is_null($mediaAttribute)) {
            $this->setMediaAttribute($product, $mediaAttribute, $fileName);
        }

        return $fileName;
    }

    /**
     * Add images with different media attributes.
     * Image will be added only once if the same image is used with different media attributes
     *
     * @param list<array{file: string, mediaAttribute: string}> $fileAndAttributesArray the file name and the media attribute of each image
     * @param string $filePath path, where image cand be found
     * @param bool $move if true, it will move source file
     * @param bool $exclude mark image as disabled in product page view
     * @return array{alreadyAddedFiles: array<int, string>, alreadyAddedFilesNames: array<int, string>} parallel arrays with original and renamed files
     * @throws Mage_Core_Exception
     */
    public function addImagesWithDifferentMediaAttributes(
        Mage_Catalog_Model_Product $product,
        array $fileAndAttributesArray,
        string $filePath = '',
        bool $move = false,
        bool $exclude = true,
    ): array {
        $alreadyAddedFiles = [];
        $alreadyAddedFilesNames = [];

        foreach ($fileAndAttributesArray as $key => $value) {
            $keyInAddedFiles = array_search($value['file'], $alreadyAddedFiles, true);
            if ($keyInAddedFiles === false) {
                $savedFileName = $this->addImage($product, $filePath . $value['file'], null, $move, $exclude);
                $alreadyAddedFiles[$key] = $value['file'];
                $alreadyAddedFilesNames[$key] = $savedFileName;
            } else {
                $savedFileName = $alreadyAddedFilesNames[$keyInAddedFiles];
            }

            $this->setMediaAttribute($product, $value['mediaAttribute'], $savedFileName);
        }

        return ['alreadyAddedFiles' => $alreadyAddedFiles, 'alreadyAddedFilesNames' => $alreadyAddedFilesNames];
    }

    /**
     * Update image in gallery
     *
     * @param array<string, mixed> $data
     */
    public function updateImage(Mage_Catalog_Model_Product $product, string $file, array $data): static
    {
        $fieldsMap = [
            'label'    => 'label',
            'position' => 'position',
            'disabled' => 'disabled',
            'exclude'  => 'disabled',
        ];

        $attrCode = $this->getAttribute()->getAttributeCode();

        $mediaGalleryData = $product->getData($attrCode);

        if (!isset($mediaGalleryData['images']) || !is_array($mediaGalleryData['images'])) {
            return $this;
        }

        foreach ($mediaGalleryData['images'] as &$image) {
            if ($image['file'] == $file) {
                foreach ($fieldsMap as $mappedField => $realField) {
                    if (isset($data[$mappedField])) {
                        $image[$realField] = $data[$mappedField];
                    }
                }
            }
        }

        $product->setData($attrCode, $mediaGalleryData);
        return $this;
    }

    /**
     * Remove image from gallery
     *
     * @param string $file
     * @return $this
     */
    public function removeImage(Mage_Catalog_Model_Product $product, $file)
    {
        $attrCode = $this->getAttribute()->getAttributeCode();

        $mediaGalleryData = $product->getData($attrCode);

        if (!isset($mediaGalleryData['images']) || !is_array($mediaGalleryData['images'])) {
            return $this;
        }

        foreach ($mediaGalleryData['images'] as &$image) {
            if ($image['file'] == $file) {
                $image['removed'] = 1;
            }
        }

        $product->setData($attrCode, $mediaGalleryData);

        return $this;
    }

    /**
     * Retrieve image from gallery
     *
     * @return GalleryImage|false
     */
    public function getImage(Mage_Catalog_Model_Product $product, string $file): array|false
    {
        $attrCode = $this->getAttribute()->getAttributeCode();
        $mediaGalleryData = $product->getData($attrCode);
        if (!isset($mediaGalleryData['images']) || !is_array($mediaGalleryData['images'])) {
            return false;
        }

        foreach ($mediaGalleryData['images'] as $image) {
            if ($image['file'] == $file) {
                return $image;
            }
        }

        return false;
    }

    /**
     * Clear media attribute value
     *
     * @param array<array-key, string> $mediaAttribute
     */
    public function clearMediaAttribute(Mage_Catalog_Model_Product $product, array $mediaAttribute): static
    {
        $mediaAttributeCodes = array_keys($product->getMediaAttributes());

        foreach ($mediaAttribute as $attribute) {
            if (in_array($attribute, $mediaAttributeCodes)) {
                $product->setData($attribute);
            }
        }

        return $this;
    }

    /**
     * Set media attribute value
     *
     * @param string|array<array-key, string> $mediaAttribute
     */
    public function setMediaAttribute(Mage_Catalog_Model_Product $product, string|array $mediaAttribute, string $value): static
    {
        $mediaAttributeCodes = array_keys($product->getMediaAttributes());
        $mediaAttribute = is_array($mediaAttribute)
            ? Mage_Catalog_Helper_Image::mapDeprecatedRoles($mediaAttribute)
            : Mage_Catalog_Helper_Image::mapDeprecatedAttribute($mediaAttribute);

        if (is_array($mediaAttribute)) {
            foreach ($mediaAttribute as $attribute) {
                if (in_array($attribute, $mediaAttributeCodes)) {
                    $product->setData($attribute, $value);
                }
            }
        } elseif (in_array($mediaAttribute, $mediaAttributeCodes)) {
            $product->setData($mediaAttribute, $value);
        }

        return $this;
    }

    /**
     * Retrieve resource model
     *
     * @return Mage_Catalog_Model_Resource_Product_Attribute_Backend_Media|object
     */
    protected function _getResource()
    {
        return Mage::getResourceSingleton('catalog/product_attribute_backend_media');
    }

    /**
     * Retrieve media config
     *
     * @return Mage_Catalog_Model_Product_Media_Config
     */
    protected function _getConfig()
    {
        return Mage::getSingleton('catalog/product_media_config');
    }

    protected function _getMount(): \Maho\Storage\Mount
    {
        return Mage::getStorage('media');
    }

    /**
     * Move image from temporary directory to normal
     *
     * @param string $file
     * @return string
     */
    protected function _moveImageFromTmp($file)
    {
        if (strrpos($file, '.tmp') == strlen($file) - 4) {
            $file = substr($file, 0, -4);
        }
        $file = str_replace(DS, '/', $file);
        $tmpPath = \Maho\Io::getPathWithinMount($this->_getMount(), $this->_getConfig()->getBaseTmpMediaStoragePath(), $file);
        if ($tmpPath === null) {
            throw new Exception('Detected malicious path or filename input.');
        }
        // The stored name comes from the file name only, never from the folders in the request
        $destFile = $this->_getUniqueFileName($this->getStoredFileName(basename($tmpPath)), '/');

        $this->_getMount()->move($tmpPath, $this->_getConfig()->getMediaStoragePath($destFile));

        return $destFile;
    }

    /**
     * Return the stored name of the image file $baseName: the dispersion folders, then the corrected file name.
     */
    protected function getStoredFileName(string $baseName): string
    {
        $fileName = Mage_Core_Model_File_Uploader::getCorrectFileName($baseName);
        return str_replace(DS, '/', Mage_Core_Model_File_Uploader::getDispretionPath($fileName)) . '/' . $fileName;
    }

    /**
     * Check whether file to move exists. Getting unique name
     *
     * @param string $file
     * @param string $dirsep
     * @return string
     */
    protected function _getUniqueFileName($file, $dirsep)
    {
        $destFile = dirname($file) . $dirsep
            . Mage_Core_Model_File_Uploader::getNewFileNameOnMount($this->_getMount(), $this->_getConfig()->getMediaStoragePath($file));

        return $destFile;
    }

    /**
     * Copy image and return new filename.
     *
     * @param string $file
     * @return string
     * @throws Mage_Core_Exception
     */
    protected function _copyImage($file)
    {
        $mount = $this->_getMount();
        if (!is_string($file)
            || \Maho\Io::getPathWithinMount($mount, $this->_getConfig()->getBaseMediaStoragePath(), $file) === null
        ) {
            Mage::throwException(Mage::helper('catalog')->__('Detected malicious path or filename input.'));
        }

        try {
            $file = str_replace(DS, '/', $file);
            $destFile = $this->_getUniqueFileName($file, '/');

            if (!$mount->fileExists($this->_getConfig()->getMediaStoragePath($file))) {
                throw new Exception();
            }

            $mount->copy(
                $this->_getConfig()->getMediaStoragePath($file),
                $this->_getConfig()->getMediaStoragePath($destFile),
            );
        } catch (Exception) {
            Mage::throwException(
                Mage::helper('catalog')->__(
                    'Failed to copy file %s. Please, delete media with non-existing images and try again.',
                    $this->_getConfig()->getMediaStoragePath($file),
                ),
            );
        }

        return $destFile;
    }

    /**
     * @param Mage_Catalog_Model_Product $object
     * @return $this
     */
    public function duplicate($object)
    {
        $attrCode = $this->getAttribute()->getAttributeCode();
        $mediaGalleryData = $object->getData($attrCode);

        if (!isset($mediaGalleryData['images']) || !is_array($mediaGalleryData['images'])) {
            return $this;
        }

        $this->_getResource()->duplicate(
            $this,
            $mediaGalleryData['duplicate'] ?? [],
            $object->getOriginalId(),
            (int) $object->getId(),
        );

        return $this;
    }

    /**
     * Get filename which is not duplicated with other files in media temporary and media directories
     *
     * @param String $fileName
     * @param String $dispretionPath
     * @return String
     */
    protected function _getNotDuplicatedFilename($fileName, $dispretionPath)
    {
        $mount = $this->_getMount();
        $fileMediaName = $dispretionPath . '/'
                  . Mage_Core_Model_File_Uploader::getNewFileNameOnMount($mount, $this->_getConfig()->getMediaStoragePath($fileName));
        $fileTmpMediaName = $dispretionPath . '/'
                  . Mage_Core_Model_File_Uploader::getNewFileNameOnMount($mount, $this->_getConfig()->getTmpMediaStoragePath($fileName));

        if ($fileMediaName != $fileTmpMediaName) {
            if ($fileMediaName != $fileName) {
                return $this->_getNotDuplicatedFilename($fileMediaName, $dispretionPath);
            }
            if ($fileTmpMediaName != $fileName) {
                return $this->_getNotDuplicatedFilename($fileTmpMediaName, $dispretionPath);
            }
        }

        return $fileMediaName;
    }
}
