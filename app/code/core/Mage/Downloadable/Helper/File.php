<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Downloadable
 */

/**
 * One file of the file uploader field, with these keys.
 * - file: the name of the file in the temporary or the final directory
 * - status: new for a file that the admin uploaded now, old for a saved file
 * @phpstan-type UploaderFile array{file: ?string, status: ?string}
 */
class Mage_Downloadable_Helper_File extends Mage_Core_Helper_Abstract
{
    #[\Override]
    protected $_moduleName = 'Mage_Downloadable';

    /**
     * Decode $json, the value of a file uploader field. Keep the keys of the entries. In each entry, keep the
     * file name and the status when they are strings, and put null in their place when they are not.
     *
     * @return array<array-key, UploaderFile>
     */
    public function decodeUploaderFiles(?string $json): array
    {
        $decoded = Mage::helper('core')->jsonDecode($json);
        if (!is_array($decoded)) {
            return [];
        }

        $files = [];
        foreach ($decoded as $key => $entry) {
            $name = $entry['file'] ?? null;
            $status = $entry['status'] ?? null;
            $files[$key] = [
                'file' => is_string($name) ? $name : null,
                'status' => is_string($status) ? $status : null,
            ];
        }
        return $files;
    }

    /**
     * Checking file for moving and move it
     *
     * @param string $baseTmpPath Temporary directory on the downloadable mount
     * @param string $basePath Final directory on the downloadable mount
     * @param array<array-key, UploaderFile> $file The files of the file uploader field, as decodeUploaderFiles() returns them. Only the first file counts.
     */
    public function moveFileFromTmp(string $baseTmpPath, string $basePath, array $file): string
    {
        if (isset($file[0])) {
            $fileName = $file[0]['file'];
            if (!is_string($fileName) || \Maho\Io::getPathWithinMount(Mage::getStorage('downloadable'), $basePath, $fileName) === null) {
                Mage::throwException(Mage::helper('downloadable')->__('An error occurred while saving the file(s).'));
            }
            if ($file[0]['status'] == 'new') {
                try {
                    $fileName = $this->_moveFileFromTmp(
                        $baseTmpPath,
                        $basePath,
                        $fileName,
                    );
                } catch (Exception) {
                    Mage::throwException(Mage::helper('downloadable')->__('An error occurred while saving the file(s).'));
                }
            }
            return $fileName;
        }
        return '';
    }

    /**
     * Move file from tmp path to base path, both on the downloadable mount
     *
     * @param string $baseTmpPath
     * @param string $basePath
     * @param string $file
     * @return string
     */
    protected function _moveFileFromTmp($baseTmpPath, $basePath, $file)
    {
        if (strrpos($file, '.tmp') == strlen($file) - 4) {
            $file = substr($file, 0, -4);
        }
        $file = str_replace('\\', '/', $file);
        $mount = Mage::getStorage('downloadable');
        $sourcePath = \Maho\Io::getPathWithinMount($mount, $baseTmpPath, $file);
        $destPath = \Maho\Io::getPathWithinMount($mount, $basePath, $file);
        if ($sourcePath === null || $destPath === null || !$mount->fileExists($sourcePath)) {
            throw new Exception('Detected malicious path or filename input.');
        }

        $destFile = dirname($file) . '/' . Mage_Core_Model_File_Uploader::getNewFileNameOnMount($mount, $destPath);
        $mount->move($sourcePath, \Maho\File\Uploader::joinPath($basePath, $destFile));

        return $destFile;
    }

    /**
     * Mount path of a stored file below $directory on the downloadable mount. Null when the name
     * is empty or leaves $directory.
     */
    public function getStoragePath(string $directory, ?string $file): ?string
    {
        if ($file === null || $file === '') {
            return null;
        }
        return \Maho\Io::getPathWithinMount(Mage::getStorage('downloadable'), $directory, $file);
    }

    /**
     * Size of a stored file below $directory on the downloadable mount. Null when the name is empty,
     * leaves $directory, or names no file.
     */
    public function getStoredFileSize(string $directory, ?string $file): ?int
    {
        $path = $this->getStoragePath($directory, $file);
        if ($path === null) {
            return null;
        }
        try {
            return Mage::getStorage('downloadable')->fileSize($path);
        } catch (\League\Flysystem\FilesystemException) {
            return null;
        }
    }

    /**
     * Return full path to file
     *
     * @param string $path
     * @param string|null $file
     * @return string
     */
    #[\Deprecated(message: 'the file is on the downloadable mount, use getStoragePath()', since: '26.11')]
    public function getFilePath($path, $file)
    {
        if ($file === null || $file === '') {
            return $path . DS;
        }

        $file = $this->_prepareFileForPath($file);
        $contained = \Maho\Io::getPathWithinDir($path, ltrim($file, DS));

        // A name that leaves the base directory yields the bare directory, which is never a file
        return $contained ?? $path . DS;
    }

    /**
     * Replace slashes with directory separator
     *
     * @param string $file
     * @return string
     */
    protected function _prepareFileForPath($file)
    {
        return str_replace('/', DS, $file);
    }

    /**
     * Return file name form file path
     *
     * @param string $pathFile
     * @return string
     */
    public function getFileFromPathFile($pathFile)
    {
        return substr($pathFile, strrpos($this->_prepareFileForPath($pathFile), DS) + 1);
    }

    /**
     * Read the MIME type from the extension of $filePath.
     * Mage_Downloadable_Helper_Download::getContentType() calls this only when
     * mime_content_type() reads no type from the file itself.
     */
    public function getFileType(string $filePath): string
    {
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        return Mage::helper('core')->getMimeTypes([$extension])[0] ?? 'application/octet-stream';
    }
}
