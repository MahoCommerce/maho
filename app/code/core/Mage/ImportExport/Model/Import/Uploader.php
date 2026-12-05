<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ImportExport
 */

class Mage_ImportExport_Model_Import_Uploader extends Mage_Core_Model_File_Uploader
{
    protected string $_tmpDir  = '';
    private string $_destStoragePath = '';
    private bool $_validated = false;
    private bool $_trustedMedia = false;

    /**
     * @var array<string, string>
     */
    protected array $_allowedMimeTypes = [
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'png' => 'image/png',
    ];
    public const string DEFAULT_FILE_TYPE = 'application/octet-stream';

    /**
     * Mage_ImportExport_Model_Import_Uploader constructor.
     * @param string|null $filePath
     */
    public function __construct($filePath = null)
    {
        parent::__construct();
        if (!is_null($filePath)) {
            $this->_setUploadFile($filePath);
        }
    }

    /**
     * Skips the security re-encode of every picture: only for media the operator placed on the server,
     * never for a file that arrived through the admin import form. Call before init().
     */
    public function setTrustedMedia(bool $trusted): self
    {
        $this->_trustedMedia = $trusted;
        return $this;
    }

    /**
     * Initiate uploader default settings
     */
    public function init(): void
    {
        $this->setAllowRenameFiles(true);
        $this->setAllowCreateFolders(true);
        $this->setFilesDispersion(true);
        $this->setAllowedExtensions(array_keys($this->_allowedMimeTypes));
        $this->addValidateCallback(
            'catalog_product_image',
            Mage::helper('catalog/image'),
            'validateUploadFile',
        );
        if (!$this->_trustedMedia) {
            $this->addValidateCallback(
                Mage_Core_Model_File_Validator_Image::NAME,
                Mage::getModel('core/file_validator_image'),
                'validate',
            );
        }
        $this->_uploadType = self::SINGLE_STYLE;
    }

    /**
     * Proceed moving a file from TMP to destination folder
     *
     * @return array<string, string|int>
     * @throws Exception
     */
    public function move(string $fileName): array
    {
        $mount = Mage::getStorage('media');
        $filePath = false;
        $fetched = null;
        $copy = null;
        try {
            if ($this->getTmpDir() === '') {
                // With no local folder the images are below import/ on the media mount, so the file is borrowed as a local copy
                $source = \Maho\Io::getPathWithinMount($mount, 'import', $fileName);
                if ($source !== null && $mount->fileExists($source)) {
                    $fetched = Mage_ImportExport_Model_Import::getWorkingDir() . uniqid('import-', true) . '-' . basename($fileName);
                    $mount->copyToLocalFile($source, $fetched);
                    $filePath = $fetched;
                }
            } else {
                $source = \Maho\Io::getPathWithinDir($this->getTmpDir(), ltrim(str_replace('\\', '/', $fileName), '/'));
                $filePath = $source !== null && is_file($source) ? realpath($source) : false;
            }
            if ($filePath === false) {
                Mage::throwException("File '{$fileName}' was not found in " . ($this->getTmpDir() ?: 'import/ on the media mount'));
            }
            $copy = $filePath;
            if (!$this->_trustedMedia) {
                // The image validator re-samples the file it checks in place, so work on a copy and leave the source untouched
                $copy = Mage_ImportExport_Model_Import::getWorkingDir() . uniqid('upload-', true) . '-' . basename($fileName);
                if (!copy($filePath, $copy)) {
                    Mage::throwException("File '{$fileName}' could not be copied to the working folder");
                }
            }
            $this->_setUploadFile($copy);
            $this->_file['name'] = basename($fileName);
            $this->_validateFile();
            $this->_validated = true;
            // The validator re-samples the copy, so only the validated bytes can match a file stored by an earlier run
            $correctName = strtolower(self::getCorrectFileName($this->_file['name']));
            $existing = str_replace(DS, '/', self::getDispretionPath($correctName)) . '/' . $correctName;
            $destination = self::joinPath($this->getDestStoragePath(), $existing);
            if ($mount->fileExists($destination)
                && md5_file($copy) === $mount->checksum($destination, ['checksum_algo' => 'md5'])
            ) {
                return ['path' => $this->getDestStoragePath(), 'file' => $existing, 'name' => $correctName];
            }
            $result = $this->saveToStorage($mount, $this->getDestStoragePath());
            if (!$result) {
                Mage::throwException("File '{$fileName}' could not be stored");
            }
        } finally {
            $this->_validated = false;
            if ($copy !== null && $copy !== $filePath && is_file($copy)) {
                unlink($copy);
            }
            if ($fetched !== null && is_file($fetched)) {
                unlink($fetched);
            }
        }
        $result['name'] = self::getCorrectFileName($result['name']);
        return $result;
    }

