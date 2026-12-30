<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * FileInfo is the stored value of a file option, which this class writes and reads back from the quote, the order
 * or the buy request. getFormattedOptionValue() adds the url. A value that an extension stored can hold other keys.
 *
 * @phpstan-import-type OptionInfo from Mage_Catalog_Model_Product_Option_Type_Default
 * The parameters of the download URL of a file option, by name (id, key).
 * @phpstan-type UrlParams array<string, string|int|bool>
 * The stored value of a file option.
 * - quote_path, order_path: the path of the file for the quote and for the order, relative to the Maho root
 * - fullpath: the absolute path of the file
 * - secret_key: the key that the download URL must hold
 * - url: the route and the parameters of the download URL
 * @phpstan-type FileInfo array{type?: string, title?: string, quote_path?: string, order_path?: string, fullpath?: string, size?: int, width?: int, height?: int, secret_key?: string, url?: array{route: string, params: UrlParams}, ...<string, string|int|float|bool|null>}
 */
class Mage_Catalog_Model_Product_Option_Type_File extends Mage_Catalog_Model_Product_Option_Type_Default
{
    /**
     * MIME types that indicate executable/script content, always rejected for file uploads
     */
    protected const array DANGEROUS_MIME_TYPES = [
        'text/x-php', 'application/x-php', 'application/x-httpd-php',
        'text/x-python', 'text/x-perl', 'text/x-shellscript',
        'application/x-executable', 'application/x-msdos-program',
        'application/x-msdownload', 'application/x-dosexec',
        'application/java-archive', 'application/x-java-applet',
    ];

    /**
     * Extensions of files that a browser shows as an active document in the store origin.
     * An option with no list of allowed extensions refuses them.
     */
    public const array ACTIVE_CONTENT_EXTENSIONS = ['htm', 'html', 'svg', 'svgz', 'xhtml', 'xht', 'xml', 'xsl', 'xslt'];

    /**
     * MIME types of active documents. An option with no list of allowed extensions refuses them.
     */
    protected const array ACTIVE_CONTENT_MIME_TYPES = ['text/html', 'image/svg+xml', 'application/xhtml+xml'];

    /**
     * Url for custom option download controller
     */
    protected string $_customOptionDownloadUrl = 'sales/download/downloadCustomOption';

    #[\Override]
    public function isCustomizedView(): bool
    {
        return true;
    }

    /**
     * Return option html
     *
     * @param OptionInfo $optionInfo
     * @return string|list<string>
     */
    #[\Override]
    public function getCustomizedView(array $optionInfo): string|array
    {
        if (isset($optionInfo['option_value'])) {
            try {
                return $this->_getOptionHtml($optionInfo['option_value']);
            } catch (Exception) {
                return $optionInfo['value'];
            }
        }
        return $optionInfo['value'];
    }

    /**
     * Returns additional params for processing options
     */
    protected function _getProcessingParams(): \Maho\DataObject
    {
        $buyRequest = $this->getRequest();
        $params = $buyRequest->getData('_processing_params');
        /*
         * Notice check for params to be \Maho\DataObject - by using object we protect from
         * params being forged and contain data from user frontend input
         */
        if ($params instanceof \Maho\DataObject) {
            return $params;
        }
        return new \Maho\DataObject();
    }

    /**
     * Returns file info array if we need to get file from already existing file.
     * Or returns null, if we need to get file from uploaded array.
     *
     * @return FileInfo|null
     * @throws Mage_Core_Exception
     */
    protected function _getCurrentConfigFileInfo(): ?array
    {
        $option = $this->getOption();
        $optionId = $option->getId();
        $processingParams = $this->_getProcessingParams();
        $buyRequest = $this->getRequest();

        // Check maybe restore file from config requested
        $optionActionKey = 'options_' . $optionId . '_file_action';
        if ($buyRequest->getData($optionActionKey) === 'save_old') {
            $fileInfo = [];
            $currentConfig = $processingParams->getCurrentConfig();
            if ($currentConfig) {
                $fileInfo = $currentConfig->getData('options/' . $optionId);
            }
            return is_array($fileInfo) ? $fileInfo : [];
        }
        return null;
    }

    /**
     * @param array<int|string, mixed> $values
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function validateUserValue(array $values): static
    {
        Mage::getSingleton('checkout/session')->setUseNotice(false);

        $this->setIsValid();
        $option = $this->getOption();

        /*
         * Check whether we receive uploaded file or restore file by: reorder/edit configuration or
         * previous configuration with no newly uploaded file
         */

        $fileInfo = $this->_getCurrentConfigFileInfo();

        if ($fileInfo !== null) {
            $this->setUserValue($this->_validateFile($fileInfo) ? $fileInfo : null);
            return $this;
        }

