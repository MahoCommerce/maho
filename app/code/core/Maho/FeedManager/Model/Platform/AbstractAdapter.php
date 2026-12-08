<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_FeedManager
 */

declare(strict_types=1);

/**
 * Abstract Platform Adapter
 *
 * Base implementation for platform adapters
 *
 * @phpstan-import-type PlatformAttribute from Maho_FeedManager_Model_Platform_AdapterInterface
 * @phpstan-import-type DefaultMapping from Maho_FeedManager_Model_Platform_AdapterInterface
 */
abstract class Maho_FeedManager_Model_Platform_AbstractAdapter implements Maho_FeedManager_Model_Platform_AdapterInterface
{
    protected string $_code = '';
    protected string $_name = '';
    /** @var list<string> */
    protected array $_supportedFormats = ['xml'];
    protected string $_defaultFormat = 'xml';
    protected string $_rootElement = 'feed';
    protected string $_itemElement = 'item';
    /** @var array<string, string> */
    protected array $_namespaces = [];
    /** @var array<string, PlatformAttribute> */
    protected array $_requiredAttributes = [];
    /** @var array<string, PlatformAttribute> */
    protected array $_optionalAttributes = [];
    /** @var array<string, DefaultMapping> */
    protected array $_defaultMappings = [];
    protected ?string $_taxonomyFile = null;

    /** @var array<string, PlatformAttribute>|null */
    protected ?array $_allAttributes = null;

    #[\Override]
    public function getCode(): string
    {
        return $this->_code;
    }

    #[\Override]
    public function getName(): string
    {
        return $this->_name;
    }

    #[\Override]
    public function getSupportedFormats(): array
    {
        return $this->_supportedFormats;
    }

    #[\Override]
    public function getDefaultFormat(): string
    {
        return $this->_defaultFormat;
    }

    #[\Override]
    public function getRequiredAttributes(): array
    {
        return $this->_requiredAttributes;
    }

    #[\Override]
    public function getOptionalAttributes(): array
    {
        return $this->_optionalAttributes;
    }

    #[\Override]
    public function getAllAttributes(): array
    {
        // An adapter is a singleton over a static declaration, and the measure lookups call
        // this for each field of each product, so the merge is done once.
        return $this->_allAttributes ??= array_merge($this->_requiredAttributes, $this->_optionalAttributes);
    }

    #[\Override]
    public function getDefaultMappings(): array
    {
        return $this->_defaultMappings;
    }

    #[\Override]
    public function getRootElement(): string
    {
        return $this->_rootElement;
    }

    #[\Override]
    public function getItemElement(): string
    {
        return $this->_itemElement;
    }

    #[\Override]
    public function getNamespaces(): array
    {
        return $this->_namespaces;
    }

    #[\Override]
    public function getNamespacedAttributes(): array
    {
        return [];
    }

    #[\Override]
    public function getDefaultXmlStructure(): array
    {
        // Mirrors Maho_FeedManager_Model_Writer_Xml::_getElementName(): the prefix is only
        // usable when the adapter actually declares the xmlns:g namespace.
        $prefix = isset($this->getNamespaces()['xmlns:g']) ? 'g:' : '';
        $namespaced = array_flip($this->getNamespacedAttributes());
        $mappings = $this->getDefaultMappings();
        $cdataKeys = ['title', 'description', 'google_product_category', 'product_category', 'product_type'];

        $structure = [];
        foreach ($this->getAllAttributes() as $key => $attribute) {
            $mapping = $mappings[$key] ?? ['source_type' => 'attribute', 'source_value' => ''];
            $row = [
                'tag' => isset($namespaced[$key]) ? $prefix . $key : $key,
                'source_type' => $mapping['source_type'],
                'source_value' => $mapping['source_value'],
                'cdata' => in_array($key, $cdataKeys, true),
                'optional' => !($attribute['required'] ?? false),
            ];
            if (!empty($mapping['use_parent'])) {
                $row['use_parent'] = $mapping['use_parent'];
            }
            if (!empty($mapping['transformers'])) {
                $row['transformers'] = $mapping['transformers'];
            }
            if (!empty($attribute['unit'])) {
                $row['unit'] = $attribute['unit'];
            }
            if (!empty($attribute['unit_target'])) {
                $row['unit_target'] = $attribute['unit_target'];
            }
            $structure[] = $row;
        }

        return $structure;
    }

    #[\Override]
    public function transformProductData(array $productData): array
    {
        // Default: no transformation
        return $productData;
    }

    #[\Override]
    public function validateProductData(array $productData): array
    {
        $errors = [];

        foreach ($this->_requiredAttributes as $attribute => $config) {
            if ($config['required'] && empty($productData[$attribute])) {
                $errors[] = "Missing required attribute: {$attribute}";
            }
        }

        return $errors;
    }

    #[\Override]
    public function getTaxonomyFilePath(): ?string
    {
        if ($this->_taxonomyFile === null) {
            return null;
        }

        $relativePath = 'Maho' . DS . 'FeedManager' . DS . $this->_taxonomyFile;

        // Check project lib dir (non-Composer installs)
        $path = Mage::getBaseDir('lib') . DS . $relativePath;
        if (file_exists($path)) {
            return $path;
        }

        // Fallback to vendor package dir (Composer installs)
        $vendorPath = Mage::getBaseDir() . DS . 'vendor' . DS . 'mahocommerce' . DS . 'maho' . DS . 'lib' . DS . $relativePath;
        if (file_exists($vendorPath)) {
            return $vendorPath;
        }

        return $path;
    }

