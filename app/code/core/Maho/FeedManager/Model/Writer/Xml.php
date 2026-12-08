<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_FeedManager
 */

declare(strict_types=1);

/**
 * XML Feed Writer
 *
 * Writes product feed data in XML format with namespace support
 */
class Maho_FeedManager_Model_Writer_Xml implements Maho_FeedManager_Model_Writer_WriterInterface
{
    /** @var resource|null */
    protected mixed $_handle = null;
    protected ?Maho_FeedManager_Model_Platform_AdapterInterface $_platform = null;
    protected string $_itemElement = 'item';
    /** @var array<string, string> */
    protected array $_namespaces = [];
    /** @var string[] */
    protected array $_namespacedAttributes = [];
    protected bool $_isRss = false;

    #[\Override]
    public function getFormat(): string
    {
        return 'xml';
    }

    #[\Override]
    public function getFileExtension(): string
    {
        return 'xml';
    }

    #[\Override]
    public function getMimeType(): string
    {
        return 'application/xml';
    }

    #[\Override]
    public function open(string $filePath, ?Maho_FeedManager_Model_Platform_AdapterInterface $platform = null): void
    {
        $this->_platform = $platform;
        $this->_handle = fopen($filePath, 'w');

        if ($this->_handle === false) {
            throw new RuntimeException("Cannot open file for writing: {$filePath}");
        }

        // Get platform-specific settings
        $rootElement = $platform ? $platform->getRootElement() : 'feed';
        $this->_itemElement = $platform ? $platform->getItemElement() : 'item';
        $this->_namespaces = $platform ? $platform->getNamespaces() : [];

        // Get namespaced attributes
        if ($platform) {
            $this->_namespacedAttributes = $platform->getNamespacedAttributes();
        }

        // Detect RSS format
        $this->_isRss = ($rootElement === 'rss');

        // Write XML declaration
        fwrite($this->_handle, '<?xml version="1.0" encoding="UTF-8"?>' . PHP_EOL);

        // Write root element with namespaces
        $nsAttrs = '';
        if ($this->_isRss) {
            $nsAttrs .= ' version="2.0"';
        }
        foreach ($this->_namespaces as $prefix => $uri) {
            $nsAttrs .= " {$prefix}=\"{$uri}\"";
        }

        fwrite($this->_handle, "<{$rootElement}{$nsAttrs}>" . PHP_EOL);

        if ($this->_isRss) {
            fwrite($this->_handle, '<channel>' . PHP_EOL);
        }
    }

    #[\Override]
    public function writeProduct(array $productData): void
    {
        if (!$this->_handle) {
            throw new RuntimeException('Writer not opened');
        }

        $xml = $this->_buildItemXml($productData);
        fwrite($this->_handle, $xml . PHP_EOL);
    }

    #[\Override]
    public function resume(string $filePath, ?Maho_FeedManager_Model_Platform_AdapterInterface $platform = null, array $state = []): void
    {
        $this->_platform = $platform;
        $this->_handle = fopen($filePath, 'a');

        if ($this->_handle === false) {
            throw new RuntimeException("Cannot open file for appending: {$filePath}");
        }

        // Restore platform-derived settings for writeProduct() and close()
        if ($platform) {
            $this->_itemElement = $platform->getItemElement();
            $this->_namespacedAttributes = $platform->getNamespacedAttributes();
            $this->_namespaces = $platform->getNamespaces();
            $this->_isRss = ($platform->getRootElement() === 'rss');
        }
    }

    #[\Override]
    public function getResumeState(): array
    {
        return [];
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

        $rootElement = $this->_platform ? $this->_platform->getRootElement() : 'feed';
        if ($this->_isRss) {
            fwrite($this->_handle, '</channel>' . PHP_EOL);
        }
        fwrite($this->_handle, "</{$rootElement}>" . PHP_EOL);
        fclose($this->_handle);
        $this->_handle = null;
    }

    /**
     * Build XML for a single item
     *
     * @param array<string, mixed> $data
     */
    protected function _buildItemXml(array $data): string
    {
        $xml = "  <{$this->_itemElement}>" . PHP_EOL;

        foreach ($data as $key => $value) {
            if ($value === null || $value === '' || (is_array($value) && empty($value))) {
                continue;
            }

            $elementName = $this->_getElementName($key);

            if (is_array($value)) {
                // Handle arrays (like additional images)
                foreach ($value as $item) {
                    $xml .= "    <{$elementName}>" . $this->_escapeXml((string) $item) . "</{$elementName}>" . PHP_EOL;
                }
            } else {
                $xml .= "    <{$elementName}>" . $this->_escapeXml((string) $value) . "</{$elementName}>" . PHP_EOL;
            }
        }

        $xml .= "  </{$this->_itemElement}>";

        return $xml;
    }

    /**
     * Get element name with namespace prefix if needed
     */
    protected function _getElementName(string $key): string
    {
        // Check if this attribute needs g: prefix (Google/Facebook)
        if (in_array($key, $this->_namespacedAttributes) && isset($this->_namespaces['xmlns:g'])) {
            return 'g:' . $key;
        }

        return $key;
    }

    /**
     * Escape XML special characters
     */
    protected function _escapeXml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