        // Check for API file upload, validated outside try/catch so security errors propagate
        $buyRequest = $this->getRequest();
        $apiFileData = $buyRequest->getData('options_files/' . $option->getId());
        if (is_array($apiFileData) && !empty($apiFileData['base64_encoded_data'])) {
            if ($option->getType() !== Mage_Catalog_Model_Product_Option::OPTION_TYPE_FILE) {
                Mage::throwException(Mage::helper('catalog')->__('File upload is only allowed for file-type options.'));
            }
            $this->_validateApiFileData([
                'name' => is_string($apiFileData['name'] ?? null) ? $apiFileData['name'] : '',
                'base64_encoded_data' => is_string($apiFileData['base64_encoded_data']) ? $apiFileData['base64_encoded_data'] : '',
            ]);
            return $this;
        }

        // Process new uploaded file ($_FILES)
        try {
            $this->_validateUploadedFile();
        } catch (Exception $e) {
            if ($this->getSkipCheckRequiredOption()) {
                $this->setUserValue(null);
                return $this;
            }
            Mage::throwException($e->getMessage());
        }
        return $this;
    }

    /**
     * @throws Mage_Core_Exception
     */
    protected function _validateUploadedFile(): static
    {
        $option = $this->getOption();
        $processingParams = $this->_getProcessingParams();
        $file = $processingParams->getFilesPrefix() . 'options_' . $option->getId() . '_file';

        // Check for PHP file upload errors
        if (isset($_FILES[$file]) && $_FILES[$file]['error'] !== UPLOAD_ERR_OK) {
            $this->setIsValid(false);

            match ($_FILES[$file]['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => Mage::throwException(
                    Mage::helper('catalog')->__('The file you uploaded is larger than %s Megabytes allowed by server', $this->_bytesToMbytes($this->_getUploadMaxFilesize())),
                ),
                UPLOAD_ERR_PARTIAL => Mage::throwException(
                    Mage::helper('catalog')->__('The file was only partially uploaded. Please try again.'),
                ),
                UPLOAD_ERR_NO_FILE => $option->getIsRequire() ? Mage::throwException(
                    Mage::helper('catalog')->__('Please select a file for the required option "%s".', $option->getTitle()),
                ) : null,
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => Mage::throwException(
                    Mage::helper('catalog')->__('File upload failed. Please contact the store administrator.'),
                ),
                default => Mage::throwException(
                    Mage::helper('catalog')->__('File upload failed with error code: %s', $_FILES[$file]['error']),
                ),
            };
        }

        // Check if file was uploaded
        $fileUploaded = isset($_FILES[$file]) && isset($_FILES[$file]['tmp_name']) && !empty($_FILES[$file]['tmp_name']);

        if (!$option->getIsRequire() && !$fileUploaded) {
            $this->setUserValue(null);
            return $this;
        }

        if ($option->getIsRequire() && !$fileUploaded) {
            switch ($this->getProcessMode()) {
                case Mage_Catalog_Model_Product_Type_Abstract::PROCESS_MODE_FULL:
                    Mage::throwException(Mage::helper('catalog')->__('Please specify the product required option "%s".', $option->getTitle()));
                    // exception thrown, no break
                    // no break
                default:
                    $this->setUserValue(null);
                    break;
            }
            return $this;
        }

        /**
         * Initialize uploader and validate
         */
        try {
            $uploader = new Mage_Core_Model_File_Uploader($file);

            // Get file info from $_FILES
            $fileInfo = $_FILES[$file];
            $fileInfo['title'] = $fileInfo['name'];
            $fileExtension = strtolower(pathinfo($fileInfo['name'], PATHINFO_EXTENSION));

            // File extension validation
            $_allowed = $this->_parseExtensionsString($option->getFileExtension());
            $_forbidden = $this->getUploadForbiddenExtensions($_allowed);

            // ALWAYS check forbidden list first (security)
            if (in_array($fileExtension, $_forbidden, true)) {
                Mage::throwException(
                    Mage::helper('catalog')->__('The following file extensions are not allowed for security reasons: %s', $fileExtension),
                );
            }

            if ($_allowed !== null) {
                // Validate the uploaded file extension against allowed list
                if (!in_array($fileExtension, $_allowed, true)) {
                    Mage::throwException(
                        Mage::helper('catalog')->__('The following file extensions are not allowed for security reasons: %s', $fileExtension),
                    );
                }

                $uploader->setAllowedExtensions($_allowed);
            }

            // Disable file renaming and file dispersion - we handle the file name ourselves
            $uploader->setAllowRenameFiles(false);
            $uploader->setFilesDispersion(false);

            // Prepare file path
            $this->_initFilesystem();

            $fileName = Mage_Core_Model_File_Uploader::getCorrectFileName($fileInfo['name']);
            $dispersion = str_replace(DS, '/', Mage_Core_Model_File_Uploader::getDispretionPath($fileName));

            $filePath = $dispersion;
            $fileHash = md5(file_get_contents($fileInfo['tmp_name']));
            $filePath .= '/' . $fileHash . '.' . $fileExtension;
            $fileFullPath = $this->getQuoteTargetDir() . $filePath;

            // Queue the file for saving after product is added to cart
            $this->getProduct()->getTypeInstance(true)->addFileQueue([
                'operation' => 'receive_uploaded_file',
                'src_name'  => $file,
                'dst_name'  => $this->getQuoteTargetStoragePath() . $filePath,
                'uploader'  => $uploader,
                'option'    => $this,
            ]);

            $_width = 0;
            $_height = 0;
            if (is_readable($fileInfo['tmp_name'])) {
                $_imageSize = @\Maho\Io::getImageSize($fileInfo['tmp_name']);
                if ($_imageSize) {
                    $_width = $_imageSize[0];
                    $_height = $_imageSize[1];

                    // Validate image dimensions if limits are set
                    if ($option->getImageSizeX() > 0 && $_width > $option->getImageSizeX()) {
                        Mage::throwException(
                            Mage::helper('catalog')->__("Maximum allowed image size for '%s' is %sx%s px.", $option->getTitle(), $option->getImageSizeX(), $option->getImageSizeY()),
                        );
                    }
                    if ($option->getImageSizeY() > 0 && $_height > $option->getImageSizeY()) {
                        Mage::throwException(
                            Mage::helper('catalog')->__("Maximum allowed image size for '%s' is %sx%s px.", $option->getTitle(), $option->getImageSizeX(), $option->getImageSizeY()),
                        );
                    }
                }
            }

            $this->setUserValue([
                'type'          => $fileInfo['type'],
                'title'         => $fileInfo['name'],
                'quote_path'    => $this->getQuoteTargetDir(true) . $filePath,
                'order_path'    => $this->getOrderTargetDir(true) . $filePath,
                'fullpath'      => $fileFullPath,
                'size'          => $fileInfo['size'],
                'width'         => $_width,
                'height'        => $_height,
                'secret_key'    => substr($fileHash, 0, 20),
            ]);
        } catch (Exception $e) {
            $this->setIsValid(false);
            Mage::throwException($e->getMessage());
        }

        return $this;
    }

    /**
     * @param FileInfo $optionValue
     * @throws Mage_Core_Exception
     */
    protected function _validateFile(array $optionValue): bool
    {
        $option = $this->getOption();
        /**
         * @see Mage_Catalog_Model_Product_Option_Type_File::_validateUploadFile()
         *              There setUserValue() sets correct fileFullPath only for
         *              quote_path. So we must form both full paths manually and
         *              check them.
         */
        $mount = Mage::getStorage('custom_options');
        $checkPaths = [];
        if (isset($optionValue['quote_path'])) {
            $checkPaths[] = $this->resolveStoragePath($optionValue, 'quote_path');
        }
        if (isset($optionValue['order_path']) && !$this->getUseQuotePath()) {
            $checkPaths[] = $this->resolveStoragePath($optionValue, 'order_path');
        }
        $fileFullPath = array_find($checkPaths, fn(?string $path): bool => $path !== null && $mount->fileExists($path));

        if ($fileFullPath === null) {
            return false;
        }

        $errors = [];

        // File extension validation - check this FIRST before trying to read the file
        $_allowed = $this->_parseExtensionsString($option->getFileExtension());
        $_forbidden = $this->getUploadForbiddenExtensions($_allowed);
        $extension = strtolower(pathinfo($fileFullPath, PATHINFO_EXTENSION));

        if (in_array($extension, $_forbidden, true)) {
            $errors[] = sprintf('The file extension "%s" is not allowed for security reasons.', $extension);
        } elseif ($_allowed !== null && !in_array($extension, $_allowed, true)) {
            $errors[] = sprintf('The file extension "%s" is not allowed.', $extension);
        }

        // If extension is invalid, don't proceed with further validations
        if (count($errors) > 0) {
            $this->setIsValid(false);
            Mage::throwException(implode("\n", $errors));
        }

        // Image size validation - only proceed if extension is valid
        $_dimentions = [];
        if ($option->getImageSizeX() > 0) {
            $_dimentions['maxwidth'] = $option->getImageSizeX();
        }
        if ($option->getImageSizeY() > 0) {
            $_dimentions['maxheight'] = $option->getImageSizeY();
        }
        $contents = $mount->read($fileFullPath);
        if (count($_dimentions) > 0) {
            $imageInfo = @getimagesizefromstring($contents);
            if ($imageInfo === false) {
                return false;
            }
            [$width, $height] = $imageInfo;
            if (isset($_dimentions['maxwidth']) && $width > $_dimentions['maxwidth']) {
                $errors[] = sprintf('The image width (%d px) is too big (max %d px allowed).', $width, $_dimentions['maxwidth']);
            }
            if (isset($_dimentions['maxheight']) && $height > $_dimentions['maxheight']) {
                $errors[] = sprintf('The image height (%d px) is too big (max %d px allowed).', $height, $_dimentions['maxheight']);
            }
        }

        // Maximum filesize validation
        $maxSize = $this->_getUploadMaxFilesize();
        $fileSize = strlen($contents);
        if ($fileSize > $maxSize) {
            $errors[] = sprintf('The file is too big (%d bytes). Allowed maximum size is %d bytes.', $fileSize, $maxSize);
        }

        if (count($errors) === 0) {
            return isset($optionValue['secret_key'])
                && substr(md5($contents), 0, 20) == $optionValue['secret_key'];
        }

        $this->setIsValid(false);
        Mage::throwException(Mage::helper('catalog')->__('Please specify the product required option(s)'));
    }

    /**
     * Prepare option value for cart
     *
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function prepareForCart(): ?string
    {
        $option = $this->getOption();
        $optionId = $option->getId();
        $buyRequest = $this->getRequest();

        // Prepare value and fill buyRequest with option
        $requestOptions = $buyRequest->getOptions();
        if ($this->getIsValid() && $this->getUserValue() !== null) {
            $value = $this->getUserValue();

            // Save option in request, because we have no $_FILES['options']
            $requestOptions[$this->getOption()->getId()] = $value;
            $result = Mage::helper('core')->jsonEncode($value);
            try {
                Mage::helper('core')->jsonDecode($result);
            } catch (Exception) {
                Mage::throwException(Mage::helper('catalog')->__('File options format is not valid.'));
            }
        } else {
            /*
             * Clear option info from request, so it won't be stored in our db upon
             * unsuccessful validation. Otherwise some bad file data can happen in buyRequest
             * and be used later in reorders and reconfigurations.
             */
            if (is_array($requestOptions)) {
                unset($requestOptions[$this->getOption()->getId()]);
            }
            $result = null;
        }
        $buyRequest->setOptions($requestOptions);

        // Clear action key from buy request - we won't need it anymore
        $optionActionKey = 'options_' . $optionId . '_file_action';
        $buyRequest->unsetData($optionActionKey);

        return $result;
    }

    /**
     * Return formatted option value for quote option
     *
     * @param string|null $optionValue Prepared for cart option value
     */
    #[\Override]
    public function getFormattedOptionValue(?string $optionValue): ?string
    {
        if ($this->_formattedOptionValue === null) {
            try {
                $value = Mage::helper('core/unserializeArray')->unserialize($optionValue);

                $customOptionUrlParams = $this->getCustomOptionUrlParams() ?: [
                    'id'  => $this->getConfigurationItemOption()->getId(),
                    'key' => $value['secret_key'],
                ];

                $value['url'] = ['route' => $this->_customOptionDownloadUrl, 'params' => $customOptionUrlParams];

                $this->_formattedOptionValue = $this->_getOptionHtml($value);
                $this->getConfigurationItemOption()->setValue(Mage::helper('core')->jsonEncode($value));
                return $this->_formattedOptionValue;
            } catch (Exception) {
                return $optionValue;
            }
        }
        return $this->_formattedOptionValue;
    }

    /**
     * Format File option html
     *
     * @param string|FileInfo $optionValue Serialized string of option data or its data array
     * @throws Mage_Core_Exception
     */
    protected function _getOptionHtml(string|array $optionValue): string
    {
        $value = $this->_unserializeValue($optionValue);
        try {
            if (isset($value['width']) && isset($value['height'])
                && $value['width'] > 0 && $value['height'] > 0
            ) {
                $sizes = $value['width'] . ' x ' . $value['height'] . ' ' . Mage::helper('catalog')->__('px.');
            } else {
                $sizes = '';
            }

            $urlRoute = empty($value['url']['route']) ? '' : $value['url']['route'];
            $urlParams = empty($value['url']['params']) ? [] : $value['url']['params'];
            $title = empty($value['title']) ? '' : $value['title'];

            return sprintf(
                '<a href="%s" target="_blank">%s</a> %s',
                $this->_getOptionDownloadUrl($urlRoute, $urlParams),
                Mage::helper('core')->escapeHtml($title),
                $sizes,
            );
        } catch (Exception) {
            Mage::throwException(Mage::helper('catalog')->__('File options format is not valid.'));
        }
    }

    /**
     * Create a value from a storable representation
     *
     * @param string|FileInfo $value
     * @return FileInfo
     */
    protected function _unserializeValue(string|array $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if ($value !== '') {
            $value = Mage::helper('core/unserializeArray')->unserialize($value);
            return is_array($value) ? $value : [];
        }
        return [];
    }

    /**
     * @param string|null $optionValue Prepared for cart option value
     */
    #[\Override]
    public function getPrintableOptionValue(?string $optionValue): string
    {
        $value = $this->getFormattedOptionValue($optionValue);
        return $value === null ? '' : strip_tags($value);
    }

    /**
     * Return formatted option value ready to edit, ready to parse
     *
     * @param string|null $optionValue Prepared for cart option value
     */
    #[\Override]
    public function getEditableOptionValue(?string $optionValue): string
    {
        try {
            $value = Mage::helper('core/unserializeArray')->unserialize($optionValue);
            return sprintf(
                '%s [%d]',
                Mage::helper('core')->escapeHtml($value['title']),
                $this->getConfigurationItemOption()->getId(),
            );
        } catch (Exception) {
            return $optionValue;
        }
    }

    /**
     * Parse user input value and return cart prepared value
     *
     * @param array<int|string, int> $productOptionValues
     */
    #[\Override]
    public function parseOptionValue(string $optionValue, array $productOptionValues): ?string
    {
        // search quote item option Id in option value
        if (preg_match('/\[([0-9]+)\]/', $optionValue, $matches)) {
            $confItemOptionId = $matches[1];
            $option = Mage::getModel('sales/quote_item_option')->load($confItemOptionId);
            try {
                return $option->getValue();
            } catch (Exception) {
                return null;
            }
        } else {
            return null;
        }
    }

    /**
     * Prepare option value for info buy request
     *
     * @return array<mixed>|null
     */
    #[\Override]
    public function prepareOptionValueForRequest(?string $optionValue): ?array
    {
        try {
            $value = Mage::helper('core/unserializeArray')->unserialize($optionValue);
            return is_array($value) ? $value : null;
        } catch (Exception) {
            return null;
        }
    }

    /**
     * Quote item to order item copy process
     */
    public function copyQuoteToOrder(): static
    {
        $quoteOption = $this->getConfigurationItemOption();
        try {
            $value = Mage::helper('core/unserializeArray')->unserialize($quoteOption->getValue());
            if (is_array($value)) {
                $this->copyQuoteFileToOrder($value);
            }
        } catch (Exception $e) {
            Mage::logException($e);
        }
        return $this;
    }

    /**
     * Copies the quote copy of a stored option file to its order path, unless the order copy exists
     *
     * @param array<string, mixed> $value Unserialized option value
     */
    public function copyQuoteFileToOrder(array $value): void
    {
        $quotePath = $this->resolveStoragePath($value, 'quote_path');
        if ($quotePath === null || $this->resolveStoragePath($value, 'order_path') === null) {
            return;
        }
        // Only an upload checks a file name, so the order copy keeps the name of the quote copy
        $orderPath = $this->getOrderTargetStoragePath() . substr($quotePath, strlen($this->getQuoteTargetStoragePath()));
        $mount = Mage::getStorage('custom_options');
        if (!$mount->fileExists($orderPath) && $mount->fileExists($quotePath)) {
            $mount->copy($quotePath, $orderPath);
        }
    }

    /**
     * Mount path of a stored option file, or null when the stored value leaves its target directory
     *
     * The stored value is relative to the Maho base directory, as getQuoteTargetDir(true) writes
     * it. Only its part below the target directory names the file on the custom_options mount.
     *
     * @param array<string, mixed> $value Unserialized option value
     */
    public function resolveStoragePath(array $value, string $key): ?string
    {
        if (!isset($value[$key]) || !is_string($value[$key]) || $value[$key] === '') {
            return null;
        }
        $isOrder = $key === 'order_path';
        $targetDir = trim(str_replace('\\', '/', $isOrder ? $this->getOrderTargetDir(true) : $this->getQuoteTargetDir(true)), '/');
        $stored = trim(str_replace('\\', '/', $value[$key]), '/');
        if (!str_starts_with($stored, $targetDir . '/')) {
            return null;
        }

        return \Maho\Io::getPathWithinMount(
            Mage::getStorage('custom_options'),
            $isOrder ? $this->getOrderTargetStoragePath() : $this->getQuoteTargetStoragePath(),
            substr($stored, strlen($targetDir) + 1),
        );
    }

    /**
     * Opens a stored option file on the custom_options mount for a download response, or null when
     * neither the order copy nor the quote copy exists.
     *
     * @param array<string, mixed> $value Unserialized option value
     * @return array{stream: resource, size: int|null}|null
     */
    public function openStoredFile(array $value): ?array
    {
        $mount = Mage::getStorage('custom_options');
        foreach (['order_path', 'quote_path'] as $key) {
            $path = $this->resolveStoragePath($value, $key);
            if ($path === null || !$mount->fileExists($path)) {
                continue;
            }
            try {
                $size = $mount->fileSize($path);
            } catch (\League\Flysystem\FilesystemException) {
                $size = null;
            }

            return ['stream' => $mount->readStream($path), 'size' => $size];
        }

        return null;
    }

    /**
     * Deletes the quote copy of a stored option file, if the stored value names one.
     *
     * @param array<string, mixed> $value Unserialized option value
     */
    public function deleteQuoteFile(array $value): void
    {
        $path = $this->resolveStoragePath($value, 'quote_path');
        if ($path === null) {
            return;
        }
        $mount = Mage::getStorage('custom_options');
        if ($mount->fileExists($path)) {
            $mount->delete($path);
        }
    }

    /**
     * Absolute path of a stored option file, or null when the stored value leaves its target directory
     *
     * The stored value is relative to the Maho base directory. A 'quote_path' must stay inside the
     * quote target directory and an 'order_path' inside the order target directory.
     *
     * @param array<string, mixed> $value Unserialized option value
     */
    #[\Deprecated(message: 'the file is on the custom_options mount, use resolveStoragePath()', since: '26.11')]
    public function resolveStoredPath(array $value, string $key): ?string
    {
        if (!isset($value[$key]) || !is_string($value[$key]) || $value[$key] === '') {
            return null;
        }
        $targetDir = $key === 'order_path' ? $this->getOrderTargetDir() : $this->getQuoteTargetDir();
        return \Maho\Io::getPathWithinDir($targetDir, Mage::getBaseDir() . DS . ltrim($value[$key], '\\/'));
    }

    /**
     * Main Destination directory
     *
     * @param bool $relative If true - returns relative path to the webroot
     */
    public function getTargetDir(bool $relative = false): string
    {
        $fullPath = Mage::getBaseDir('media') . DS . 'custom_options';
        return $relative ? str_replace(Mage::getBaseDir(), '', $fullPath) : $fullPath;
    }

    /** Directory of quote item files on the custom_options mount. */
    public function getQuoteTargetStoragePath(): string
    {
        return 'quote';
    }

    /** Directory of order item files on the custom_options mount. */
    public function getOrderTargetStoragePath(): string
    {
        return 'order';
    }

    /**
     * Quote items destination directory
     *
     * @param bool $relative If true - returns relative path to the webroot
     */
    public function getQuoteTargetDir(bool $relative = false): string
    {
        return $this->getTargetDir($relative) . DS . 'quote';
    }

    /**
     * Order items destination directory
     *
     * @param bool $relative If true - returns relative path to the webroot
     */
    public function getOrderTargetDir(bool $relative = false): string
    {
        return $this->getTargetDir($relative) . DS . 'order';
    }

    /**
     * Set url to custom option download controller
     */
    public function setCustomOptionDownloadUrl(string $url): static
    {
        $this->_customOptionDownloadUrl = $url;
        return $this;
    }

    /**
     * Directory structure initializing
     * @throws Mage_Core_Exception
     */
    protected function _initFilesystem(): void
    {
        $mount = Mage::getStorage('custom_options');

        // Deny web access to the local folder. A bucket uses its own visibility.
        if ($mount->isLocal() && !$mount->fileExists('.htaccess')) {
            $mount->write('.htaccess', "Require all denied\n");
        }
    }

    /**
     * Return URL for option file download
     *
     * @param UrlParams $params
     * @throws Mage_Core_Model_Store_Exception
     */
    protected function _getOptionDownloadUrl(string $route, array $params): string
    {
        if (empty($params['_store']) && Mage::app()->getStore()->isAdmin()) {
            $order = Mage::registry('current_order');
            if (is_object($order)) {
                $params['_store'] = Mage::app()->getStore($order->getStoreId())->getCode();
            } else {
                $params['_store'] = Mage::app()->getDefaultStoreView()->getCode();
            }
        }
        return Mage::getUrl($route, $params);
    }

    /**
     * Parse file extensions string with various separators
     *
     * @param string|null $extensions String to parse
     * @return list<string>|null
     */
    protected function _parseExtensionsString(?string $extensions): ?array
    {
        preg_match_all('/[a-z0-9]+/si', strtolower((string) $extensions), $matches);
        if (count($matches[0]) > 0) {
            return $matches[0];
        }
        return null;
    }

    /**
     * Return the extensions that an upload to this option refuses.
     *
     * The protected extensions and catalog/custom_options/forbidden_extensions always apply.
     * ACTIVE_CONTENT_EXTENSIONS apply only when $allowed is null. An option that lists one of them keeps it,
     * unless the protected or the forbidden extensions also hold it, as the default protected extensions hold htm and html.
     *
     * @param list<string>|null $allowed The allowed extensions of the option, or null when the option has no list
     * @return list<string>
     */
    public function getUploadForbiddenExtensions(?array $allowed): array
    {
        return array_values(array_unique(array_merge(
            Mage::helper('core')->getProtectedFileExtensions(),
            $this->_parseExtensionsString(Mage::getStoreConfig('catalog/custom_options/forbidden_extensions')) ?? [],
            $allowed === null ? self::ACTIVE_CONTENT_EXTENSIONS : [],
        )));
    }

    /**
     * Max upload filesize in bytes
     */
    protected function _getUploadMaxFilesize(): int
    {
        return min($this->_getBytesIniValue('upload_max_filesize'), $this->_getBytesIniValue('post_max_size'));
    }

    /**
     * Return php.ini setting value in bytes
     *
     * @param string $option php.ini Var name
     * @return int Setting value
     */
    protected function _getBytesIniValue(string $option): int
    {
        $_bytes = @ini_get($option);

        return ini_parse_quantity($_bytes);
    }


    /**
     * Validate file data submitted via API (base64-encoded)
     *
     * Security checks per CVE-2025-54263 (PolyShell) defense:
     * 1. Option type must be 'file' in DB (verified by caller)
     * 2. Base64 decode with strict mode
     * 3. Forbidden extensions checked FIRST
     * 4. Allowed extensions check
     * 5. finfo_buffer() content-type validation (polyshell defense)
     * 6. Image content verification via getimagesizefromstring()
     * 7. File size check
     * 8. Temp file in var/api/option_files/ (non-web-executable)
     * 9. Image dimension validation
     * 10. Move to final destination
     *
     * @param array{name: string, base64_encoded_data: string} $fileData The file of the request
     * @throws Mage_Core_Exception
     */
    protected function _validateApiFileData(array $fileData): static
    {
        $option = $this->getOption();
        $fileName = $fileData['name'];

        if (empty($fileName) || empty($fileData['base64_encoded_data'])) {
            Mage::throwException(Mage::helper('catalog')->__('File name and base64 data are required.'));
        }

        // 2. Pre-check base64 string length before decoding (DoS defense)
        // base64 expands ~33%, so max decoded size * 1.34 gives max encoded length
        $maxEncodedLength = (int) ($this->_getUploadMaxFilesize() * 1.34);
        if (strlen($fileData['base64_encoded_data']) > $maxEncodedLength) {
            Mage::throwException(
                Mage::helper('catalog')->__('The file you uploaded is larger than %s Megabytes allowed by server', $this->_bytesToMbytes($this->_getUploadMaxFilesize())),
            );
        }

        // Decode base64 with strict mode
        $decodedData = base64_decode($fileData['base64_encoded_data'], true);
        if ($decodedData === false) {
            Mage::throwException(Mage::helper('catalog')->__('Invalid base64-encoded file data.'));
        }

        $safeFileName = Mage_Core_Model_File_Uploader::getCorrectFileName($fileName);
        $fileExtension = strtolower(pathinfo($safeFileName, PATHINFO_EXTENSION));

        // Reject files without extensions
        if (empty($fileExtension)) {
            Mage::throwException(Mage::helper('catalog')->__('Files without extensions are not allowed.'));
        }

        // 3. Forbidden extensions FIRST (security)
        $_allowed = $this->_parseExtensionsString($option->getFileExtension());
        $_forbidden = $this->getUploadForbiddenExtensions($_allowed);
        if (in_array($fileExtension, $_forbidden, true)) {
            Mage::throwException(
                Mage::helper('catalog')->__('The following file extensions are not allowed for security reasons: %s', $fileExtension),
            );
        }

        // 4. Allowed extensions check
        if ($_allowed !== null) {
            if (!in_array($fileExtension, $_allowed, true)) {
                Mage::throwException(
                    Mage::helper('catalog')->__('The following file extensions are not allowed for security reasons: %s', $fileExtension),
                );
            }
        }

        // 5. finfo_buffer() content validation, polyshell defense (CVE-2025-54263)
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->buffer($decodedData);

        if (in_array($detectedMime, self::DANGEROUS_MIME_TYPES, true)
            || ($_allowed === null && in_array($detectedMime, self::ACTIVE_CONTENT_MIME_TYPES, true))
        ) {
            Mage::throwException(
                Mage::helper('catalog')->__('The file content type "%s" is not allowed for security reasons.', $detectedMime),
            );
        }

        // 6. For images: verify actual image content and re-render to strip embedded payloads
        $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'tiff', 'tif'];
        $imageInfo = null;
        if (in_array($fileExtension, $imageExtensions)) {
            $imageInfo = getimagesizefromstring($decodedData);
            if ($imageInfo === false) {
                Mage::throwException(
                    Mage::helper('catalog')->__('The file claims to be an image but does not contain valid image data.'),
                );
            }
            // The vips driver reads a TIFF and writes a JPEG, so a TIFF file is not encoded again
            $isTiff = in_array($imageInfo[2], [IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM], true);
            if (!$isTiff || !in_array($fileExtension, ['tif', 'tiff'], true)) {
                // Encode the image again to remove embedded malicious payloads (polyglot defense)
                try {
                    // One frame only: the frames of a small GIF can use all the memory of the request
                    $encoded = (string) Maho::getImageManager(['decodeAnimation' => false])
                        ->decodeBinary($decodedData)
                        ->encodeUsingFileExtension(in_array($fileExtension, ['png', 'gif', 'webp', 'bmp'], true) ? $fileExtension : 'jpg', quality: 90);
                } catch (\Intervention\Image\Exceptions\ImageException) {
                    $encoded = '';
                }
                if ($encoded !== '') {
                    $decodedData = $encoded;
                    // The encode can change the file type, for example a JPEG with a .png name
                    $detectedMime = (string) $finfo->buffer($encoded);
                } elseif (!$isTiff) {
                    // The GD driver cannot decode a TIFF, so that file stays as it is
                    Mage::throwException(
                        Mage::helper('catalog')->__('The file claims to be an image but does not contain valid image data.'),
                    );
                }
            }
        }

        // 7. File size check
        $fileSize = strlen($decodedData);
        $maxSize = $this->_getUploadMaxFilesize();
        if ($fileSize > $maxSize) {
            Mage::throwException(
                Mage::helper('catalog')->__('The file you uploaded is larger than %s Megabytes allowed by server', $this->_bytesToMbytes($maxSize)),
            );
        }

        // 8. Write temp file to var/api/option_files/ (non-web-executable directory)
        $tmpDir = Mage::getBaseDir('var') . DS . 'api' . DS . 'option_files';
        $io = new \Maho\Io\File();
        if (!is_dir($tmpDir)) {
            $io->mkdir($tmpDir, 0777, true);
        }

        // Cryptographically random temp name, even though $tmpDir is non-web-
        // executable, predictable names invite cross-tenant collisions or
        // race-condition attacks if the dir is ever made reachable.
        $tmpFileName = 'api_opt_' . bin2hex(random_bytes(16)) . '.' . $fileExtension;
        $tmpFilePath = $tmpDir . DS . $tmpFileName;
        if (file_put_contents($tmpFilePath, $decodedData) === false) {
            Mage::throwException(Mage::helper('catalog')->__('Failed to write temporary file.'));
        }

        try {
            // 9. Image dimension validation if limits set
            $_width = 0;
            $_height = 0;
            if ($imageInfo) {
                $_width = $imageInfo[0];
                $_height = $imageInfo[1];

                if ($option->getImageSizeX() > 0 && $_width > $option->getImageSizeX()) {
                    Mage::throwException(
                        Mage::helper('catalog')->__("Maximum allowed image size for '%s' is %sx%s px.", $option->getTitle(), $option->getImageSizeX(), $option->getImageSizeY()),
                    );
                }
                if ($option->getImageSizeY() > 0 && $_height > $option->getImageSizeY()) {
                    Mage::throwException(
                        Mage::helper('catalog')->__("Maximum allowed image size for '%s' is %sx%s px.", $option->getTitle(), $option->getImageSizeX(), $option->getImageSizeY()),
                    );
                }
            }

            // 10. Move to final destination (same path logic as $_FILES path)
            $this->_initFilesystem();

            $dispersion = str_replace(DS, '/', Mage_Core_Model_File_Uploader::getDispretionPath($safeFileName));
            $fileHash = md5($decodedData);
            $filePath = $dispersion . '/' . $fileHash . '.' . $fileExtension;
            $fileFullPath = $this->getQuoteTargetDir() . $filePath;

            try {
                Mage::getStorage('custom_options')->copyFromLocalFile($tmpFilePath, $this->getQuoteTargetStoragePath() . $filePath);
            } catch (\Maho\Storage\StorageException|\League\Flysystem\FilesystemException) {
                Mage::throwException(Mage::helper('catalog')->__('Failed to save uploaded file.'));
            }

            // 11. Set user value with same metadata format as regular uploads
            $this->setUserValue([
                'type'          => $detectedMime,
                'title'         => $fileName,
                'quote_path'    => $this->getQuoteTargetDir(true) . $filePath,
                'order_path'    => $this->getOrderTargetDir(true) . $filePath,
                'fullpath'      => $fileFullPath,
                'size'          => $fileSize,
                'width'         => $_width,
                'height'        => $_height,
                'secret_key'    => substr($fileHash, 0, 20),
            ]);
        } finally {
            // 12. Cleanup temp file
            if (file_exists($tmpFilePath)) {
                unlink($tmpFilePath);
            }
        }

        return $this;
    }
    protected function _bytesToMbytes(int $bytes): int
    {
        return (int) ($bytes / (1024 * 1024));
    }

    /**
     * @return UrlParams|null
     */
    public function getCustomOptionUrlParams(): ?array
    {
        return $this->getData('custom_option_url_params');
    }

}
