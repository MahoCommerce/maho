<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_FeedManager
 */

declare(strict_types=1);

/**
 * Attribute Mapper
 *
 * Maps product attributes to feed attributes with transformation support.
 *
 * Error Handling Pattern:
 * - mapProduct(): Returns array, catches exceptions and returns partial data with error info
 * - Attribute getters: Return empty string if attribute not found, never throw
 * - Category mapping: Returns empty string if no mapping found
 * - Transformers: Applied in try/catch, failures logged and original value returned
 *
 * @phpstan-import-type TransformerStep from Maho_FeedManager_Model_Transformer
 * @phpstan-import-type MappingCondition from Maho_FeedManager_Model_AttributeMapping
 * @phpstan-import-type CsvColumn from Maho_FeedManager_Model_Writer_Csv
 * @phpstan-type FieldMapping array{source_type: string|null, source_value: string|null, transformers: list<TransformerStep>, conditions: list<MappingCondition>, use_parent?: string, unit?: string, unit_target?: string, json_type?: string}
 */
class Maho_FeedManager_Model_Mapper
{
    public const string SOURCE_TYPE_ATTRIBUTE = 'attribute';
    public const string SOURCE_TYPE_STATIC = 'static';
    public const string SOURCE_TYPE_RULE = 'rule';
    public const string SOURCE_TYPE_COMBINED = 'combined';
    public const string SOURCE_TYPE_TAXONOMY = 'taxonomy';

    public const string UNIT_TYPE_WEIGHT = 'weight';

    /** The weight units Google and the platforms that copy its specification accept. */
    public const array SUPPORTED_WEIGHT_UNITS = [
        Mage_Core_Model_Locale::WEIGHT_POUND,
        Mage_Core_Model_Locale::WEIGHT_OUNCE,
        Mage_Core_Model_Locale::WEIGHT_GRAM,
        Mage_Core_Model_Locale::WEIGHT_KILOGRAM,
    ];

    /**
     * Known price fields that should be auto-formatted
     */
    protected const array PRICE_FIELDS = [
        'price',
        'special_price',
        'regular_price',
        'final_price',
        'min_price',
        'max_price',
        'tier_price',
        'group_price',
        'sale_price',
        '_sale_price',
        'msrp',
        'cost',
    ];

    /** Fields of the row of a configurable child that come from the parent, as checkout charges them. */
    protected const array VARIANT_PRICE_FIELDS = [
        'price',
        'final_price',
        'regular_price',
        'special_price',
        'special_from_date',
        'special_to_date',
        'sale_price_effective_date',
    ];

    /** Image fields that use the feed placeholder URL when no value resolves. */
    protected const array IMAGE_FIELDS = [
        'image',
        'small_image',
        'thumbnail',
        'image_url',
    ];

    /**
     * Prices that a customer pays. They follow the feed tax mode.
     * The 'cost' field is a supplier cost, so it is not in this list.
     */
    protected const array TAXED_PRICE_FIELDS = [
        'price',
        'regular_price',
        'special_price',
        'final_price',
        'msrp',
    ];

    protected Maho_FeedManager_Model_Feed $_feed;
    protected ?Maho_FeedManager_Model_Platform_AdapterInterface $_platform = null;
    /** @var array<string, FieldMapping> */
    protected array $_mappings = [];
    /** @var array<int, string> Platform category ID by category ID */
    protected array $_categoryMappings = [];
    /** @var array<string, array<int, array{path: string, depth: int}>> */
    protected array $_taxonomyMappingsByPlatform = [];
    protected ?int $_storeId = null;

    /** WEIGHT_* alias the store weighs in, resolved once for the whole run. */
    protected ?string $_storeWeightUnit = null;

    /** @var array<string, array{0: string, 1: string}> Measure spec by element tag or property name */
    protected array $_unitSpecCache = [];

    /** @var array<int, int|null> Cache of child ID => parent ID mappings */
    protected array $_childParentMap = [];

    /** @var array<int, array<string, mixed>> Cache of parent product data by parent ID */
    protected array $_parentDataCache = [];

    /** @var array<int, array<string, array{0: float, 1: array<string, array<string, float>>}|null>> Cache of the prices and option prices of a configurable parent by parent ID */
    protected array $_variantPriceBasesCache = [];

    /** @var array<int, array<int|string>> Cache of parent product ID => its category IDs */
    protected array $_parentCategoryIdsCache = [];

    /** @var array<int, array{name: string, path: string}> Static cache of category data (id => [name, path]) */
    protected static array $_categoryCache = [];

    /** @var int|null Store ID for which category cache was loaded */
    protected static ?int $_categoriesCacheStoreId = null;

    /**
     * Price formatting settings from feed
     */
    protected int $_priceDecimals = 2;
    protected string $_priceDecimalPoint = '.';
    protected string $_priceThousandsSep = '';
    protected string $_priceCurrency = '';
    protected bool $_priceCurrencySuffix = true;

    protected Maho_FeedManager_Model_Price_TaxAdjuster $_taxAdjuster;

    protected bool $_extractGallery = true;

    /**
     * Initialize mapper with feed configuration
     */
    public function __construct(Maho_FeedManager_Model_Feed $feed)
    {
        $this->_feed = $feed;
        $this->_storeId = (int) $feed->getStoreId();
        $this->_platform = Maho_FeedManager_Model_Platform::getAdapter($feed->getPlatform());
        $this->_taxAdjuster = new Maho_FeedManager_Model_Price_TaxAdjuster($feed);
        $this->_loadMappings();
        $this->_loadCategoryMappings();
        $this->_loadPriceSettings();
    }

    /**
     * Enable or disable the media gallery read.
     *
     * The gallery costs one query for each product. A caller that writes no image field
     * disables it for the whole feed. The gallery keys are then empty.
     */
    public function setExtractGallery(bool $extract): void
    {
        $this->_extractGallery = $extract;
    }

    /**
     * Load price formatting settings from feed
     */
    protected function _loadPriceSettings(): void
    {
        $this->_priceDecimals = (int) ($this->_feed->getPriceDecimals() ?? 2);
        $this->_priceDecimalPoint = (string) ($this->_feed->getPriceDecimalPoint() ?: '.');
        $this->_priceThousandsSep = (string) ($this->_feed->getPriceThousandsSep() ?? '');
        $this->_priceCurrency = (string) ($this->_feed->getPriceCurrency()
            ?: Mage::app()->getStore($this->_storeId)->getBaseCurrencyCode());
        $this->_priceCurrencySuffix = (bool) ($this->_feed->getPriceCurrencySuffix() ?? true);
    }

    /**
     * Load attribute mappings for the feed
     */
    protected function _loadMappings(): void
    {
        $this->_mappings = [];

        // Get mappings from database
        $mappingCollection = $this->_feed->getAttributeMappings();
        foreach ($mappingCollection as $mapping) {
            $this->_mappings[$mapping->getPlatformAttribute()] = [
                'source_type' => $mapping->getSourceType(),
                'source_value' => $mapping->getSourceValue(),
                'transformers' => $mapping->getTransformersArray(),
                'conditions' => $mapping->getConditionsArray(),
                'unit' => self::unitTypeOf($this->_platform, $mapping->getPlatformAttribute()),
                'unit_target' => self::unitTargetOf($this->_platform, $mapping->getPlatformAttribute()),
            ];
        }

        // Apply default mappings from platform for unmapped attributes
        if ($this->_platform) {
            $defaults = $this->_platform->getDefaultMappings();
            foreach ($defaults as $feedAttr => $config) {
                if (!isset($this->_mappings[$feedAttr])) {
                    $transformers = $config['transformers'] ?? [];
                    if (is_string($transformers)) {
                        $transformers = Maho_FeedManager_Model_Transformer::parseChainString($transformers);
                    }
                    $this->_mappings[$feedAttr] = [
                        'source_type' => $config['source_type'],
                        'source_value' => $config['source_value'],
                        'transformers' => $transformers,
                        'conditions' => [],
                        'use_parent' => (string) ($config['use_parent'] ?? ''),
                        'unit' => self::unitTypeOf($this->_platform, $feedAttr),
                        'unit_target' => self::unitTargetOf($this->_platform, $feedAttr),
                    ];
                }
            }
        }
    }

    protected function _loadCategoryMappings(): void
    {
        $this->_categoryMappings = [];

        if (!$this->_platform || !$this->_platform->supportsCategoryMapping()) {
            return;
        }

        $collection = Mage::getResourceModel('feedmanager/categoryMapping_collection')
            ->addFieldToFilter('platform', $this->_feed->getPlatform());

        foreach ($collection as $mapping) {
            $this->_categoryMappings[$mapping->getCategoryId()] = $mapping->getPlatformCategoryId();
        }
    }