    /**
     * Prepare information about the file for moving
     *
     * @param string $filePath
     */
    protected function _setUploadFile($filePath): void
    {
        if (!is_readable($filePath)) {
            Mage::throwException("File '{$filePath}' was not found or has read restriction.");
        }
        $this->_file = $this->_readFileInfo($filePath);
    }

    /**
     * Reads file info
     *
     * @return array{name: string, type: string, tmp_name: string, error: int, size: int|false}
     */
    protected function _readFileInfo(string $filePath): array
    {
        $fileInfo = pathinfo($filePath);

        return [
            'name' => $fileInfo['basename'],
            'type' => $this->_getMimeTypeByExt($fileInfo['extension']),
            'tmp_name' => $filePath,
            'error' => 0,
            'size' => filesize($filePath),
        ];
    }

    /**
     * Validate uploaded file by type and etc.
     */
    #[\Override]
    protected function _validateFile(): void
    {
        if ($this->_validated) {
            return;
        }
        $filePath = $this->_file['tmp_name'];
        if (is_readable($filePath)) {
            $this->_fileExists = true;
        } else {
            $this->_fileExists = false;
        }

        $fileExtension = pathinfo($filePath, PATHINFO_EXTENSION);
        if (!$this->checkAllowedExtension($fileExtension)) {
            throw new Exception('Disallowed file type.');
        }
        //run validate callbacks
        foreach ($this->_validateCallbacks as $params) {
            if (is_object($params['object']) && method_exists($params['object'], $params['method'])) {
                $params['object']->{$params['method']}($filePath);
            }
        }
    }

    /**
     * Returns file MIME type by extension
     *
     * @param string $ext
     * @return string
     */
    protected function _getMimeTypeByExt($ext)
    {
        if (array_key_exists($ext, $this->_allowedMimeTypes)) {
            return $this->_allowedMimeTypes[$ext];
        }
        return '';
    }

    /**
     * Obtain TMP file path prefix
     *
     * @return string
     */
    public function getTmpDir()
    {
        return $this->_tmpDir;
    }

    /**
     * Set TMP file path prefix
     *
     * @param string $path
     * @return bool
     */
    public function setTmpDir($path)
    {
        if (is_string($path) && is_readable($path)) {
            $this->_tmpDir = $path;
            return true;
        }
        return false;
    }

    /** The destination directory on the media mount. */
    public function getDestStoragePath(): string
    {
        return $this->_destStoragePath;
    }

    public function setDestStoragePath(string $path): self
    {
        $this->_destStoragePath = trim(str_replace('\\', '/', $path), '/');
        return $this;
    }

    /** The source is a file the operator placed on the server, so it is copied and never removed. */
    #[\Override]
    protected function _storeFile(\Maho\Storage\Mount $mount, string $path): bool
    {
        $sourceFile = realpath($this->_file['tmp_name']);
        if ($sourceFile === false) {
            return false;
        }
        $mount->copyFromLocalFile($sourceFile, $path);

        return true;
    }
}
