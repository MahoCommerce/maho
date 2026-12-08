<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

/**
 * @phpstan-import-type InputValue from Mage_Eav_Model_Attribute_Data_Abstract
 */
class Mage_Eav_Model_Attribute_Data_File extends Mage_Eav_Model_Attribute_Data_Abstract
{
    /**
     * Validator for check not protected extensions
     */
    protected ?Mage_Core_Model_File_Validator_NotProtectedExtension $_validatorNotProtectedExtensions = null;

    /**
     * Extract data from request and return value
     *
     * @return array<int|string, scalar|null>|false
     */
    #[\Override]
    public function extractValue(Mage_Core_Controller_Request_Http $request): array|false
    {
        if ($this->getIsAjaxRequest()) {
            return false;
        }

        $extend = $this->_getRequestValue($request);

        $attrCode  = $this->getAttribute()->getAttributeCode();
        if ($this->_requestScope) {
            $value  = [];
            if (str_contains($this->_requestScope, '/')) {
                $scopes = explode('/', $this->_requestScope);
                $mainScope  = array_shift($scopes);
            } else {
                $mainScope  = $this->_requestScope;
                $scopes     = [];
            }

            if (!empty($_FILES[$mainScope])) {
                foreach ($_FILES[$mainScope] as $fileKey => $scopeData) {
                    foreach ($scopes as $scopeName) {
                        if (isset($scopeData[$scopeName])) {
                            $scopeData = $scopeData[$scopeName];
                        } else {
                            $scopeData[$scopeName] = [];
                        }
                    }

                    if (isset($scopeData[$attrCode])) {
                        $value[$fileKey] = $scopeData[$attrCode];
                    }
                }
            }
        } else {
            if (isset($_FILES[$attrCode])) {
                $value = $_FILES[$attrCode];
            } else {
                $value = [];
            }
        }

        if (!empty($extend['delete'])) {
            $value['delete'] = true;
        }

        return $value;
    }

    /**
     * Validate file by attribute validate rules
     * Return array of errors
     *
     * @param array<int|string, bool|int|string> $value An upload of $_FILES
     * @return list<string>
     */
    protected function _validateByRules(array $value): array
    {
        $label  = $this->getAttribute()->getStoreLabel();
        $rules  = $this->getAttribute()->getValidateRules();
        $extension  = pathinfo($value['name'], PATHINFO_EXTENSION);

        if (!empty($rules['file_extensions'])) {
            $extensions = explode(',', $rules['file_extensions']);
            $extensions = array_map(trim(...), $extensions);
            if (!in_array($extension, $extensions)) {
                return [
                    Mage::helper('eav')->__('"%s" is not a valid file extension.', $label),
                ];
            }
        }

        /**
         * Check protected file extension
         */
        /** @var Mage_Core_Model_File_Validator_NotProtectedExtension $validator */
        $validator = Mage::getSingleton('core/file_validator_notProtectedExtension');
        if (!$validator->isValid($extension)) {
            return $validator->getMessages();
        }

        if (!is_uploaded_file($value['tmp_name'])) {
            return [
                Mage::helper('eav')->__('"%s" is not a valid file.', $label),
            ];
        }

        if (!empty($rules['max_file_size'])) {
            $size = $value['size'];
            if ($rules['max_file_size'] < $size) {
                return [
                    Mage::helper('eav')->__('"%s" exceeds the allowed file size.', $label),
                ];
            }
        }

        return [];
    }

    /**
     * Validate data
     *
     * @param InputValue $value
     * @throws Mage_Core_Exception
     * @return true|list<string>
     */
    #[\Override]
    public function validateValue(array|string|int|float|bool|null $value): true|array
    {
        if ($this->getIsAjaxRequest()) {
            return true;
        }

        $errors     = [];
        $attribute  = $this->getAttribute();
        $label      = $attribute->getStoreLabel();

        $toDelete   = empty($value['delete']) ? false : true;
        $toUpload   = empty($value['tmp_name']) ? false : true;

        if (!$toUpload && !$toDelete && $this->getEntity()->getData($attribute->getAttributeCode())) {
            return true;
        }

        if (!$this->isRequired() && !$toUpload) {
            if ($toDelete) {
                $attribute->setAttributeValidationAsPassed();
            }
            return true;
        }

        if ($this->isRequired() && !$toUpload) {
            $errors[] = Mage::helper('eav')->__('"%s" is a required value.', $label);
        }

        if ($toUpload) {
            $errors = array_merge($errors, $this->_validateByRules($value));
        }

        if (count($errors) == 0) {
            $attribute->setAttributeValidationAsPassed();
            return true;
        }

        return $errors;
    }

    /**
     * Export attribute value to entity model
     *
     * @param InputValue $value
     * @return $this
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function compactValue(array|string|int|float|bool|null $value): static
    {
        if ($this->getIsAjaxRequest()) {
            return $this;
        }

        $attribute = $this->getAttribute();
        if (!$attribute->isAttributeValidationPassed()) {
            return $this;
        }

        $original  = $this->getEntity()->getData($attribute->getAttributeCode());
        $toDelete  = false;
        if ($original) {
            if (!$this->isRequired() && !empty($value['delete'])) {
                $toDelete  = true;
            }
            if (!empty($value['tmp_name'])) {
                $toDelete  = true;
            }
        }

        // A private mount named after the entity type holds its files. Other types keep a folder on media.
        $entityType = $attribute->getEntityType()->getEntityTypeCode();
        [$mount, $path] = \Maho\Storage\MountRegistry::has($entityType)
            ? [Mage::getStorage($entityType), '']
            : [Mage::getStorage('media'), $entityType];

        // unlink entity file
        if ($toDelete) {
            $this->getEntity()->setData($attribute->getAttributeCode(), '');
            $file = \Maho\Io::getPathWithinMount($mount, $path, (string) $original);
            if ($file !== null && $mount->fileExists($file)) {
                $mount->delete($file);
            }
        }

        if (!empty($value['tmp_name'])) {
            try {
                $uploader = new \Maho\File\Uploader($value);
                $uploader->setFilesDispersion(true);
                $uploader->setFilenamesCaseSensitivity(false);
                $uploader->setAllowRenameFiles(true);
                $uploader->saveToStorage($mount, $path, $value['name']);
                $fileName = $uploader->getUploadedFileName();
                $this->getEntity()->setData($attribute->getAttributeCode(), $fileName);
            } catch (Exception $e) {
                Mage::logException($e);
            }
        }

        return $this;
    }

    /**
     * Restore attribute value from SESSION to entity model
     *
     * @param InputValue $value
     * @return $this
     */
    #[\Override]
    public function restoreValue(array|string|int|float|bool|null $value): static
    {
        return $this;
    }

    /**
     * Return formatted attribute value from entity model
     *
     * @return array<int|string, int|string>|string
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function outputValue(string $format = Mage_Eav_Model_Attribute_Data::OUTPUT_FORMAT_TEXT): array|string
    {
        $output = '';
        $value  = $this->getEntity()->getData($this->getAttribute()->getAttributeCode());
        if ($value) {
            switch ($format) {
                case Mage_Eav_Model_Attribute_Data::OUTPUT_FORMAT_JSON:
                    $output = [
                        'value'     => $value,
                        'url_key'   => Mage::helper('core')->urlEncode($value),
                    ];
                    break;
            }
        }

        return $output;
    }
}
