<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_FeedManager
 */

declare(strict_types=1);

/**
 * JSON Feed Writer
 *
 * Writes product feed data in JSON format (streaming)
 */
class Maho_FeedManager_Model_Writer_Json implements Maho_FeedManager_Model_Writer_WriterInterface
{
    /** @var resource|null */
    protected mixed $_handle = null;
    protected bool $_firstProduct = true;
    protected bool $_prettyPrint = false;
    protected string $_rootKey = 'products';
    /** @var array<string, array<string, mixed>> */
    protected array $_structure = [];

    #[\Override]
    public function getFormat(): string
    {
        return 'json';
    }

    #[\Override]
    public function getFileExtension(): string
    {
        return 'json';
    }

    #[\Override]
    public function getMimeType(): string
    {
        return 'application/json';
    }

    #[\Override]
    public function open(string $filePath, ?Maho_FeedManager_Model_Platform_AdapterInterface $platform = null): void
    {
        $rootKey = json_encode($this->_rootKey, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $this->_handle = fopen($filePath, 'w');

        if ($this->_handle === false) {
            throw new RuntimeException("Cannot open file for writing: {$filePath}");
        }

        // Start JSON with root key
        fwrite($this->_handle, '{' . $rootKey . ':[' . ($this->_prettyPrint ? PHP_EOL : ''));
        $this->_firstProduct = true;
    }

    #[\Override]
    public function writeProduct(array $productData): void
    {
        if (!$this->_handle) {
            throw new RuntimeException('Writer not opened');
        }

        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
        if ($this->_prettyPrint) {
            $flags |= JSON_PRETTY_PRINT;
        }

        $json = json_encode($productData, $flags | JSON_THROW_ON_ERROR);

        // Add comma separator if not first product
        if (!$this->_firstProduct) {
            fwrite($this->_handle, ',');
            if ($this->_prettyPrint) {
                fwrite($this->_handle, PHP_EOL);
            }
        }

        fwrite($this->_handle, $json);
        $this->_firstProduct = false;
    }

    #[\Override]
    public function resume(string $filePath, ?Maho_FeedManager_Model_Platform_AdapterInterface $platform = null, array $state = []): void
    {
        $this->_handle = fopen($filePath, 'a');

        if ($this->_handle === false) {
            throw new RuntimeException("Cannot open file for appending: {$filePath}");
        }

        $this->_firstProduct = !($state['has_products'] ?? true);
    }

    #[\Override]
    public function getResumeState(): array
    {
        return ['has_products' => !$this->_firstProduct];
    }

    #[\Override]
    public function pause(): void
    {
        if ($this->_handle) {
            fclose($this->_handle);
            $this->_handle = null;
        }
    }

    #[\Override]
    public function close(): void
    {
        if (!$this->_handle) {
            return;
        }

        // Close JSON array
        fwrite($this->_handle, ($this->_prettyPrint ? PHP_EOL : '') . ']}' . PHP_EOL);
        fclose($this->_handle);
        $this->_handle = null;
    }

    /**
     * Enable pretty printing
     */
    public function setPrettyPrint(bool $enabled): self
    {
        $this->_prettyPrint = $enabled;
        return $this;
    }

    /**
     * Set the root key for the JSON array
     */
    public function setRootKey(string $key): self
    {
        $this->_rootKey = $key ?: 'products';
        return $this;
    }

    /**
     * Set structure definition from JSON builder
     *
     * @param array<string, array<string, mixed>> $structure
     */
    public function setStructure(array $structure): self
    {
        $this->_structure = $structure;
        return $this;
    }

    /**
     * Get structure definition
     *
     * @return array<string, array<string, mixed>>
     */
    public function getStructure(): array
    {
        return $this->_structure;
    }

    /**
     * Configure writer from feed model
     */
    public function configureFromFeed(Maho_FeedManager_Model_Feed $feed): self
    {
        $rootKey = $feed->getJsonRootKey();
        if ($rootKey) {
            $this->setRootKey($rootKey);
        }

        // Load structure definition if available
        $jsonStructure = $feed->getJsonStructure();
        if ($jsonStructure) {
            $structure = Mage::helper('core')->jsonDecode($jsonStructure);
            if (is_array($structure) && !empty($structure)) {
                $this->setStructure($structure);
            }
        }

        return $this;
    }
}
