<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_FeedManager
 */

declare(strict_types=1);

/**
 * Trovaprezzi Platform Adapter
 *
 * Implements Trovaprezzi price comparison feed specification for Italy
 * @see https://feedonomics.com/product-feed-specifications/trovaprezzi/
 */
class Maho_FeedManager_Model_Platform_Trovaprezzi extends Maho_FeedManager_Model_Platform_AbstractAdapter
{
    #[\Override]
    protected string $_code = 'trovaprezzi';
    #[\Override]
    protected string $_name = 'Trovaprezzi';
    #[\Override]
    protected array $_supportedFormats = ['xml'];
    #[\Override]
    protected string $_defaultFormat = 'xml';
    #[\Override]
    protected string $_rootElement = 'Products';
    #[\Override]
    protected string $_itemElement = 'Offer';

    #[\Override]
    protected array $_requiredAttributes = [
        'Name' => [
            'label' => 'Name',
            'required' => true,
            'description' => 'Product name with model. No promotional taglines.',
        ],
        'Code' => [
            'label' => 'Code',
            'required' => true,
            'description' => 'Unique product ID (SKU)',
        ],
        'Brand' => [
            'label' => 'Brand',
            'required' => true,
            'description' => 'Product brand or manufacturer name',
        ],
        'Description' => [
            'label' => 'Description',
            'required' => true,
            'description' => 'Product description. HTML tags allowed.',
        ],
        'Link' => [
            'label' => 'Link',
            'required' => true,
            'description' => 'Product page URL',
        ],
        'Image' => [
            'label' => 'Image',
            'required' => true,
            'description' => 'Main product image URL',
        ],
        'Price' => [
            'label' => 'Price',
            'required' => true,
            'description' => 'Price that the store charges now (numeric, no currency)',
        ],
        'ShippingCost' => [
            'label' => 'Shipping Cost',
            'required' => true,
            'description' => 'Shipping cost (numeric, 0 for free shipping)',
        ],
        'EanCode' => [
            'label' => 'EAN Code',
            'required' => true,
            'description' => 'European Article Number (EAN/barcode)',
        ],
        'Stock' => [
            'label' => 'Stock',
            'required' => true,
            'description' => 'Stock availability (Y/N or quantity)',
        ],
        'Categories' => [
            'label' => 'Categories',
            'required' => true,
            'description' => 'Product category path',
        ],
    ];

    #[\Override]
    protected array $_optionalAttributes = [
        'PartNumber' => [
            'label' => 'Part Number',
            'required' => false,
            'description' => 'Manufacturer Part Number (MPN)',
        ],
        'OriginalPrice' => [
            'label' => 'Original Price',
            'required' => false,
            'description' => 'Regular price during a sale (numeric, no currency)',
        ],
        'Weight' => [
            'label' => 'Weight',
            'required' => false,
            'description' => 'Product weight in kg',
            'unit' => 'weight',
            'unit_target' => Mage_Core_Model_Locale::WEIGHT_KILOGRAM,
        ],
        'DeliveryTime' => [
            'label' => 'Delivery Time',
            'required' => false,
            'description' => 'Estimated delivery time (e.g., "2-3 giorni")',
        ],
        'Warranty' => [
            'label' => 'Warranty',
            'required' => false,
            'description' => 'Warranty information',
        ],
        'Size' => [
            'label' => 'Size',
            'required' => false,
            'description' => 'Product size',
        ],
        'Color' => [
            'label' => 'Color',
            'required' => false,
            'description' => 'Product color',
        ],
        'Image2' => [
            'label' => 'Image 2',
            'required' => false,
            'description' => 'Second product image URL',
        ],
        'Image3' => [
            'label' => 'Image 3',
            'required' => false,
            'description' => 'Third product image URL',
        ],
    ];

