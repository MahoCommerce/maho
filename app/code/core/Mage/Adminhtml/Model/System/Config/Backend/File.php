<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Model_System_Config_Backend_File extends Mage_Core_Model_Config_Data
{
    /**
     * Upload max file size in kilobytes
     *
     * @var int
     */
    protected $_maxFileSize = 0;

    /**
     * Save uploaded file before saving config value
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeSave()
    {
        $value = $this->getValue();
        if (!empty($_FILES['groups']['tmp_name'][$this->getGroupId()]['fields'][$this->getField()]['value'])) {
            $uploadDir = $this->getUploadStoragePath();

            try {
                $file = [];
                $tmpName = $_FILES['groups']['tmp_name'];
                $file['tmp_name'] = $tmpName[$this->getGroupId()]['fields'][$this->getField()]['value'];
                $name = $_FILES['groups']['name'];
                $file['name'] = $name[$this->getGroupId()]['fields'][$this->getField()]['value'];
                $uploader = Mage::getModel('core/file_uploader', $file);
                $uploader->setAllowedExtensions($this->_getAllowedExtensions());
                $uploader->setAllowRenameFiles(true);
                $this->addValidators($uploader);
                $result = $uploader->saveToStorage(Mage::getStorage('media'), $uploadDir);
            } catch (Exception $e) {
                Mage::throwException($e->getMessage());
            }

            $filename = $result['file'] ?? null;
            if ($filename) {
                if ($this->_addWhetherScopeInfo()) {
                    $filename = $this->_prependScopeInfo($filename);
                }
                $this->setValue($filename);
            }
        } else {
            if (is_array($value) && !empty($value['delete'])) {
                // Delete record before it is saved
                $this->delete();
                // Prevent record from being saved, since it was just deleted
                $this->_dataSaveAllowed = false;
            } else {
                $this->unsValue();
            }
        }

        return $this;
    }

    /**
     * Validation callback for checking max file size
     *
     * @param  string $filePath Path to temporary uploaded file
     * @throws Mage_Core_Exception
     */
    public function validateMaxSize($filePath): void
    {
        if ($this->_maxFileSize > 0 && filesize($filePath) > ($this->_maxFileSize * 1024)) {
            throw Mage::exception('Mage_Core', Mage::helper('adminhtml')->__('Uploaded file is larger than %.2f kilobytes allowed by server', $this->_maxFileSize));
        }
    }

    /**
     * Makes a decision about whether to add info about the scope.
     *
     * @return bool
     */
    protected function _addWhetherScopeInfo()
    {
        $fieldConfig = $this->getFieldConfig();
        if (!$fieldConfig instanceof \Maho\Simplexml\Element) {
            return false;
        }
        $el = $fieldConfig->descend('upload_dir');
        return (!empty($el['scope_info']));
    }

    /**
     * The upload directory on the media mount
     *
     * @return string
     * @throw Mage_Core_Exception
     */
    protected function _getUploadDir()
    {
        $fieldConfig = $this->getFieldConfig();
        /** @var \Maho\Simplexml\Element $fieldConfig */
        if (empty($fieldConfig->upload_dir)) {
            Mage::throwException(Mage::helper('catalog')->__('The base directory to upload file is not specified.'));
        }

        $uploadDir = (string) $fieldConfig->upload_dir;

        $el = $fieldConfig->descend('upload_dir');

        /**
         * Add scope info
         */
        if (!empty($el['scope_info'])) {
            $uploadDir = $this->_appendScopeInfo($uploadDir);
        }

        return $uploadDir;
    }

    /**
     * The upload directory on the media mount. A subclass written before 26.11 returns an
     * absolute directory below the media folder, so that form still works.
     */
    private function getUploadStoragePath(): string
    {
        $uploadDir = $this->_getUploadDir();
        if (!\Symfony\Component\Filesystem\Path::isAbsolute($uploadDir)) {
            return $uploadDir;
        }
        $mediaDir = Mage::getBaseDir('media');
        $path = \Maho\Io::getPathWithinDir($mediaDir, $uploadDir)
            ?? Mage::throwException(Mage::helper('adminhtml')->__('The upload directory must be below the media folder.'));
        return \Symfony\Component\Filesystem\Path::makeRelative($path, $mediaDir);
    }

    /**
     * Prepend path with scope info
     *
     * E.g. 'stores/2/path' , 'websites/3/path', 'default/path'
     *
     * @param string $path
     * @return string
     */
    protected function _prependScopeInfo($path)
    {
        $scopeInfo = $this->getScope();
        if ($this->getScope() != 'default') {
            $scopeInfo .= '/' . $this->getScopeId();
        }
        return $scopeInfo . '/' . $path;
    }

    /**
     * Add scope info to path
     *
     * E.g. 'path/stores/2' , 'path/websites/3', 'path/default'
     *
     * @param string $path
     * @return string
     */
    protected function _appendScopeInfo($path)
    {
        $path .= '/' . $this->getScope();
        if ($this->getScope() != 'default') {
            $path .= '/' . $this->getScopeId();
        }
        return $path;
    }

    /**
     * Getter for allowed extensions of uploaded files
     *
     * @return list<string>
     */
    protected function _getAllowedExtensions(): array
    {
        /** @var \Maho\Simplexml\Element $fieldConfig */
        $fieldConfig = $this->getFieldConfig();
        $el = $fieldConfig->descend('upload_dir');
        if (!empty($el['allowed_extensions'])) {
            $allowedExtensions = (string) $el['allowed_extensions'];
            return explode(',', $allowedExtensions);
        }
        return [];
    }

    /**
     * Add validators for uploading
     */
    protected function addValidators(Mage_Core_Model_File_Uploader $uploader): void
    {
        $uploader->addValidateCallback('size', $this, 'validateMaxSize');
    }

    /**
     * Delete physical file after record is deleted
     */
    #[\Override]
    protected function _afterDelete()
    {
        // Get the value from database (not from form which could be an array)
        $value = $this->getOldValue();
        if (empty($value) || !is_string($value)) {
            return parent::_afterDelete();
        }

        // Remove scope prefix if present (e.g., 'default/filename.ico' -> 'filename.ico')
        if ($this->_addWhetherScopeInfo()) {
            $parts = explode('/', $value);
            $filename = array_pop($parts);
        } else {
            $filename = $value;
        }

        try {
            $mount = Mage::getStorage('media');
            $filePath = \Maho\Io::getPathWithinMount($mount, $this->getUploadStoragePath(), $filename);
            if ($filePath !== null && $mount->fileExists($filePath)) {
                $mount->delete($filePath);
            }
        } catch (Exception $e) {
            // Silently fail - file deletion is not critical
            Mage::logException($e);
        }

        return parent::_afterDelete();
    }
}