    #[\Override]
    public function supportsCategoryMapping(): bool
    {
        return $this->_taxonomyFile !== null;
    }

    /**
     * Search taxonomy for matching categories
     *
     * @param string $query Search query
     * @param int $limit Maximum number of results
     * @return array<int, array{id: string, path: string}> Array of matching categories
     */
    #[\Override]
    public function searchTaxonomy(string $query, int $limit = 10): array
    {
        $taxonomyFile = $this->getTaxonomyFilePath();
        if (!$taxonomyFile || !file_exists($taxonomyFile)) {
            return [];
        }

        $results = [];
        $query = strtolower(trim($query));
        $queryParts = explode(' ', $query);

        $handle = fopen($taxonomyFile, 'r');
        if (!$handle) {
            return [];
        }

        while (($line = fgets($handle)) !== false) {
            $line = trim($line);
            if (empty($line) || str_starts_with($line, '#')) {
                continue;
            }

            // Parse line - format depends on taxonomy file
            // Google format: "id - Category > Subcategory > ..." or just "Category > Subcategory > ..."
            $lineLower = strtolower($line);
            $allMatch = array_all($queryParts, fn(string $part): bool => str_contains($lineLower, $part));

            if ($allMatch) {
                // Extract ID and path
                if (preg_match('/^(\d+)\s*-\s*(.+)$/', $line, $matches)) {
                    $results[] = [
                        'id' => $matches[1],
                        'path' => trim($matches[2]),
                    ];
                } else {
                    $results[] = [
                        'id' => '',
                        'path' => $line,
                    ];
                }

                if (count($results) >= $limit) {
                    break;
                }
            }
        }

        fclose($handle);

        return $results;
    }

    /**
     * Get platform-specific helper
     */
    protected function _getHelper(): Maho_FeedManager_Helper_Data
    {
        return Mage::helper('feedmanager');
    }

    /**
     * Sanitize text for feed output
     */
    protected function _sanitizeText(string $text): string
    {
        // Remove HTML tags
        $text = strip_tags($text);
        // Decode HTML entities
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Normalize whitespace
        $text = preg_replace('/\s+/', ' ', $text);
        return trim($text);
    }

    /**
     * Truncate text to specified length
     */
    protected function _truncateText(string $text, int $maxLength, string $suffix = ''): string
    {
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        $maxLength -= mb_strlen($suffix);
        return mb_substr($text, 0, $maxLength) . $suffix;
    }

    /**
     * Format price value
     */
    protected function _formatPrice(float $price, string $currencyCode = ''): string
    {
        $formatted = number_format($price, 2, '.', '');
        if ($currencyCode) {
            $formatted .= ' ' . $currencyCode;
        }
        return $formatted;
    }

    /**
     * Transform condition value to platform format
     */
    protected function _transformCondition(bool|float|int|string|null $value): string
    {
        $map = [
            'new' => 'new',
            'refurbished' => 'refurbished',
            'used' => 'used',
            'like new' => 'refurbished',
            'renewed' => 'refurbished',
        ];

        $normalized = strtolower(trim((string) $value));
        return $map[$normalized] ?? 'new';
    }

    /**
     * Transform gender value to platform format
     */
    protected function _transformGender(bool|float|int|string|null $value): string
    {
        $map = [
            'male' => 'male',
            'men' => 'male',
            'm' => 'male',
            'female' => 'female',
            'women' => 'female',
            'f' => 'female',
            'unisex' => 'unisex',
            'both' => 'unisex',
        ];

        $normalized = strtolower(trim((string) $value));
        return $map[$normalized] ?? 'unisex';
    }

    /**
     * Transform age group value to platform format
     */
    protected function _transformAgeGroup(bool|float|int|string|null $value): string
    {
        $map = [
            'newborn' => 'newborn',
            'infant' => 'infant',
            'baby' => 'infant',
            'toddler' => 'toddler',
            'kids' => 'kids',
            'children' => 'kids',
            'child' => 'kids',
            'adult' => 'adult',
            'adults' => 'adult',
        ];

        $normalized = strtolower(trim((string) $value));
        return $map[$normalized] ?? 'adult';
    }

    /**
     * Transform boolean value to yes/no format
     */
    protected function _transformBoolean(bool|float|int|string|null $value): string
    {
        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        $normalized = strtolower(trim((string) $value));
        return in_array($normalized, ['1', 'true', 'yes']) ? 'yes' : 'no';
    }

    /**
     * Transform availability value to platform format
     *
     * @param bool|float|int|string|null $value Raw availability value (qty, boolean, string)
     * @param bool $useUnderscore Use underscore format (in_stock) vs space format (in stock)
     * @return string Normalized availability string
     */
    protected function _transformAvailability(bool|float|int|string|null $value, bool $useUnderscore = false): string
    {
        $inStock = $useUnderscore ? 'in_stock' : 'in stock';
        $outOfStock = $useUnderscore ? 'out_of_stock' : 'out of stock';

        // Numeric value (qty or boolean 0/1)
        if (is_numeric($value)) {
            return (int) $value > 0 ? $inStock : $outOfStock;
        }

        // Map various string formats to normalized output
        $map = [
            '1' => $inStock,
            '0' => $outOfStock,
            'in_stock' => $inStock,
            'out_of_stock' => $outOfStock,
            'in stock' => $inStock,
            'out of stock' => $outOfStock,
            'available' => $inStock,
            'unavailable' => $outOfStock,
            'yes' => $inStock,
            'no' => $outOfStock,
        ];

        $normalized = strtolower(trim((string) $value));
        return $map[$normalized] ?? $outOfStock;
    }
}