    #[\Override]
    protected array $_defaultMappings = [
        'Name' => ['source_type' => 'attribute', 'source_value' => 'name'],
        'Code' => ['source_type' => 'attribute', 'source_value' => 'sku'],
        'Brand' => ['source_type' => 'attribute', 'source_value' => 'manufacturer'],
        'Description' => ['source_type' => 'attribute', 'source_value' => 'description'],
        'Link' => ['source_type' => 'attribute', 'source_value' => 'url', 'use_parent' => 'always'],
        'Image' => ['source_type' => 'attribute', 'source_value' => 'image', 'use_parent' => 'if_empty'],
        'OriginalPrice' => [
            'source_type' => 'combined',
            'source_value' => '["{{regular_price}}","{{final_price}}"]',
            'transformers' => 'current_price:part=original_price,currency=none',
        ],
        'Price' => [
            'source_type' => 'combined',
            'source_value' => '["{{regular_price}}","{{final_price}}"]',
            'transformers' => 'current_price:part=current,currency=none',
        ],
        'ShippingCost' => ['source_type' => 'static', 'source_value' => '0'],
        'EanCode' => ['source_type' => 'attribute', 'source_value' => 'gtin'],
        'PartNumber' => ['source_type' => 'attribute', 'source_value' => 'mpn'],
        'Stock' => [
            'source_type' => 'attribute',
            'source_value' => 'is_in_stock',
            'transformers' => 'conditional:operator=eq,compare_value=1,true_value=Y,false_value=N',
        ],
        'Categories' => ['source_type' => 'attribute', 'source_value' => 'category_path'],
        'Weight' => ['source_type' => 'attribute', 'source_value' => 'weight'],
        'DeliveryTime' => ['source_type' => 'static', 'source_value' => '2-5 giorni lavorativi'],
        'Color' => ['source_type' => 'attribute', 'source_value' => 'color'],
        'Size' => ['source_type' => 'attribute', 'source_value' => 'size'],
        'Image2' => ['source_type' => 'static', 'source_value' => ''],
        'Image3' => ['source_type' => 'static', 'source_value' => ''],
    ];

    #[\Override]
    public function transformProductData(array $productData): array
    {
        // Transform stock to Y/N format
        if (isset($productData['Stock'])) {
            $productData['Stock'] = $this->_transformStock($productData['Stock']);
        }

        // Ensure prices are numeric only
        foreach (['OriginalPrice', 'Price', 'ShippingCost'] as $priceField) {
            if (isset($productData[$priceField]) && $productData[$priceField] !== '') {
                $productData[$priceField] = number_format((float) $productData[$priceField], 2, '.', '');
            }
        }

        // Clean description (allow HTML but sanitize)
        if (isset($productData['Description'])) {
            $productData['Description'] = $this->_sanitizeHtml($productData['Description']);
        }

        // Clean product name (no promotional text)
        if (isset($productData['Name'])) {
            $productData['Name'] = $this->_cleanProductName($productData['Name']);
        }

        return $productData;
    }

    #[\Override]
    public function validateProductData(array $productData): array
    {
        $errors = parent::validateProductData($productData);

        // Validate EAN format
        if (!empty($productData['EanCode']) && !preg_match('/^\d{8}$|^\d{12,14}$/', $productData['EanCode'])) {
            $errors[] = 'Invalid EAN/GTIN format (must be 8, 12, 13, or 14 digits)';
        }

        // Validate stock value
        if (isset($productData['Stock']) && !in_array($productData['Stock'], ['Y', 'N'])) {
            $errors[] = 'Stock must be Y or N';
        }

        return $errors;
    }

    protected function _transformStock(bool|float|int|string|null $value): string
    {
        if (is_numeric($value)) {
            return (int) $value > 0 ? 'Y' : 'N';
        }

        $normalized = strtolower(trim((string) $value));
        $inStock = ['y', 'yes', '1', 'true', 'in stock', 'in_stock', 'available'];

        return in_array($normalized, $inStock) ? 'Y' : 'N';
    }

    protected function _sanitizeHtml(string $html): string
    {
        // Allow only basic HTML tags
        $allowed = '<p><br><b><strong><i><em><ul><ol><li><span><div>';
        return strip_tags($html, $allowed);
    }

    protected function _cleanProductName(string $name): string
    {
        // Remove common promotional phrases
        $patterns = [
            '/\b(offerta|sconto|promo|promozione|saldi|vendita|speciale|gratis|free)\b/i',
            '/!+/',
            '/\s+/',
        ];
        $replacements = ['', '', ' '];

        $cleaned = preg_replace($patterns, $replacements, $name);
        return trim($cleaned ?? $name);
    }
}