    /**
     * Map a product to feed format
     *
     * @return array<string, mixed> Mapped product data
     */
    public function mapProduct(Mage_Catalog_Model_Product $product): array
    {
        $rawData = $this->extractProductData($product);
        $mappedData = [];

        foreach ($this->_mappings as $feedAttribute => $config) {
            // Check conditions first
            if (!empty($config['conditions']) && !$this->_evaluateConditions($config['conditions'], $rawData)) {
                continue;
            }

            // The mapping key is what names the platform field here, so it carries the
            // measure declaration for a feed whose builder saved none.
            $mappedData[$feedAttribute] = $this->resolveFieldValue(
                $config + ['field' => (string) $feedAttribute],
                $rawData,
                $product,
            );
        }

        // Add mapped category if platform supports it
        if ($this->_platform && $this->_platform->supportsCategoryMapping()) {
            $categoryValue = $this->_getMappedCategory($product);
            if ($categoryValue) {
                $categoryAttr = $this->_getCategoryAttributeName();
                $mappedData[$categoryAttr] = $categoryValue;
            }
        }

        // Let platform adapter do final transformation
        if ($this->_platform) {
            $mappedData = $this->_platform->transformProductData($mappedData);
        }

        return $mappedData;
    }

    /**
     * Resolve one field to its final value.
     *
     * All output engines call this method, so a field has the same value in every format.
     *
     * @param array<string, mixed> $config Field configuration
     * @param array<string, mixed> $rawData Product row from extractProductData()
     */
    public function resolveFieldValue(array $config, array $rawData, Mage_Catalog_Model_Product $product): mixed
    {
        $value = $this->_getSourceValue($config, $rawData, $product);
        $sourceValue = (string) ($config['source_value'] ?? '');

        // Apply the placeholder after the parent fallback. An earlier placeholder counts as
        // a value and hides the parent image.
        if (($value === null || $value === '') && in_array($sourceValue, self::IMAGE_FIELDS, true)) {
            $value = $this->_feed->getNoImageUrl() ?: '';
        }

        if (!empty($config['transformers'])) {
            $transformers = is_array($config['transformers'])
                ? $config['transformers']
                : Maho_FeedManager_Model_Transformer::parseChainString($config['transformers']);

            $value = Maho_FeedManager_Model_Transformer::pipeline($value, $transformers, $rawData);
        } elseif ($this->_isPriceField($sourceValue) && is_numeric($value)) {
            // A cast of "9,50 EUR" to a number gives 9
            $value = ($config['type'] ?? '') === 'number'
                ? round((float) $value, $this->_priceDecimals)
                : $this->_formatPrice($value);
        }

        return $this->_applyUnitOfMeasure($value, $config);
    }

    /**
     * Express a measure field in what the platform accepts.
     *
     * Google and the platforms that copy its specification want "number plus unit"
     * ("2.5 kg"). A platform that accepts one unit only declares it as the target, and
     * the value is converted to it and emitted bare. Either way the stored weight is a
     * bare decimal, so without this the feed carries a value the platform cannot read.
     *
     * @param array<string, mixed> $config Field configuration
     */
    protected function _applyUnitOfMeasure(mixed $value, array $config): mixed
    {
        [$type, $target] = $this->_getUnitSpec($config);
        if (!is_numeric($value) || $type !== self::UNIT_TYPE_WEIGHT) {
            return $value;
        }

        $unit = $this->_storeWeightUnit ??= Mage_Core_Model_Locale::getStoreWeightUnit($this->_feed->getStoreId());

        // Without a source unit the number means nothing. An empty field reads as missing,
        // which is what it is. A bare number reads as malformed, or as the wrong unit.
        if ($unit === '') {
            return '';
        }

        if ($target !== '') {
            if ($unit === $target) {
                return $this->_formatMeasure((float) $value);
            }
            try {
                $mass = new \PhpUnitsOfMeasure\PhysicalQuantity\Mass((float) $value, $unit);
                return $this->_formatMeasure($mass->toUnit($target));
            } catch (\Throwable $e) {
                Mage::logException($e);
                return '';
            }
        }

        if (!in_array($unit, self::SUPPORTED_WEIGHT_UNITS, true)) {
            return '';
        }

        return $this->_formatMeasure((float) $value) . ' ' . $unit;
    }

    protected function _formatMeasure(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    /**
     * The measure a field carries and the single unit the platform accepts for it.
     *
     * Falls back to the platform definition through the name the feed gives the field: an
     * element tag, a property name, or a column name. A feed whose saved definition
     * predates the declaration is fixed without the merchant editing it.
     *
     * @param array<string, mixed> $config Field configuration
     * @return array{0: string, 1: string} measure type and target unit
     */
    protected function _getUnitSpec(array $config): array
    {
        $type = (string) ($config['unit'] ?? '');
        if ($type !== '') {
            return [$type, (string) ($config['unit_target'] ?? '')];
        }

        $name = (string) ($config['tag'] ?? $config['field'] ?? '');
        if ($name === '' || $this->_platform === null) {
            return ['', ''];
        }

        // The resolver runs once for each element of each product, so the platform lookup
        // behind it is done once for each distinct name instead.
        if (!isset($this->_unitSpecCache[$name])) {
            $field = self::toPlatformField($name);
            $this->_unitSpecCache[$name] = [
                self::unitTypeOf($this->_platform, $field),
                self::unitTargetOf($this->_platform, $field),
            ];
        }

        return $this->_unitSpecCache[$name];
    }

    /**
     * The measure a platform field carries, or '' when it carries none.
     *
     * The measure belongs to the attribute declaration, so an adapter needs no method
     * of its own to report it.
     */
    public static function unitTypeOf(?Maho_FeedManager_Model_Platform_AdapterInterface $platform, string $attribute): string
    {
        return (string) ($platform?->getAllAttributes()[$attribute]['unit'] ?? '');
    }

    /**
     * The single unit a platform accepts for a measure field, or '' when it accepts several.
     *
     * Trovaprezzi wants kilograms and nothing else, so the value is converted to it and
     * emitted without a suffix.
     */
    public static function unitTargetOf(?Maho_FeedManager_Model_Platform_AdapterInterface $platform, string $attribute): string
    {
        return (string) ($platform?->getAllAttributes()[$attribute]['unit_target'] ?? '');
    }

    /**
     * The platform field an element tag or a property name declares.
     *
     * A feed names a field as the platform specification writes it, so a namespace prefix
     * belongs to the feed and not to the field.
     */
    public static function toPlatformField(string $name): string
    {
        $colon = strpos($name, ':');
        return $colon === false ? $name : substr($name, $colon + 1);
    }

    /**
     * Remove the control characters that XML does not allow. Keep tab, line feed and carriage return.
     */
    public static function removeControlCharacters(string $value): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
    }

