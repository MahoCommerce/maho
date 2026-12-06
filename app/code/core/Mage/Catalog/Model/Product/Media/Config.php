<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Model_Product_Media_Config
{
    /**
     * Filesystem directory path of product images
     * relatively to media folder
     */
    public function getBaseMediaPathAddition(): string
    {
        return 'catalog' . DS . 'product';
    }

    /**
     * Web-based directory path of product images
     * relatively to media folder
     */
    public function getBaseMediaUrlAddition(): string
    {
        return 'catalog/product';
    }

    /**
     * Filesystem directory path of temporary product images
     * relatively to media folder
     */
    public function getBaseTmpMediaPathAddition(): string
    {
        return 'tmp' . DS . $this->getBaseMediaPathAddition();
    }

    /**
     * Web-based directory path of temporary product images
     * relatively to media folder
     */
    public function getBaseTmpMediaUrlAddition(): string
    {
        return 'tmp/' . $this->getBaseMediaUrlAddition();
    }

    /** Directory of product images on the media mount. */
    public function getBaseMediaStoragePath(): string
    {
        return 'catalog/product';
    }

    /** Directory of temporary product images on the media mount. */
    public function getBaseTmpMediaStoragePath(): string
    {
        return 'tmp/catalog/product';
    }

    /** Mount path of a product image, from the name the gallery stores. */
    public function getMediaStoragePath(string $file): string
    {
        return \Maho\File\Uploader::joinPath($this->getBaseMediaStoragePath(), $file);
    }

    /** Mount path of a temporary product image, from the name the gallery stores. */
    public function getTmpMediaStoragePath(string $file): string
    {
        return \Maho\File\Uploader::joinPath($this->getBaseTmpMediaStoragePath(), $file);
    }

    public function getBaseMediaPath(): string
    {
        return Mage::getBaseDir('media') . DS . 'catalog' . DS . 'product';
    }

    public function getBaseMediaUrl(): string
    {
        return Mage::getBaseUrl('media') . 'catalog/product';
    }

    #[\Deprecated(message: 'the file is on the media mount, use getBaseTmpMediaStoragePath()', since: '26.11')]
    public function getBaseTmpMediaPath(): string
    {
        return Mage::getBaseDir('media') . DS . $this->getBaseTmpMediaPathAddition();
    }

    public function getBaseTmpMediaUrl(): string
    {
        return Mage::getBaseUrl('media') . $this->getBaseTmpMediaUrlAddition();
    }

    /**
     * @param string $file
     */
    public function getMediaUrl($file): string
    {
        $file = $this->_prepareFileForUrl($file);

        if (str_starts_with($file, '/')) {
            return $this->getBaseMediaUrl() . $file;
        }

        return $this->getBaseMediaUrl() . '/' . $file;
    }

    /**
     * @param string $file
     */
    public function getMediaPath($file): string
    {
        $file = $this->_prepareFileForPath($file);

        if (substr($file, 0, 1) == DS) {
            return $this->getBaseMediaPath() . DS . substr($file, 1);
        }

        return $this->getBaseMediaPath() . DS . $file;
    }

    /**
     * @param string $file
     */
    public function getTmpMediaUrl($file): string
    {
        $file = $this->_prepareFileForUrl($file);

        if (str_starts_with($file, '/')) {
            $file = substr($file, 1);
        }

        return $this->getBaseTmpMediaUrl() . '/' . $file;
    }

    /**
     * Part of URL of temporary product images
     * relatively to media folder
     *
     * @param string $file
     */
    public function getTmpMediaShortUrl($file): string
    {
        $file = $this->_prepareFileForUrl($file);

        if (str_starts_with($file, '/')) {
            $file = substr($file, 1);
        }

        return $this->getBaseTmpMediaUrlAddition() . '/' . $file;
    }

    /**
     * Part of URL of product images relatively to media folder
     *
     * @param string $file
     */
    public function getMediaShortUrl($file): string
    {
        $file = $this->_prepareFileForUrl($file);

        if (str_starts_with($file, '/')) {
            $file = substr($file, 1);
        }

        return $this->getBaseMediaUrlAddition() . '/' . $file;
    }

    /**
     * @param string $file
     */
    #[\Deprecated(message: 'the file is on the media mount, use getTmpMediaStoragePath()', since: '26.11')]
    public function getTmpMediaPath($file): string
    {
        $file = $this->_prepareFileForPath($file);

        if (substr($file, 0, 1) == DS) {
            return $this->getBaseTmpMediaPath() . DS . substr($file, 1);
        }

        return $this->getBaseTmpMediaPath() . DS . $file;
    }

    /**
     * @param string $file
     */
    protected function _prepareFileForUrl($file): string
    {
        return str_replace(DS, '/', $file);
    }

    /**
     * @param string $file
     */
    protected function _prepareFileForPath($file): string
    {
        return str_replace('/', DS, $file);
    }
}