    /**
     * The fields the mappings fill with a value.
     *
     * @return array<int, string>
     */
    public function getMappedFieldNames(): array
    {
        $names = [];
        foreach ($this->_mappings as $name => $config) {
            if (self::writesValue($config)) {
                $names[] = (string) $name;
            }
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    public function getRuleCodes(): array
    {
        return Maho_FeedManager_Model_Feed_Fields::collectRuleCodes($this->_mappings);
    }

    /**
     * Whether a field definition writes a value at all.
     *
     * A definition with no source and no transformer writes an empty field whatever the
     * product holds. A transformer alone can still write a value, as a conditional does.
     *
     * @param array<string, mixed> $config
     */
    public static function writesValue(array $config): bool
    {
        return (string) ($config['source_value'] ?? '') !== '' || !empty($config['transformers']);
    }

    /**
     * Extract raw product data into array
     *
     * @return array<string, mixed>
     */
    public function extractProductData(Mage_Catalog_Model_Product $product): array
    {
        $data = [];

        // Basic attributes
        $data['entity_id'] = $product->getId();
        $data['sku'] = $product->getSku();
        $data['name'] = $product->getName();
        $data['description'] = $product->getDescription();
        $data['short_description'] = $product->getShortDescription();
        $data['price'] = $product->getFinalPrice();
        $data['final_price'] = $product->getFinalPrice();
        // The price that the store crosses out: the regular price, or the lowest price of the period with the price history
        $data['regular_price'] = $product->getCrossedOutPrice() ?? $product->getFinalPrice();
        $data['special_price'] = $product->getSpecialPrice();
        $data['special_from_date'] = $product->getSpecialFromDate();
        $data['special_to_date'] = $product->getSpecialToDate();
        $data['sale_price_effective_date'] = Mage::helper('feedmanager/date')->toIso8601Range(
            $data['special_from_date'],
            $data['special_to_date'],
        );
        $data['type_id'] = $product->getTypeId();
        $data['visibility'] = $product->getVisibility();
        $data['status'] = $product->getStatus();

        // Store information (from config)
        $storeId = $this->_feed->getStoreId();
        $data['store_name'] = Mage::getStoreConfig('general/store_information/name', $storeId) ?: '';
        $data['store_url'] = Mage::app()->getStore($storeId)->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB);
        $data['store_phone'] = Mage::getStoreConfig('general/store_information/phone', $storeId) ?: '';
        $data['store_email'] = Mage::getStoreConfig('trans_email/ident_general/email', $storeId) ?: '';
        $data['store_country'] = Mage::getStoreConfig('general/store_information/merchant_country', $storeId) ?: '';
        $data['store_currency'] = Mage::app()->getStore($storeId)->getCurrentCurrencyCode();

        // Stock information
        $stockItem = $product->getStockItem();
        $isInStock = (int) Mage::helper('cataloginventory')->isInStock($product, $stockItem);
        $data['qty'] = $stockItem ? (int) $stockItem->getQty() : 0;
        $data['is_in_stock'] = $isInStock;
        $data['stock_status'] = $isInStock;

        // Parent/variant relationship
        $parentId = $this->_getParentId($product);
        $data['parent_id'] = $parentId;
        $data['is_variant'] = $parentId !== null;
        $data['has_parent'] = $parentId !== null;

        // URLs - build SEO URL from url_key
        $data['url'] = $this->_getProductSeoUrl($product);

        // Images
        $data['image'] = $this->_getImageUrl($product, 'image');
        // small_image and thumbnail are gone since 26.11, and stay for the feeds that map them
        $data['small_image'] = $data['thumbnail'] = $data['image'];
        $galleryImages = $this->_extractGallery ? $this->_getGalleryImages($product) : [];
        $additionalImages = $this->_withoutMainImage($galleryImages, $data['image']);
        $data['gallery_images'] = $galleryImages;
        $data['additional_images'] = $additionalImages;
        $data['additional_images_csv'] = implode(',', $additionalImages);
        // image_1..image_10 are advertised as source options in AbstractBuilder.
        for ($i = 1; $i <= 10; $i++) {
            $data['image_' . $i] = $additionalImages[$i - 1] ?? null;
        }

        // Categories
        $data['category_ids'] = $product->getCategoryIds();
        $data['category_names'] = $this->_getCategoryNames($product);
        $data['category_path'] = $this->_getCategoryPath($product);

        // Custom attributes - load all attribute values
        foreach ($product->getAttributes() as $attribute) {
            $code = $attribute->getAttributeCode();
            if (!isset($data[$code])) {
                $value = $product->getData($code);
                // For select/multiselect, use option text as primary value
                if ($attribute->usesSource() && $value !== null && $value !== '') {
                    $textValue = $product->getAttributeText($code);
                    // Store text value as primary, ID as secondary
                    $data[$code] = $textValue ?: $value;
                    $data[$code . '_id'] = $value;
                } else {
                    $data[$code] = $value;
                }
            }
        }

        $isVariant = $this->_applyVariantPrices($data, $product);
        // Checkout taxes a variant with the tax class of the parent
        $this->_applyTaxMode($data, $isVariant ? $this->getParentProduct($product) : $product);

        // The code of a product attribute starts with a letter, so the underscore prevents a clash
        $data = array_replace($data, self::_getComputedValues($data, (bool) $isInStock));
        // After the variant prices and the tax mode, which change both prices
        $data['_sale_price'] = self::getSalePrice($data['regular_price'], $data['final_price']);

        // Currency from store
        $data['currency'] = Mage::app()->getStore($this->_storeId)->getCurrentCurrencyCode();

        // Add parent product data for child products (simple products in configurable)
        if ($product->getTypeId() === 'simple') {
            $parentData = $this->_extractParentProductData($product);
            if ($parentData) {
                foreach ($parentData as $key => $value) {
                    $data['parent_' . $key] = $value;
                }
                if ($isVariant) {
                    // The parent price of this row is the price of the parent with the values of this child
                    foreach (self::VARIANT_PRICE_FIELDS as $field) {
                        $data['parent_' . $field] = $data[$field];
                    }
                }
            }
        }

        // Add feed config for transformers (Formats & Regional Settings)
        $data['_feed'] = [
            'price_decimals' => $this->_priceDecimals,
            'price_decimal_point' => $this->_priceDecimalPoint,
            'price_thousands_sep' => $this->_priceThousandsSep,
            'price_currency' => $this->_priceCurrency,
        ];

        return $data;
    }

    /**
     * Preload child-to-parent ID mappings for a batch of product IDs
     *
     * This avoids N+1 queries when processing simple products that belong to configurables.
     *
     * @param array<int> $productIds Product IDs to preload parent mappings for
     */
    public function preloadParentMappings(array $productIds): void
    {
        if (empty($productIds)) {
            return;
        }

        // Query catalog_product_super_link to get all child->parent mappings
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');
        $table = $resource->getTableName('catalog/product_super_link');

        $select = $adapter->select()
            ->from($table, ['product_id', 'parent_id'])
            ->where('product_id IN (?)', $productIds);

        $rows = $adapter->fetchPairs($select);

        foreach ($productIds as $productId) {
            // Mark all as checked (null = no parent, int = has parent)
            $this->_childParentMap[$productId] = isset($rows[$productId]) ? (int) $rows[$productId] : null;
        }
    }

    /**
     * Extract parent product data for child products
     *
     * Uses caching to avoid loading the same parent multiple times.
     *
     * @return array<string, mixed>|null Parent data or null if no parent
     */
    protected function _extractParentProductData(Mage_Catalog_Model_Product $product): ?array
    {
        $parent = $this->getParentProduct($product);
        if ($parent === null) {
            return null;
        }

        $parentId = (int) $parent->getId();
        if (array_key_exists($parentId, $this->_parentDataCache)) {
            return $this->_parentDataCache[$parentId];
        }

        // Extract parent data (subset of key attributes for fallback)
        $data = [];
        $data['entity_id'] = $parent->getId();
        $data['sku'] = $parent->getSku();
        $data['name'] = $parent->getName();
        $data['description'] = $parent->getDescription();
        $data['short_description'] = $parent->getShortDescription();
        $data['price'] = $parent->getFinalPrice();
        $data['final_price'] = $parent->getFinalPrice();
        $data['regular_price'] = $parent->getCrossedOutPrice() ?? $parent->getFinalPrice();
        $data['special_price'] = $parent->getSpecialPrice();
        $data['special_from_date'] = $parent->getSpecialFromDate();
        $data['special_to_date'] = $parent->getSpecialToDate();
        $data['sale_price_effective_date'] = Mage::helper('feedmanager/date')->toIso8601Range(
            $data['special_from_date'],
            $data['special_to_date'],
        );
        $data['url'] = $this->_getProductSeoUrl($parent);
        // Computed category keys, mirroring the child row assembly - without
        // these, parent_category_path never exists and use_parent=if_empty on
        // category-derived fields silently yields nothing for variant children.
        $data['category_ids'] = $parent->getCategoryIds();
        $data['category_names'] = $this->_getCategoryNames($parent);
        $data['category_path'] = $this->_getCategoryPath($parent);
        $data['image'] = $this->_getImageUrl($parent, 'image');
        $data['small_image'] = $data['thumbnail'] = $data['image'];

        $galleryImages = $this->_extractGallery ? $this->_getGalleryImages($parent) : [];
        $additionalImages = $this->_withoutMainImage($galleryImages, $data['image']);
        $data['gallery_images'] = $galleryImages;
        $data['additional_images'] = $additionalImages;
        $data['additional_images_csv'] = implode(',', $additionalImages);
        for ($i = 1; $i <= 10; $i++) {
            $data['image_' . $i] = $additionalImages[$i - 1] ?? null;
        }

        // Add common custom attributes
        foreach ($parent->getAttributes() as $attribute) {
            $code = $attribute->getAttributeCode();
            if (!isset($data[$code])) {
                $value = $parent->getData($code);
                // For select/multiselect, use option text as primary value
                if ($attribute->usesSource() && $value !== null && $value !== '') {
                    $textValue = $parent->getAttributeText($code);
                    $data[$code] = $textValue ?: $value;
                    $data[$code . '_id'] = $value;
                } else {
                    $data[$code] = $value;
                }
            }
        }

        $this->_applyTaxMode($data, $parent);
        $data = array_replace($data, self::_getComputedValues($data, Mage::helper('cataloginventory')->isInStock($parent)));

        // Cache the extracted data
        $this->_parentDataCache[$parentId] = $data;

        return $data;
    }

    /**
     * Write the prices that checkout charges for the child of a configurable product into its row.
     *
     * @param array<string, mixed> $data
     * @return bool false when the product is not the child of a configurable product
     */
    protected function _applyVariantPrices(array &$data, Mage_Catalog_Model_Product $product): bool
    {
        $prices = $this->_getVariantPrices($product);
        if ($prices === null) {
            return false;
        }

        unset($prices['catalog_price']);
        $data = array_replace($data, $prices);
        return true;
    }

    /**
     * The prices that checkout charges for the child of a configurable product, before the tax mode.
     *
     * Each price field is the same field of the parent plus the option prices of the values of the
     * child. Checkout ignores the price and the special price of the child.
     *
     * @return array<string, mixed>|null null when the product is not the child of a configurable product
     */
    protected function _getVariantPrices(Mage_Catalog_Model_Product $product): ?array
    {
        $parent = $this->getParentProduct($product);
        if ($parent === null || !$parent->isConfigurable()) {
            return null;
        }

        $prices = [];
        foreach ($this->_getVariantPriceBases($parent) as $field => $base) {
            if ($base === null) {
                $prices[$field] = null;
                continue;
            }
            [$price, $deltas] = $base;
            foreach ($deltas as $code => $deltaByValue) {
                $price += $deltaByValue[(string) $product->getData($code)] ?? 0.0;
            }
            $prices[$field] = max(0.0, $price);
        }
        /** @var Mage_Catalog_Model_Product_Type_Configurable_Price $priceModel */
        $priceModel = Mage_Catalog_Model_Product_Type::priceFactory(Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE);
        $crossedOutPrices = $priceModel->getVariantCrossedOutPrices($parent, [$product]);
        if (array_key_exists((int) $product->getId(), $crossedOutPrices)) {
            $prices['regular_price'] = $crossedOutPrices[(int) $product->getId()] ?? $prices['final_price'];
        }
        $prices['price'] = $prices['final_price'];
        $prices['special_from_date'] = $parent->getSpecialFromDate();
        $prices['special_to_date'] = $parent->getSpecialToDate();
        $prices['sale_price_effective_date'] = Mage::helper('feedmanager/date')->toIso8601Range(
            $prices['special_from_date'],
            $prices['special_to_date'],
        );

        return $prices;
    }

    /**
     * A copy of $model with the prices that checkout charges for $child, for a dynamic rule.
     * A dynamic rule reads the product model, not the row. $model is unchanged when $child has no configurable parent.
     */
    protected function _withVariantPrices(Mage_Catalog_Model_Product $model, Mage_Catalog_Model_Product $child): Mage_Catalog_Model_Product
    {
        $prices = $this->_getVariantPrices($child);
        if ($prices === null) {
            return $model;
        }

        return (clone $model)->addData([
            'price' => $prices['catalog_price'],
            'final_price' => $prices['final_price'],
            'special_price' => $prices['special_price'],
            'special_from_date' => $prices['special_from_date'],
            'special_to_date' => $prices['special_to_date'],
        ]);
    }

    /**
     * The prices of a configurable parent, each with the option prices that it gives.
     * The special price is null when the parent has none.
     *
     * @return array<string, array{0: float, 1: array<string, array<string, float>>}|null>
     */
    protected function _getVariantPriceBases(Mage_Catalog_Model_Product $parent): array
    {
        $parentId = (int) $parent->getId();
        if (isset($this->_variantPriceBasesCache[$parentId])) {
            return $this->_variantPriceBasesCache[$parentId];
        }

        /** @var Mage_Catalog_Model_Product_Type_Configurable $type */
        $type = $parent->getTypeInstance(true);
        $attributes = $type->getConfigurableAttributesAsArray($parent);
        /** @var Mage_Catalog_Model_Product_Type_Configurable_Price $priceModel */
        $priceModel = Mage_Catalog_Model_Product_Type::priceFactory(Mage_Catalog_Model_Product_Type::TYPE_CONFIGURABLE);
        $finalPrice = (float) $parent->getFinalPrice();
        $crossedOutPrice = $parent->getCrossedOutPrice();
        $catalogPrice = (float) $parent->getPrice();
        $specialPrice = $parent->getSpecialPrice();
        // Only the final price takes the catalog price rules, as at checkout
        $finalBase = [$finalPrice, $priceModel->getVariantPriceDeltas($attributes, $finalPrice, $parent)];

        return $this->_variantPriceBasesCache[$parentId] = [
            'final_price' => $finalBase,
            // A dynamic rule reads the price of the catalog, which the crossed-out price does not change
            'catalog_price' => [$catalogPrice, $priceModel->getVariantPriceDeltas($attributes, $catalogPrice)],
            // With no crossed-out price, a variant shows no reduction either
            'regular_price' => $crossedOutPrice === null
                ? $finalBase
                : [(float) $crossedOutPrice, $priceModel->getVariantPriceDeltas($attributes, (float) $crossedOutPrice)],
            'special_price' => is_numeric($specialPrice)
                ? [(float) $specialPrice, $priceModel->getVariantPriceDeltas($attributes, (float) $specialPrice)]
                : null,
        ];
    }

    /**
     * Convert the prices in a product row to the tax mode of the feed.
     *
     * This runs before the transformers, so a transformer receives a correct price.
     *
     * @param array<string, mixed> $data
     */
    protected function _applyTaxMode(array &$data, Mage_Catalog_Model_Product $product): void
    {
        foreach (self::TAXED_PRICE_FIELDS as $field) {
            if (isset($data[$field]) && is_numeric($data[$field])) {
                $data[$field] = $this->_taxAdjuster->adjust($product, $data[$field]);
            }
        }
    }

    /**
     * Get source value based on mapping type
     *
     * @param array<string, mixed> $config Field configuration
     * @param array<string, mixed> $rawData
     */
    protected function _getSourceValue(array $config, array $rawData, Mage_Catalog_Model_Product $product): mixed
    {
        $sourceType = $config['source_type'];
        $sourceValue = $config['source_value'];
        $useParentMode = (string) ($config['use_parent'] ?? '');

        return match ($sourceType) {
            self::SOURCE_TYPE_ATTRIBUTE => self::getValueWithParentMode($sourceValue, $rawData, $useParentMode),
            self::SOURCE_TYPE_STATIC => $sourceValue,
            self::SOURCE_TYPE_RULE => $this->_evaluateRuleWithParentMode($sourceValue, $rawData, $product, $useParentMode),
            self::SOURCE_TYPE_COMBINED => $this->_evaluateCombined($sourceValue, $this->_withParentMode($rawData, $useParentMode)),
            self::SOURCE_TYPE_TAXONOMY => $this->_getTaxonomyForProduct($sourceValue, $product, $useParentMode),
            default => null,
        };
    }

    /**
     * Evaluate a dynamic rule-based source with parent-mode support.
     *
     * Rules evaluate against a product MODEL. For variant children that inherit
     * pricing (etc.) from their parent, "if_empty" re-evaluates the rule against
     * the loaded parent model when the child evaluation produced nothing;
     * "always" evaluates the parent first. Without this, rule sources silently
     * ignored use_parent while attribute sources honoured it.
     *
     * @param array<string, mixed> $rawData
     */
    protected function _evaluateRuleWithParentMode(string $ruleCode, array $rawData, Mage_Catalog_Model_Product $product, string $useParentMode): mixed
    {
        if ($useParentMode === 'always') {
            $parent = $this->getParentProduct($product);
            if ($parent !== null) {
                // Strict parent semantics: when a parent exists its result IS
                // the answer, even when empty. Configurable storefront pricing
                // ignores child specials entirely, so falling back to the
                // child here would advertise sales the customer never gets.
                return $this->_evaluateRule($ruleCode, $rawData, $this->_withVariantPrices($parent, $product));
            }
            return $this->_evaluateRule($ruleCode, $rawData, $product);
        }

        $value = $this->_evaluateRule($ruleCode, $rawData, $this->_withVariantPrices($product, $product));
        if ($useParentMode === 'if_empty' && ($value === null || $value === '')) {
            $parent = $this->getParentProduct($product);
            if ($parent !== null) {
                return $this->_evaluateRule($ruleCode, $rawData, $this->_withVariantPrices($parent, $product));
            }
        }
        return $value;
    }

    /** @var array<int, Mage_Catalog_Model_Product|null> Parent product models keyed by parent ID */
    protected array $_parentModelCache = [];

    /**
     * Load (and cache) the configurable parent model for a child product.
     * Rule conditions validate against a product MODEL, so parent fallback
     * for rule sources needs the parent model, not the parent_* raw keys.
     */
    public function getParentProduct(Mage_Catalog_Model_Product $product): ?Mage_Catalog_Model_Product
    {
        $childId = (int) $product->getId();
        if (array_key_exists($childId, $this->_childParentMap)) {
            $parentId = $this->_childParentMap[$childId];
        } else {
            $parentIds = Mage::getModel('catalog/product_type_configurable')->getParentIdsByChild($childId);
            $parentId = empty($parentIds) ? null : (int) $parentIds[0];
            $this->_childParentMap[$childId] = $parentId;
        }
        if ($parentId === null) {
            return null;
        }
        if (!array_key_exists($parentId, $this->_parentModelCache)) {
            $parent = Mage::getModel('catalog/product')->setStoreId($this->_storeId)->load($parentId);
            // The feed collection reads its prices for this customer group, so the parent gets the same catalog price rules
            $parent->setCustomerGroupId(Mage::helper('customer')->getCurrentGroupId());
            $this->_parentModelCache[$parentId] = $parent->getId() ? $parent : null;
        }
        return $this->_parentModelCache[$parentId];
    }

    /**
     * Evaluate a dynamic rule-based source
     *
     * @param array<string, mixed> $rawData
     */
    protected function _evaluateRule(string $ruleCode, array $rawData, Mage_Catalog_Model_Product $product): mixed
    {
        // Load the rule by code
        $rule = Mage::getModel('feedmanager/dynamicRule')->loadByCode($ruleCode);

        if (!$rule->getId() || !$rule->getIsEnabled()) {
            return null;
        }

        // Create evaluator and evaluate
        $evaluator = new Maho_FeedManager_Model_DynamicRule_Evaluator($rule);
        return $evaluator->evaluate($rawData, $product);
    }

    /**
     * Apply the parent mode to every row key.
     *
     * A combined source reads the row directly and never calls getValueWithParentMode(),
     * so the row must already hold the resolved values.
     *
     * @param array<string, mixed> $rawData
     * @return array<string, mixed>
     */
    protected function _withParentMode(array $rawData, string $useParentMode): array
    {
        if ($useParentMode !== 'if_empty' && $useParentMode !== 'always') {
            return $rawData;
        }

        $resolved = $rawData;
        foreach (array_keys($rawData) as $key) {
            if (str_starts_with((string) $key, 'parent_')) {
                continue;
            }
            $resolved[$key] = self::getValueWithParentMode((string) $key, $rawData, $useParentMode);
        }

        return $resolved;
    }

    /**
     * Evaluate a combined source (template-based)
     *
     * @param array<string, mixed> $rawData
     */
    protected function _evaluateCombined(string $template, array $rawData): string
    {
        // Use the combine_fields transformer
        return (string) Maho_FeedManager_Model_Transformer::apply(
            '',
            'combine_fields',
            ['template' => $template],
            $rawData,
        );
    }

    /**
     * Evaluate conditions for including an attribute
     *
     * @param list<MappingCondition> $conditions
     * @param array<string, mixed> $rawData
     */
    protected function _evaluateConditions(array $conditions, array $rawData): bool
    {
        foreach ($conditions as $condition) {
            $field = $condition['field'] ?? '';
            $operator = $condition['operator'] ?? 'eq';
            $value = $condition['value'] ?? '';

            $fieldValue = $rawData[$field] ?? null;

            $result = match ($operator) {
                'eq' => (string) $fieldValue === $value,
                'neq' => (string) $fieldValue !== $value,
                'empty' => empty($fieldValue),
                'not_empty' => !empty($fieldValue),
                'gt' => is_numeric($fieldValue) && $fieldValue > $value,
                'lt' => is_numeric($fieldValue) && $fieldValue < $value,
                default => true,
            };

            if (!$result) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get product SEO URL using url_key
     */
    protected function _getProductSeoUrl(Mage_Catalog_Model_Product $product): string
    {
        // Null means a feed created before the setting existed. The default excludes the category.
        if (($this->_feed->getExcludeCategoryUrl() ?? 1) === 0) {
            $product->setStoreId($this->_storeId);
            $product->unsetData('url');
            $product->unsetData('request_path');

            // The url model drops the category segment, because a feed product has no category
            // context. Load the product and category rewrite here instead. If the store has no
            // such rewrite, keep the plain product URL. The url model would answer with a
            // catalog/product/view query URL.
            $categoryId = $this->_getDeepestCategoryId($product);
            if ($categoryId !== null) {
                $rewrite = Mage::getModel('core/url_rewrite')
                    ->setStoreId($this->_storeId)
                    ->loadByIdPath(sprintf('product/%d/%d', (int) $product->getId(), $categoryId));
                if ($rewrite->getId()) {
                    $product->setRequestPath($rewrite->getRequestPath());
                }
            }

            return $product->getProductUrl();
        }

        $urlKey = $product->getUrlKey();
        if ($urlKey) {
            $suffix = Mage::getStoreConfig('catalog/seo/product_url_suffix', $this->_storeId);
            // Use web URL type to avoid index.php
            $baseUrl = Mage::app()->getStore($this->_storeId)->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_WEB);
            return $baseUrl . $urlKey . $suffix;
        }

        // Fallback to standard URL if no url_key
        return $product->getProductUrl();
    }

    protected function _getImageUrl(Mage_Catalog_Model_Product $product, string $imageType): string
    {
        try {
            $image = $product->getData($imageType);
            if ($image && $image !== 'no_selection') {
                return $this->_getProductImageUrl($image);
            }
        } catch (Exception) {
            // Silent fail
        }

        return '';
    }

    /**
     * The URL of a product image file in the media of the feed store.
     */
    protected function _getProductImageUrl(string $file): string
    {
        return Mage::app()->getStore($this->_storeId)->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_MEDIA) . 'catalog/product/' . ltrim($file, '/');
    }

    /**
     * Get all media gallery images in gallery order. The list includes the main image.
     *
     * @return array<int, string>
     */
    protected function _getGalleryImages(Mage_Catalog_Model_Product $product): array
    {
        $images = [];

        // Force-load the media_gallery backend (collections don't trigger it).
        if ($product->getData('media_gallery') === null) {
            $attr = $product->getResource()->getAttribute('media_gallery');
            if ($attr) {
                $attr->getBackend()->afterLoad($product);
            }
        }

        try {
            $gallery = $product->getMediaGalleryImages();
            if ($gallery && $gallery->getSize() > 0) {
                foreach ($gallery as $image) {
                    $file = $image->getFile();
                    if (is_string($file) && $file !== '') {
                        $images[] = $this->_getProductImageUrl($file);
                    }
                }
            }
        } catch (Exception) {
            // Silent fail - gallery may not be loaded
        }

        // Fallback: try to build URLs from media_gallery attribute
        if (empty($images)) {
            $mediaGallery = $product->getData('media_gallery');
            if (is_array($mediaGallery) && isset($mediaGallery['images'])) {
                foreach ($mediaGallery['images'] as $img) {
                    if (isset($img['file']) && empty($img['disabled'])) {
                        $images[] = $this->_getProductImageUrl($img['file']);
                    }
                }
            }
        }

        return $images;
    }

    /**
     * Drop the main image from a gallery list
     *
     * additional_image_link must not duplicate the main image_link URL.
     *
     * @param array<int, string> $galleryImages
     * @return array<int, string>
     */
    protected function _withoutMainImage(array $galleryImages, string $mainImageUrl): array
    {
        if ($mainImageUrl === '') {
            return $galleryImages;
        }

        return array_values(array_filter($galleryImages, fn(string $url): bool => $url !== $mainImageUrl));
    }

    /**
     * Load all categories into static cache (one-time operation)
     *
     * This is called once per feed generation and caches all category data
     * to avoid loading individual category models.
     */
    protected function _ensureCategoryCache(): void
    {
        $storeId = $this->_storeId ?: 0;

        if (self::$_categoriesCacheStoreId === $storeId) {
            return;
        }

        // Clear cache when store context changes to avoid cross-store data leakage
        self::$_categoryCache = [];

        // Load all categories with a single query
        $resource = Mage::getSingleton('core/resource');
        $adapter = $resource->getConnection('core_read');

        // Get category entity_id, name (from varchar table), and path
        $categoryTable = $resource->getTableName('catalog/category');
        $varcharTable = $resource->getTableName('catalog_category_entity_varchar');
        $eavAttribute = Mage::getSingleton('eav/config')
            ->getAttribute(Mage_Catalog_Model_Category::ENTITY, 'name');
        $nameAttributeId = $eavAttribute->getId();

        // Query category data with name (prefer store-specific, fall back to default)
        $select = $adapter->select()
            ->from(['c' => $categoryTable], ['entity_id', 'path'])
            ->joinLeft(
                ['cv_store' => $varcharTable],
                $adapter->quoteInto(
                    'cv_store.entity_id = c.entity_id AND cv_store.attribute_id = ? AND cv_store.store_id = ' . (int) $storeId,
                    $nameAttributeId,
                ),
                [],
            )
            ->joinLeft(
                ['cv_default' => $varcharTable],
                $adapter->quoteInto(
                    'cv_default.entity_id = c.entity_id AND cv_default.attribute_id = ? AND cv_default.store_id = 0',
                    $nameAttributeId,
                ),
                [],
            )
            ->columns(['name' => new Maho\Db\Expr('COALESCE(cv_store.value, cv_default.value)')]);

        $rows = $adapter->fetchAll($select);

        foreach ($rows as $row) {
            self::$_categoryCache[(int) $row['entity_id']] = [
                'name' => (string) ($row['name'] ?? ''),
                'path' => (string) $row['path'],
            ];
        }

        self::$_categoriesCacheStoreId = $storeId;
    }

    /**
     * Get category name from cache
     */
    protected function _getCategoryName(int $categoryId): string
    {
        $this->_ensureCategoryCache();
        return self::$_categoryCache[$categoryId]['name'] ?? '';
    }

    /**
     * Get category path from cache
     */
    protected function _getCategoryPathData(int $categoryId): string
    {
        $this->_ensureCategoryCache();
        return self::$_categoryCache[$categoryId]['path'] ?? '';
    }

    /**
     * Get category names for product
     *
     * @return list<string>
     */
    protected function _getCategoryNames(Mage_Catalog_Model_Product $product): array
    {
        $this->_ensureCategoryCache();
        $names = [];
        $categoryIds = $product->getCategoryIds();

        foreach ($categoryIds as $categoryId) {
            $catId = (int) $categoryId;
            if (isset(self::$_categoryCache[$catId]) && self::$_categoryCache[$catId]['name'] !== '') {
                $names[] = self::$_categoryCache[$catId]['name'];
            }
        }

        return $names;
    }

    /**
     * Get deepest category path
     */
    protected function _getCategoryPath(Mage_Catalog_Model_Product $product): string
    {
        $this->_ensureCategoryCache();
        $categoryIds = $product->getCategoryIds();
        if (empty($categoryIds)) {
            return '';
        }

        $deepestPath = '';
        $maxDepth = 0;

        foreach ($categoryIds as $categoryId) {
            $catId = (int) $categoryId;
            if (!isset(self::$_categoryCache[$catId])) {
                continue;
            }

            $pathIds = explode('/', self::$_categoryCache[$catId]['path']);
            $depth = count($pathIds);

            if ($depth > $maxDepth) {
                $maxDepth = $depth;
                $pathNames = [];
                foreach ($pathIds as $pathId) {
                    $pId = (int) $pathId;
                    if ($pId > 1 && isset(self::$_categoryCache[$pId])) { // Skip root category
                        $pathNames[] = self::$_categoryCache[$pId]['name'];
                    }
                }
                $deepestPath = implode(' > ', $pathNames);
            }
        }

        return $deepestPath;
    }

    /**
     * Get the deepest category the product belongs to
     */
    protected function _getDeepestCategoryId(Mage_Catalog_Model_Product $product): ?int
    {
        $this->_ensureCategoryCache();

        $deepestId = null;
        $maxDepth = 0;

        foreach ($product->getCategoryIds() as $categoryId) {
            $catId = (int) $categoryId;
            if (!isset(self::$_categoryCache[$catId])) {
                continue;
            }

            $depth = count(explode('/', self::$_categoryCache[$catId]['path']));
            if ($depth > $maxDepth) {
                $maxDepth = $depth;
                $deepestId = $catId;
            }
        }

        return $deepestId;
    }

    /**
     * Get mapped platform category
     */
    protected function _getMappedCategory(Mage_Catalog_Model_Product $product): ?string
    {
        $this->_ensureCategoryCache();
        $categoryIds = $product->getCategoryIds();

        // Try to find a mapped category, preferring deeper categories
        $bestMatch = null;
        $bestDepth = 0;

        foreach ($categoryIds as $categoryId) {
            $catId = (int) $categoryId;
            if (isset($this->_categoryMappings[$catId]) && isset(self::$_categoryCache[$catId])) {
                $depth = count(explode('/', self::$_categoryCache[$catId]['path']));

                if ($depth > $bestDepth) {
                    $bestDepth = $depth;
                    $bestMatch = $this->_categoryMappings[$catId];
                }
            }
        }

        return $bestMatch;
    }

    /**
     * Get taxonomy path for a product from a specific platform's mappings
     *
     * @param string $platform Platform code (google, facebook, pinterest, bing)
     * @param Mage_Catalog_Model_Product $product Product to get taxonomy for
     * @return string|null Taxonomy path or null if no mapping found
     */
    protected function _getTaxonomyForProduct(
        string $platform,
        Mage_Catalog_Model_Product $product,
        string $useParentMode = '',
    ): ?string {
        if (empty($platform)) {
            return null;
        }

        // Load mappings for this platform if not cached (with depths for performance)
        if (!isset($this->_taxonomyMappingsByPlatform[$platform])) {
            $this->_taxonomyMappingsByPlatform[$platform] = [];

            $collection = Mage::getResourceModel('feedmanager/categoryMapping_collection')
                ->addFieldToFilter('platform', $platform);

            // Get all category IDs that have mappings
            $categoryIds = [];
            $mappingData = [];
            foreach ($collection as $mapping) {
                $catId = $mapping->getCategoryId();
                $categoryIds[] = $catId;
                $mappingData[$catId] = $mapping->getPlatformCategoryId();
            }

            // Load category depths in a single query instead of per-product
            if (!empty($categoryIds)) {
                $resource = Mage::getSingleton('core/resource');
                $adapter = $resource->getConnection('core_read');
                $table = $resource->getTableName('catalog/category');

                $select = $adapter->select()
                    ->from($table, ['entity_id', 'path'])
                    ->where('entity_id IN (?)', $categoryIds);

                $categoryPaths = $adapter->fetchPairs($select);

                foreach ($mappingData as $catId => $taxonomyPath) {
                    $depth = isset($categoryPaths[$catId])
                        ? count(explode('/', $categoryPaths[$catId]))
                        : 0;
                    $this->_taxonomyMappingsByPlatform[$platform][$catId] = [
                        'path' => $taxonomyPath,
                        'depth' => $depth,
                    ];
                }
            }
        }

        $mappings = $this->_taxonomyMappingsByPlatform[$platform];
        if (empty($mappings)) {
            return null;
        }

        if ($useParentMode === 'always') {
            return $this->_findTaxonomyForParentCategories($mappings, $product);
        }

        $bestMatch = $this->_findBestTaxonomyMatch($mappings, $product->getCategoryIds());

        if ($bestMatch === null && $useParentMode === 'if_empty') {
            $bestMatch = $this->_findTaxonomyForParentCategories($mappings, $product);
        }

        return $bestMatch;
    }

    /**
     * @param array<int, array{path:string, depth:int}> $mappings
     * @param array<int|string> $categoryIds
     */
    protected function _findBestTaxonomyMatch(array $mappings, array $categoryIds): ?string
    {
        $bestMatch = null;
        $bestDepth = 0;
        foreach ($categoryIds as $categoryId) {
            if (isset($mappings[$categoryId])) {
                $mapping = $mappings[$categoryId];
                if ($mapping['depth'] > $bestDepth) {
                    $bestDepth = $mapping['depth'];
                    $bestMatch = $mapping['path'];
                }
            }
        }
        return $bestMatch;
    }

    /**
     * @param array<int, array{path:string, depth:int}> $mappings
     */
    protected function _findTaxonomyForParentCategories(array $mappings, Mage_Catalog_Model_Product $child): ?string
    {
        $parentId = $this->_getParentId($child);
        if ($parentId === null) {
            return null;
        }

        if (!isset($this->_parentCategoryIdsCache[$parentId])) {
            $resource = Mage::getSingleton('core/resource');
            $adapter = $resource->getConnection('core_read');
            $this->_parentCategoryIdsCache[$parentId] = $adapter->fetchCol(
                $adapter->select()
                    ->from($resource->getTableName('catalog/category_product'), 'category_id')
                    ->where('product_id = ?', $parentId),
            );
        }

        return $this->_findBestTaxonomyMatch($mappings, $this->_parentCategoryIdsCache[$parentId]);
    }

    /**
     * Get platform-specific category attribute name
     */
    protected function _getCategoryAttributeName(): string
    {
        $platform = $this->_feed->getPlatform();

        return match ($platform) {
            'google' => 'google_product_category',
            'facebook' => 'google_product_category', // Facebook also uses Google taxonomy
            default => 'category',
        };
    }

    /**
     * Get parent product ID for simple products in configurable
     */
    protected function _getParentId(Mage_Catalog_Model_Product $product): ?int
    {
        $childId = (int) $product->getId();

        if (array_key_exists($childId, $this->_childParentMap)) {
            return $this->_childParentMap[$childId];
        }

        $parentIds = Mage::getModel('catalog/product_type_configurable')
            ->getParentIdsByChild($childId);
        $parentId = empty($parentIds) ? null : (int) $parentIds[0];
        $this->_childParentMap[$childId] = $parentId;

        return $parentId;
    }

    /**
     * Get source type options for dropdown
     *
     * @return array<string, string>
     */
    public static function getSourceTypeOptions(): array
    {
        $helper = Mage::helper('feedmanager');
        return [
            '' => $helper->__('-- Select Type --'),
            self::SOURCE_TYPE_ATTRIBUTE => $helper->__('Product Attribute'),
            self::SOURCE_TYPE_STATIC => $helper->__('Static Value'),
            self::SOURCE_TYPE_RULE => $helper->__('Dynamic Rule'),
            self::SOURCE_TYPE_COMBINED => $helper->__('Combined Fields'),
            self::SOURCE_TYPE_TAXONOMY => $helper->__('Category Taxonomy'),
        ];
    }

    /**
     * Get available taxonomy platforms for dropdown
     * Uses Platform model for consistency with Category Mapping screen,
     * plus any custom platforms from existing category mappings
     *
     * @return array<string, string>
     */
    public static function getTaxonomyPlatformOptions(): array
    {
        // Get platforms from registered adapters (same as Category Mapping screen)
        $options = Maho_FeedManager_Model_Platform::getPlatformOptions();

        // Add any custom platforms from existing category mappings
        try {
            $resource = Mage::getSingleton('core/resource');
            $adapter = $resource->getConnection('core_read');
            $table = $resource->getTableName('feedmanager/category_mapping');

            $customPlatforms = $adapter->fetchCol(
                $adapter->select()
                    ->distinct()
                    ->from($table, ['platform'])
                    ->where('platform NOT IN (?)', array_keys($options)),
            );

            foreach ($customPlatforms as $platform) {
                $options[$platform] = ucfirst($platform);
            }
        } catch (Exception) {
            // Silently fail if table doesn't exist yet
        }

        return $options;
    }

    /**
     * The current price when it is lower than the regular price, otherwise an empty string.
     *
     * Compares at two decimals, as the Current Price transformer does.
     */
    public static function getSalePrice(float|int|string|null $regularPrice, float|int|string|null $finalPrice): string
    {
        $finalPrice = round((float) $finalPrice, 2);

        return $finalPrice > 0 && $finalPrice < round((float) $regularPrice, 2)
            ? number_format($finalPrice, 2, '.', '')
            : '';
    }

    /**
     * The values that a product and its parent both have.
     *
     * @param array<string, mixed> $data Product row
     * @return array<string, mixed>
     */
    protected static function _getComputedValues(array $data, bool $isInStock): array
    {
        return [
            '_availability' => $isInStock ? 'in stock' : 'out of stock',
            '_availability_underscore' => $isInStock ? 'in_stock' : 'out_of_stock',
            '_identifier_exists' => self::_getIdentifierExists($data),
            // An item template writes other values into an empty gtin and mpn
            '_gtin' => $data['gtin'] ?? null,
            '_mpn' => $data['mpn'] ?? null,
        ];
    }

    /**
     * @param array<string, mixed> $data Product row
     */
    protected static function _getIdentifierExists(array $data): string
    {
        return trim((string) ($data['gtin'] ?? '')) !== '' || trim((string) ($data['mpn'] ?? '')) !== '' ? 'yes' : 'no';
    }

    /**
     * Get valid special price considering date restrictions
     *
     * Returns the special price only if:
     * - It exists and is greater than 0
     * - Current date is within the special_from_date and special_to_date range (if set)
     *
     * @param array<string, mixed> $productData Product data array containing special_price, special_from_date, special_to_date
     * @return float|null The valid special price or null if invalid/expired
     */
    public static function getValidSpecialPrice(array $productData): ?float
    {
        $specialPrice = $productData['special_price'] ?? null;

        // No special price or zero
        if ($specialPrice === null || $specialPrice === '' || (float) $specialPrice <= 0) {
            return null;
        }

        $specialPrice = (float) $specialPrice;
        $now = strtotime('today');

        // Check from_date
        $fromDate = $productData['special_from_date'] ?? null;
        if ($fromDate && strtotime($fromDate) > $now) {
            return null; // Special price hasn't started yet
        }

        // Check to_date
        $toDate = $productData['special_to_date'] ?? null;
        if ($toDate && strtotime($toDate) < $now) {
            return null; // Special price has expired
        }

        return $specialPrice;
    }

    /**
     * Get attribute value with optional parent fallback
     *
     * If the child value is empty and use_parent_fallback is true,
     * returns the parent value instead.
     *
     * @param array<string, mixed> $productData Product data array (should contain both attribute and parent_attribute)
     * @param bool $useParentFallback Whether to fall back to parent value if empty
     * @return mixed The attribute value (child or parent)
     */
    public static function getValueWithParentFallback(string $attribute, array $productData, bool $useParentFallback): mixed
    {
        $value = $productData[$attribute] ?? null;

        // If value exists and is not empty, use it
        if ($value !== null && $value !== '') {
            return $value;
        }

        // If fallback is disabled, return the empty value
        if (!$useParentFallback) {
            return $value;
        }

        // Try parent value
        $parentKey = 'parent_' . $attribute;
        return $productData[$parentKey] ?? null;
    }

    /**
     * Get attribute value with parent mode
     *
     * Supports three modes:
     * - "" (empty): Use child value only
     * - "if_empty": Use child value if present, fall back to parent if empty
     * - "always": Always use parent value
     *
     * @param array<string, mixed> $productData Product data array (should contain both attribute and parent_attribute)
     * @param string $useParentMode The parent mode: "", "if_empty", or "always"
     * @return mixed The attribute value
     */
    public static function getValueWithParentMode(string $attribute, array $productData, string $useParentMode): mixed
    {
        // Guard against empty attribute code
        if ($attribute === '') {
            return null;
        }

        // The text "no" is not empty, so the parent mode applies to the two values behind it
        if ($attribute === '_identifier_exists' && $useParentMode !== '') {
            return self::_getIdentifierExists([
                'gtin' => self::getValueWithParentMode('_gtin', $productData, $useParentMode),
                'mpn' => self::getValueWithParentMode('_mpn', $productData, $useParentMode),
            ]);
        }

        $parentKey = 'parent_' . $attribute;

        // "always" mode: always use parent value
        if ($useParentMode === 'always') {
            return $productData[$parentKey] ?? $productData[$attribute] ?? null;
        }

        $value = $productData[$attribute] ?? null;

        // "if_empty" mode: fall back to parent when child is empty
        if ($useParentMode === 'if_empty' && ($value === null || $value === '')) {
            return $productData[$parentKey] ?? null;
        }

        // Default (empty mode): use child value only
        return $value;
    }

    /**
     * Replace the mappings with the CSV or JSON definition the merchant built.
     */
    public function applyBuilderDefinitions(): self
    {
        $format = (string) $this->_feed->getFileFormat();

        if ($format === 'csv' && $this->_feed->getCsvColumns()) {
            $columns = Mage::helper('core')->jsonDecode((string) $this->_feed->getCsvColumns());
            if (is_array($columns) && $columns !== []) {
                $this->setMappingsFromCsvColumns($columns);
            }
        } elseif (in_array($format, ['json', 'jsonl'], true) && $this->_feed->getJsonStructure()) {
            $structure = Mage::helper('core')->jsonDecode((string) $this->_feed->getJsonStructure());
            if (is_array($structure) && $structure !== []) {
                $this->setMappingsFromJsonStructure($structure);
            }
        }

        return $this;
    }

    /**
     * Set mappings from CSV builder column definitions
     *
     * @param list<CsvColumn> $columns
     */
    public function setMappingsFromCsvColumns(array $columns): self
    {
        $this->_mappings = [];

        foreach ($columns as $column) {
            $name = $column['name'] ?? '';
            if (!$name) {
                continue;
            }

            $transformers = [];
            if (!empty($column['transformers'])) {
                $transformers = Maho_FeedManager_Model_Transformer::parseChainString($column['transformers']);
            }

            $this->_mappings[$name] = [
                'source_type' => $column['source_type'] ?? self::SOURCE_TYPE_ATTRIBUTE,
                'source_value' => $column['source_value'] ?? '',
                'transformers' => $transformers,
                'conditions' => [],
                'use_parent' => (string) ($column['use_parent'] ?? ''),
            ];
        }

        return $this;
    }

    /**
     * Set mappings from JSON builder structure definition
     *
     * @param array<string, array<string, mixed>> $structure
     */
    public function setMappingsFromJsonStructure(array $structure): self
    {
        $this->_mappings = [];
        $this->_buildMappingsFromJsonStructure($structure, '');
        return $this;
    }

    /**
     * Recursively build mappings from JSON structure
     *
     * @param array<string, array<string, mixed>> $structure
     */
    protected function _buildMappingsFromJsonStructure(array $structure, string $prefix): void
    {
        foreach ($structure as $key => $config) {
            $fullKey = $prefix ? "{$prefix}.{$key}" : $key;
            $type = $config['type'] ?? 'string';

            if ($type === 'object' && isset($config['properties'])) {
                // Recurse into nested objects
                $this->_buildMappingsFromJsonStructure($config['properties'], $fullKey);
            } elseif ($type === 'array' && isset($config['items'])) {
                // Handle array items
                $this->_mappings["{$fullKey}[]"] = [
                    'source_type' => $config['items']['source_type'] ?? self::SOURCE_TYPE_ATTRIBUTE,
                    'source_value' => $config['items']['source_value'] ?? '',
                    'transformers' => [],
                    'conditions' => [],
                    'json_type' => $config['items']['type'] ?? 'string',
                ];
            } else {
                $transformers = [];
                if (!empty($config['transformers'])) {
                    $transformers = Maho_FeedManager_Model_Transformer::parseChainString($config['transformers']);
                }

                $this->_mappings[$fullKey] = [
                    'source_type' => $config['source_type'] ?? self::SOURCE_TYPE_ATTRIBUTE,
                    'source_value' => $config['source_value'] ?? '',
                    'transformers' => $transformers,
                    'conditions' => [],
                    'json_type' => $type,
                ];
            }
        }
    }

    /**
     * Map product to JSON structure format.
     *
     * In a JSONL feed a missing value stays null, because a platform transform reads an empty string as a value:
     * OpenAI gives the gender "unisex" for it.
     *
     * @param array<string, array<string, mixed>> $structure
     * @return array<string, mixed>
     */
    public function mapProductToJsonStructure(Mage_Catalog_Model_Product $product, array $structure): array
    {
        $isJsonl = $this->_feed->getFileFormat() === 'jsonl';
        $data = $this->_buildJsonObject($structure, $this->extractProductData($product), $product, $isJsonl);

        return $isJsonl && $this->_platform ? $this->_platform->transformProductData($data) : $data;
    }

    /**
     * Build JSON object from structure definition
     *
     * @param array<string, array<string, mixed>> $structure
     * @param array<string, mixed> $rawData
     * @return array<string, mixed>
     */
    protected function _buildJsonObject(array $structure, array $rawData, Mage_Catalog_Model_Product $product, bool $keepNull = false): array
    {
        $result = [];

        foreach ($structure as $key => $config) {
            $type = $config['type'] ?? 'string';

            if ($type === 'object' && isset($config['properties'])) {
                $result[$key] = $this->_buildJsonObject($config['properties'], $rawData, $product, $keepNull);
            } elseif ($type === 'array') {
                // For now, handle simple arrays from comma-separated values or media gallery
                $value = $this->_getSourceValue($config['items'] ?? $config, $rawData, $product);
                if (is_array($value)) {
                    $result[$key] = $value;
                } elseif (is_string($value) && str_contains($value, ',')) {
                    $result[$key] = array_map(trim(...), explode(',', $value));
                } else {
                    $result[$key] = $value ? [$value] : [];
                }
            } else {
                // The property name is what names the platform field here, so it carries the
                // measure declaration the same way the element tag does for XML.
                $fieldConfig = $config + ['field' => (string) $key];
                $value = $this->resolveFieldValue($fieldConfig, $rawData, $product);

                // Cast to appropriate type
                if ($keepNull && ($value === null || ($value === '' && $type !== 'string'))) {
                    $result[$key] = null;
                } elseif ($type === 'number') {
                    // A measure carries its unit ("2.5 kg"), or is empty when the store declares
                    // none. A cast would strip the unit, or publish 0 for a missing value.
                    $isMeasure = $this->_getUnitSpec($fieldConfig)[0] !== '';
                    $result[$key] = match (true) {
                        is_numeric($value) => (float) $value,
                        $isMeasure => $value,
                        $value === null || $value === '' => null,
                        default => (float) $value,
                    };
                } elseif ($type === 'boolean') {
                    // A Yes/No attribute gives its translated label
                    $result[$key] = $value !== Mage::helper('eav')->__('No')
                        && (filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? (bool) $value);
                } else {
                    $result[$key] = (string) $value;
                }
            }
        }

        return $result;
    }

    /**
     * Map product to XML structure format
     *
     * @param Mage_Catalog_Model_Product $product Product to map
     * @param list<array<string, mixed>> $structure XML structure definition (array of elements)
     * @param string $itemTag Tag name for item wrapper (empty = no wrapper)
     * @param int $indent Indentation level
     * @return string XML string for this product
     */
    public function mapProductToXmlStructure(
        Mage_Catalog_Model_Product $product,
        array $structure,
        string $itemTag = 'item',
        int $indent = 0,
    ): string {
        $rawData = $this->extractProductData($product);
        $indentStr = str_repeat('    ', $indent);
        $xml = '';

        if ($itemTag) {
            $xml .= $indentStr . '<' . $itemTag . ">\n";
        }

        $xml .= $this->_buildXmlElements($structure, $rawData, $product, $indent + ($itemTag ? 1 : 0));

        if ($itemTag) {
            $xml .= $indentStr . '</' . $itemTag . ">\n";
        }

        return $xml;
    }

    /**
     * Build XML elements from structure definition
     *
     * @param list<array<string, mixed>> $structure
     * @param array<string, mixed> $rawData
     */
    protected function _buildXmlElements(array $structure, array $rawData, Mage_Catalog_Model_Product $product, int $indent = 0): string
    {
        $xml = '';
        $indentStr = str_repeat('    ', $indent);

        foreach ($structure as $config) {
            $tag = $config['tag'] ?? 'element';
            $cdata = !empty($config['cdata']);
            $optional = !empty($config['optional']);

            // Handle nested elements (groups)
            if (isset($config['children']) && !empty($config['children'])) {
                $xml .= $indentStr . '<' . $tag . ">\n";
                $xml .= $this->_buildXmlElements($config['children'], $rawData, $product, $indent + 1);
                $xml .= $indentStr . '</' . $tag . ">\n";
                continue;
            }

            // Leaf element - get value
            $value = $this->resolveFieldValue($config, $rawData, $product);

            // Skip optional empty values
            if ($optional && ($value === null || $value === '')) {
                continue;
            }

            // Convert arrays to comma-separated string
            if (is_array($value)) {
                $value = implode(',', array_filter($value, fn(mixed $v): bool => $v !== null && $v !== ''));
            }

            // Build XML element
            $valueStr = self::removeControlCharacters((string) ($value ?? ''));
            if ($cdata) {
                $valueStr = str_replace(']]>', ']]]]><![CDATA[>', $valueStr);
                $xml .= $indentStr . '<' . $tag . '><![CDATA[' . $valueStr . ']]></' . $tag . ">\n";
            } else {
                $xml .= $indentStr . '<' . $tag . '>' . htmlspecialchars($valueStr) . '</' . $tag . ">\n";
            }
        }

        return $xml;
    }

    /**
     * Check if a source value is a known price field
     */
    protected function _isPriceField(string $sourceValue): bool
    {
        return in_array($sourceValue, self::PRICE_FIELDS, true);
    }

    /**
     * Format a price value using feed settings
     */
    protected function _formatPrice(float|int|string $value): string
    {
        if (!is_numeric($value)) {
            return (string) $value;
        }

        $formatted = number_format(
            (float) $value,
            $this->_priceDecimals,
            $this->_priceDecimalPoint,
            $this->_priceThousandsSep,
        );

        if ($this->_priceCurrencySuffix && $this->_priceCurrency !== '') {
            $formatted .= ' ' . $this->_priceCurrency;
        }

        return $formatted;
    }
}
