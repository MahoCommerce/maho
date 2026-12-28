<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api;

use ApiPlatform\Metadata\Patch;
use Maho\ApiPlatform\Metadata\CustomAttributeSchema;
use ApiPlatform\Metadata\ApiProperty;
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\ApiPlatform\Metadata\ValueLists;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\Metadata\Query as HttpQuery;
use Maho\ApiPlatform\CrudResource;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * One tier price of the product.
 * - qty: the quantity from which the tier applies
 * - price: the unit price of the tier
 * - savePercent: the percent that the tier saves against the product price
 * @phpstan-type TierPriceRow array{qty: float, price: float, savePercent: int}
 * One configurable attribute of the product.
 * - id: the attribute ID
 * - code: the attribute code
 * - values: the option ID and the label of each value
 * @phpstan-type ConfigurableOptionRow array{id: int, code: string, label: string|null, values: list<array{id: int, label: string}>}
 * One child product of a configurable product.
 * - stockQty: the quantity in stock, null when the store hides it from this client
 * - attributes: the option ID of the child for each configurable attribute, by attribute code
 * @phpstan-type VariantRow array{id: int, sku: string, price: float, finalPrice: float, referencePrice: float|null, stockQty: float|null, inStock: bool, attributes: array<string, int>, barcode?: string, imageUrl?: string}
 * One value of a custom option of the select group.
 * - priceType: fixed or percent
 * @phpstan-type CustomOptionValueRow array{id: int, title: string|null, price: float, priceType: string|null, sortOrder: int}
 * One custom option of the product.
 * - values: the values of a select option, empty for the other types
 * @phpstan-type CustomOptionRow array{id: int, title: string|null, type: string|null, required: bool, sortOrder: int, values: list<CustomOptionValueRow>}
 * One link of a downloadable product.
 * - numberOfDownloads: the number of downloads that a customer gets, 0 for no limit
 * - sampleUrl: the URL of the sample of the link, null when the link has no sample
 * @phpstan-type DownloadableLinkRow array{id: int, title: string|null, price: float, sortOrder: int, numberOfDownloads: int, sampleUrl: string|null}
 * One child product of a grouped product.
 * - stockQty: the quantity in stock, null when the store hides it from this client
 * - defaultQty: the quantity that the product page shows for the child
 * @phpstan-type GroupedProductRow array{id: int, sku: string, name: string|null, price: float, finalPrice: float, referencePrice: float|null, imageUrl: string|null, inStock: bool, stockQty: float|null, defaultQty: float, position: int}
 * One selection of a bundle option.
 * - id: the selection ID
 * - productId: the ID of the product of the selection
 * - priceType: how price changes the bundle price, for a bundle with a fixed price
 * - canChangeQty: true when the customer can change the quantity of the selection
 * @phpstan-type BundleSelectionRow array{id: int, productId: int, sku: string, name: string|null, price: float, priceType: 'percent'|'fixed', inStock: bool, isDefault: bool, canChangeQty: bool, defaultQty: float, position: int, tierPrices?: list<TierPriceRow>}
 * One option of a bundle product.
 * - type: the input of the option: select, radio, checkbox or multi
 * @phpstan-type BundleOptionRow array{id: int, title: string|null, type: string|null, required: bool, position: int, selections: list<BundleSelectionRow>}
 */
#[ApiResource(
    mahoOperations: ['read' => 'View', 'write' => 'Create & Update', 'delete' => 'Delete'],
    shortName: 'Product',
    description: 'Product catalog resource',
    operations: [
        new Get(
            uriTemplate: '/products/{id}',
            security: 'true',
            description: 'Get a product by ID',
            normalizationContext: ['groups' => ['product:read', 'product:detail']],
        ),
        new GetCollection(
            uriTemplate: '/products',
            security: 'true',
            description: 'Get product collection. Admin and API tokens with product access see every status and visibility, their search matches part of the name or the SKU, and they can filter by sku (partial match), status (enabled or disabled) and type. Every caller can filter by any product attribute, such as the manufacturer, the brand or the color, with attributeFilters',
        ),
        new HttpQuery(
            uriTemplate: '/products',
            security: 'true',
            description: 'Search the product collection with the filters in the request body (HTTP QUERY, RFC 10008). Accepts the same keys as the GET collection; attributeFilters may be a JSON object.',
        ),
        new Post(
            uriTemplate: '/products',
            processor: ProductProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Creates a new product',
            normalizationContext: ['groups' => ['product:read', 'product:detail']],
        ),
        new Patch(
            uriTemplate: '/products/{id}',
            processor: ProductProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Change some fields of a product (JSON merge patch): only the fields in the body change, and null resets a field to its default. With ?store=, null makes the store view show the default value',
            normalizationContext: ['groups' => ['product:read', 'product:detail']],
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            uriTemplate: '/products/{id}',
            processor: ProductProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Replace a product: a field that the body leaves out gets the value that a new one has. The type, the stock, the images, the options, the links and the prices for groups and quantities stay. With ?store=, the store view shows the default value for each field that the body leaves out. Use PATCH to change only some fields',
            normalizationContext: ['groups' => ['product:read', 'product:detail']],
            read: false,
        ),
        new Delete(
            uriTemplate: '/products/{id}',
            processor: ProductProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/delete')",
            description: 'Deletes a product',
        ),
    ],
    // Both groups exposed at resource level so the GraphQL schema includes all
    // detail fields (configurableOptions, variants, mediaGallery, etc.). Per-operation
    // normalizationContext still controls which fields are POPULATED at request time -
    // listings stay light, item fetches return everything. Without product:detail here,
    // ApiPlatform's GraphQL TypeBuilder excludes detail fields from the schema and clients
    // get "Cannot query field X on type Product" errors even when the operation's own
    // context lists product:detail.
    normalizationContext: ['groups' => ['product:read', 'product:detail']],
    graphQlOperations: [
        // Canonical operation names ApiPlatform uses internally to resolve
        // related-resource references (relatedProducts, crosssellProducts, etc.).
        // Without these, FieldsBuilder crashes with "Operation collection_query
        // not found for resource Product" the moment any field references the
        // Product type. Field names exposed by these are `product` / `products`
        // (no compose because the names are the conventional ones).
        new Query(
            name: 'item_query',
            description: 'Get a product by ID (canonical)',
            normalizationContext: ['groups' => ['product:read', 'product:detail']],
            security: 'true',
        ),
        new QueryCollection(
            name: 'collection_query',
            description: 'Get products with filtering and sorting',
            security: 'true',
            args: [
                'search' => ['type' => 'String', 'description' => 'Search query'],
                'categoryId' => ['type' => 'Int', 'description' => 'Filter by category ID'],
                'priceMin' => ['type' => 'Float', 'description' => 'Minimum price filter, in the same currency as the returned prices'],
                'priceMax' => ['type' => 'Float', 'description' => 'Maximum price filter, in the same currency as the returned prices'],
                'sortBy' => ['type' => 'String', 'description' => 'Sort field (name, price, created_at)'],
                'sortDir' => ['type' => 'String', 'description' => 'Sort direction (asc, desc)'],
                'pageSize' => ['type' => 'Int', 'description' => 'Items per page (max 100)'],
                'page' => ['type' => 'Int', 'description' => 'Page number'],
                'attributeFilters' => ['type' => 'String', 'description' => 'JSON-encoded object of attribute codes and values, such as {"manufacturer":"12","color":"49"}. A select or multiselect attribute takes option IDs, not labels: the product attributes list gives the options of each attribute with their IDs'],
                'sku' => ['type' => 'String', 'description' => 'Exact SKU lookup (returns 0 or 1 product)'],
                'barcode' => ['type' => 'String', 'description' => 'Exact barcode lookup (returns 0 or 1 product)'],
                'status' => ['type' => 'String', 'description' => 'Admin and API tokens only: enabled or disabled'],
                'type' => ['type' => 'String', 'description' => 'Admin and API tokens only: product type (simple, configurable, grouped, bundle, virtual, downloadable)'],
            ],
            extraArgs: [
                'createdFrom' => ['type' => 'String', 'description' => 'Created at or after this UTC date or datetime; a bare date means from 00:00:00'],
                'createdTo' => ['type' => 'String', 'description' => 'Created at or before this UTC date or datetime; a bare date includes the whole day'],
                'updatedSince' => ['type' => 'String', 'description' => 'Updated at or after this UTC date or datetime'],
            ],
        ),
        // Named 'category' → field `categoryProducts` (not `categoryProductsProducts`).
        new QueryCollection(
            security: 'true',
            name: 'category',
            args: [
                'categoryId' => ['type' => 'Int!', 'description' => 'Category ID'],
                'sortBy' => ['type' => 'String', 'description' => 'Sort field (name, price, position, created_at)'],
                'sortDir' => ['type' => 'String', 'description' => 'Sort direction (asc, desc)'],
                'pageSize' => ['type' => 'Int', 'description' => 'Items per page (max 100)'],
                'page' => ['type' => 'Int', 'description' => 'Page number'],
            ],
            description: 'Get products by category ID',
        ),
    ],
    provider: ProductProvider::class,
)]
class Product extends CrudResource
{
    public const string MODEL = 'catalog/product';

    /** Admin ACL gate. Mirrors backend Mage_Adminhtml_Catalog_ProductController. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Catalog_ProductController::ADMIN_RESOURCE;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Product entity ID', identifier: true)]
    public ?int $id = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Product SKU')]
    public string $sku = '';

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'URL key for SEO-friendly URLs')]
    public ?string $urlKey = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'SEO meta title')]
    public ?string $metaTitle = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'SEO meta description')]
    public ?string $metaDescription = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'SEO meta keywords', extraProperties: ['modelField' => 'meta_keyword'])]
    public ?string $metaKeywords = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Page layout template (e.g. one_column, two_columns_left)', extraProperties: [EnumSource::KEY => 'page/source_layout'])]
    public ?string $pageLayout = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Product name')]
    public string $name = '';

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Full product description (HTML)')]
    public ?string $description = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Short product description')]
    public ?string $shortDescription = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Product type: simple, configurable, grouped, bundle, virtual', extraProperties: [EnumSource::KEY => 'Mage_Catalog_Model_Product_Type::getOptionArray', 'modelField' => 'type_id'])]
    public string $type = 'simple';

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Product status: enabled or disabled', writable: false, extraProperties: [EnumSource::KEY => ['enabled', 'disabled'], 'computed' => true, 'writeAs' => 'isActive'])]
    public string $status = 'enabled';

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Visibility: not_visible, catalog, search, catalog_search', extraProperties: [EnumSource::KEY => ['not_visible', 'catalog', 'search', 'catalog_search']])]
    public ?string $visibility = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Stock status in the website of the store, as the storefront shows it: in_stock or out_of_stock. A configurable, grouped or bundle product with no child in stock is out_of_stock, and so is a disabled product', writable: false, extraProperties: [EnumSource::KEY => ['in_stock', 'out_of_stock'], 'computed' => true])]
    public string $stockStatus = 'in_stock';

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Price in the response currency: display currency for public reads, website base currency for backend tokens and writes')]
    public ?float $price = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Special price. During its dates it replaces a higher regular price, also when it is 0. For a bundle it is the percent of the price to pay, and 0 has no effect. To end a special price, set specialFromDate and specialToDate to past dates')]
    public ?float $specialPrice = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Special price start date (Y-m-d); empty string clears it')]
    public ?string $specialFromDate = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Special price end date (Y-m-d); empty string clears it')]
    public ?string $specialToDate = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Product cost, in the default base currency rather than the currency of the other price fields; only visible to admin and API tokens', security: "has_backend_access('products')")]
    public ?float $cost = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: '"New product" from date (Y-m-d); empty string clears it')]
    public ?string $newsFromDate = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: '"New product" to date (Y-m-d); empty string clears it')]
    public ?string $newsToDate = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Manufacturer suggested retail price')]
    public ?float $msrp = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'MSRP enabled: 0 = no, 1 = yes, 2 = use config')]
    public ?int $msrpEnabled = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'MSRP actual price display type')]
    public ?int $msrpDisplayActualPriceType = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Final computed price after rules and specials', writable: false, extraProperties: ['computed' => true])]
    public ?float $finalPrice = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Minimum price (useful for bundles/grouped)', writable: false, extraProperties: ['computed' => true])]
    public ?float $minimalPrice = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'The price that the storefront crosses out next to finalPrice, or null when the store announces no reduction. With the price history on, it is the lowest price of the period before the reduction. For a bundle, it goes next to minimalPrice', writable: false, extraProperties: ['computed' => true])]
    public ?float $referencePrice = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'The discount that the storefront shows, in percent of referencePrice, or null when the store announces no reduction', writable: false, extraProperties: ['computed' => true])]
    public ?int $discountPercent = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'The lowest price of the period before the current price, from the price history, or null when the history is off or has no earlier price', writable: false, extraProperties: ['computed' => true])]
    public ?float $lowestPrice = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'The length in days of the period of lowestPrice, or null when the price history is off or shorter than the period', writable: false, extraProperties: ['computed' => true])]
    public ?int $lowestPricePeriodDays = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Currency code for all price fields except the giftcard amount fields, which stay in the website base currency', writable: false, extraProperties: ['computed' => true])]
    public string $currency = '';

    /** @var list<TierPriceRow> */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Tier pricing thresholds', writable: false, extraProperties: ['computed' => true])]
    public array $tierPrices = [];

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Available stock quantity, the same in every store view and website. Admin and API tokens with product access get the exact quantity. Other callers get it only when it is at or below the "Only X Left" threshold of the store, and null otherwise')]
    public ?float $stockQty = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Product weight')]
    public ?float $weight = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Product barcode (EAN/UPC)')]
    public ?string $barcode = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Global Trade Item Number (UPC/EAN/ISBN); ignored when the attribute is not installed')]
    public ?string $gtin = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Manufacturer Part Number; ignored when the attribute is not installed')]
    public ?string $mpn = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Country of manufacture (ISO 3166 code)')]
    public ?string $countryOfManufacture = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Whether a gift message is available: 0 = no, 1 = yes, 2 = use config')]
    public ?int $giftMessageAvailable = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Custom options container (container1, container2)')]
    public ?string $optionsContainer = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'SEO meta robots directive', extraProperties: [EnumSource::KEY => ValueLists::META_ROBOTS])]
    public ?string $metaRobots = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Custom design/theme override; only visible to admin and API tokens', security: "has_backend_access('products')", extraProperties: [EnumSource::KEY => 'core/design_source_design'])]
    public ?string $customDesign = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Custom design active from date (Y-m-d); empty string clears it; only visible to admin and API tokens', security: "has_backend_access('products')")]
    public ?string $customDesignFrom = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Custom design active to date (Y-m-d); empty string clears it; only visible to admin and API tokens', security: "has_backend_access('products')")]
    public ?string $customDesignTo = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Custom layout update XML; only visible to admin and API tokens', security: "has_backend_access('products')")]
    public ?string $customLayoutUpdate = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Label for the base image')]
    public ?string $imageLabel = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'The label of the image', deprecationReason: 'A product has one image since 26.11. Use imageLabel.')]
    public ?string $smallImageLabel = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'The label of the image', deprecationReason: 'A product has one image since 26.11. Use imageLabel.')]
    public ?string $thumbnailLabel = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Materialized URL rewrite path', writable: false)]
    public ?string $urlPath = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Bundle SKU type: 0 = dynamic, 1 = fixed', extraProperties: [EnumSource::KEY => [0, 1]])]
    public ?int $skuType = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Bundle price type: 0 = dynamic, 1 = fixed', extraProperties: [EnumSource::KEY => [0, 1]])]
    public ?int $priceType = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Bundle weight type: 0 = dynamic, 1 = fixed', extraProperties: [EnumSource::KEY => [0, 1]])]
    public ?int $weightType = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Bundle price view: 0 = price range, 1 = as low as')]
    public ?int $priceView = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Bundle shipment type: 0 = together, 1 = separately', extraProperties: [EnumSource::KEY => [0, 1]])]
    public ?int $shipmentType = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Main product image URL', writable: false, extraProperties: ['computed' => true])]
    public ?string $imageUrl = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Main product image URL', writable: false, deprecationReason: 'A product has one image since 26.11. Use imageUrl.', extraProperties: ['computed' => true])]
    public ?string $smallImageUrl = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Main product image URL', writable: false, deprecationReason: 'A product has one image since 26.11. Use imageUrl.', extraProperties: ['computed' => true])]
    public ?string $thumbnailUrl = null;

    /** @var list<int> */
    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Category IDs this product belongs to')]
    public array $categoryIds = [];

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Creation date (UTC)', writable: false)]
    public ?string $createdAt = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Last update date (UTC)', writable: false)]
    public ?string $updatedAt = null;

    /** @var list<ConfigurableOptionRow> */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Configurable product options with available values', writable: false, extraProperties: ['computed' => true])]
    public array $configurableOptions = [];

    /** @var list<VariantRow> */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Configurable product variants/children', writable: false, extraProperties: ['computed' => true])]
    public array $variants = [];

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Whether product has required custom options', extraProperties: ['modelField' => 'required_options'])]
    public bool $hasRequiredOptions = false;

    /** @var list<CustomOptionRow> */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Custom options like string, tension, cover', writable: false, extraProperties: ['computed' => true])]
    public array $customOptions = [];

    /** @var array<array{url: string, label: string|null, position: int}> */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Product media gallery images', writable: false, extraProperties: ['computed' => true])]
    public array $mediaGallery = [];

    /**
     * Related products as a flat array of product summaries. Typed as
     * untyped array (not Product[]) so GraphQL exposes them as Iterable
     * scalar - consistent with configurableOptions / customOptions /
     * mediaGallery and what every consumer currently expects. Typing as
     * Product[] would wrap in a ProductCursorConnection that forces sub-
     * selection (edges/node), breaking bare queries.
     *
     * @var array<int, array<string, mixed>>|null
     */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Related products', writable: false, extraProperties: ['computed' => true])]
    public ?array $relatedProducts = null;

    /** @var array<int, array<string, mixed>>|null Cross-sell product summaries; same Iterable-scalar rationale as $relatedProducts. */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Cross-sell products', writable: false, extraProperties: ['computed' => true])]
    public ?array $crosssellProducts = null;

    /** @var array<int, array<string, mixed>>|null Up-sell product summaries; same Iterable-scalar rationale as $relatedProducts. */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Up-sell products', writable: false, extraProperties: ['computed' => true])]
    public ?array $upsellProducts = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Number of approved reviews', writable: false, extraProperties: ['computed' => true])]
    public int $reviewCount = 0;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Average rating on 1-5 scale, null if no reviews', writable: false, extraProperties: ['computed' => true])]
    public ?float $averageRating = null;

    /** @var list<DownloadableLinkRow> */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Downloadable links (for downloadable products)', writable: false, extraProperties: ['computed' => true])]
    public array $downloadableLinks = [];

    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Section title for downloadable links')]
    public ?string $linksTitle = null;

    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Whether links can be purchased individually')]
    public ?bool $linksPurchasedSeparately = null;

    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Section title for downloadable samples')]
    public ?string $samplesTitle = null;

    /** @var list<GroupedProductRow> */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Grouped product associated items', writable: false, extraProperties: ['computed' => true])]
    public array $groupedProducts = [];

    /** @var list<BundleOptionRow> */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Bundle product options and selections', writable: false, extraProperties: ['computed' => true])]
    public array $bundleOptions = [];

    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Gift card type: fixed | range | combined', writable: false, extraProperties: [EnumSource::KEY => ['fixed', 'range', 'combined'], 'computed' => true])]
    public ?string $giftcardType = null;

    /** @var float[] */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Preset amounts (giftcard fixed/combined types), in website base currency: pass back verbatim as the add-to-cart amount', writable: false, extraProperties: ['computed' => true])]
    public array $giftcardAmounts = [];

    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Currency of the giftcardAmounts, giftcardMinAmount and giftcardMaxAmount fields, which stay in base currency while `currency` names the one the prices are in', writable: false, extraProperties: ['computed' => true])]
    public ?string $giftcardAmountCurrency = null;

    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Minimum custom amount (giftcard range/combined), in website base currency', writable: false, extraProperties: ['computed' => true])]
    public ?float $giftcardMinAmount = null;

    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Maximum custom amount (giftcard range/combined), in website base currency', writable: false, extraProperties: ['computed' => true])]
    public ?float $giftcardMaxAmount = null;

    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Whether a personal message is allowed (giftcard)', writable: false, extraProperties: ['computed' => true])]
    public bool $giftcardIsMessageAllowed = false;

    /** @var array<array{label: string, value: string, code: string}> */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Additional product attributes for specifications tab', writable: false, extraProperties: ['computed' => true])]
    public array $additionalAttributes = [];

    /** @var int[]|null Website IDs for product assignment; populated on item detail reads */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Website IDs for product assignment', extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::websites', 'computed' => true])]
    public ?array $websiteIds = null;

    #[ApiProperty(description: 'Whether product is enabled (write to enable/disable; read reflects saved state)')]
    public ?bool $isActive = null;

    /** @var array<string, mixed>|null Stock data keyed by stock item column (qty, is_in_stock, manage_stock, min_qty, backorders, the use_config_* family, ...); camelCase keys accepted */
    #[ApiProperty(description: 'Stock data for write operations', readable: false)]
    public ?array $stockData = null;

    /** @var string[]|null Attribute codes whose store override reverts to the default value; only valid with an explicit ?store= scope */
    #[ApiProperty(description: 'Attribute codes to revert to their default (non-store) values; requires ?store=', readable: false)]
    public ?array $useDefault = null;

    /** @var string[]|null Attribute codes with their own value in the ?store= store view; null without a store view context */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Attribute codes that have their own value in the ?store= store view, in the format that useDefault accepts; the other attributes inherit the default value. Set only on single-product reads and write responses with ?store=<store view code>, otherwise null; only visible to admin and API tokens', writable: false, security: "has_backend_access('products')", extraProperties: ['computed' => true])]
    public ?array $storeOverrides = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Attribute set ID', extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::productAttributeSets', 'modelField' => 'attribute_set_id'])]
    public ?int $attributeSetId = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Tax class ID', extraProperties: [EnumSource::KEY => 'tax/class_source_product', 'modelField' => 'tax_class_id'])]
    public ?int $taxClassId = null;

    /** @var array<string, mixed>|null EAV attribute values keyed by attribute_code */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Values of the user-defined attributes without a dedicated field, keyed by attribute code. A write takes the attributes of the attribute set of the product. A multiselect is a list of option IDs, a dropdown an option ID, a Yes/No a boolean, a date Y-m-d. GET /attributes?entityType=catalog_product lists the attributes and their options. Admin and API tokens only', security: "has_backend_access('products')", extraProperties: [CustomAttributeSchema::KEY => self::class . '::customAttributeDefinitions', 'computed' => true])]
    public ?array $customAttributes = null;

    /** @var array<string, mixed>|null Full inventory settings keyed by cataloginventory_stock_item column */
    #[Groups(['product:detail'])]
    #[ApiProperty(description: 'Inventory settings keyed by stock item column (round-trips with stockData), the same in every store view and website; backend columns (min_qty, notify_stock_qty, backorders, manage_stock, use_config_*) are only returned to admin and API tokens', writable: false, extraProperties: ['computed' => true])]
    public ?array $stockItem = null;

    #[Groups(['product:read'])]
    #[ApiProperty(description: 'Module-provided extension data')]
    #[\Override]
    public array $extensions = [];

    /**
     * Computed fields derivable from the model's own data.
     * Stock, reviews, categories, and detail-only sub-resources are set by the provider.
     */
    public static function afterLoad(self $dto, object $model): void
    {
        $dto->status = (int) $model->getData('status') === \Mage_Catalog_Model_Product_Status::STATUS_ENABLED
            ? 'enabled' : 'disabled';
        $dto->isActive = $dto->status === 'enabled';

        $dto->currency = \Mage::app()->getStore()->getCurrentCurrencyCode();

        $dto->attributeSetId = $model->getData('attribute_set_id') !== null
            ? (int) $model->getData('attribute_set_id') : null;
        $dto->taxClassId = $model->getData('tax_class_id') !== null
            ? (int) $model->getData('tax_class_id') : null;

        $dto->visibility = match ((int) $model->getData('visibility')) {
            \Mage_Catalog_Model_Product_Visibility::VISIBILITY_NOT_VISIBLE => 'not_visible',
            \Mage_Catalog_Model_Product_Visibility::VISIBILITY_IN_CATALOG => 'catalog',
            \Mage_Catalog_Model_Product_Visibility::VISIBILITY_IN_SEARCH => 'search',
            default => 'catalog_search',
        };

        if ($dto->description !== null) {
            $dto->description = self::filterContent($dto->description);
        }
        if ($dto->shortDescription !== null) {
            $dto->shortDescription = self::filterContent($dto->shortDescription);
        }

        // DB stores 'Y-m-d H:i:s' at midnight; expose the date-only form
        $dto->specialFromDate = $dto->specialFromDate ? substr($dto->specialFromDate, 0, 10) : null;
        $dto->specialToDate = $dto->specialToDate ? substr($dto->specialToDate, 0, 10) : null;
        $dto->newsFromDate = $dto->newsFromDate ? substr($dto->newsFromDate, 0, 10) : null;
        $dto->newsToDate = $dto->newsToDate ? substr($dto->newsToDate, 0, 10) : null;
        $dto->customDesignFrom = $dto->customDesignFrom ? substr($dto->customDesignFrom, 0, 10) : null;
        $dto->customDesignTo = $dto->customDesignTo ? substr($dto->customDesignTo, 0, 10) : null;

        $dto->price = $model->getPriceAttributeValue('price');
        $dto->specialPrice = $model->getSpecialPrice();
        $dto->msrp = $model->getMsrp();

        try {
            // The cart charges a tier price for a qty of 1, and the price model applies it only when it gets a qty
            $dto->finalPrice = self::getKnownFinalPrice($model, 1);
        } catch (\Throwable) {
            $dto->finalPrice = $dto->specialPrice ?? $dto->price;
        }

        $minimalPrice = $model->getMinimalPrice() ?: $model->getData('min_price');
        // The index holds 0 for a bundle or a group also when it does not know the price
        if (!(float) $minimalPrice && in_array($dto->type, ['bundle', 'grouped'])) {
            $minimalPrice = self::getLowestChildPrice($model);
        }
        if ($minimalPrice !== null) {
            $dto->minimalPrice = (float) $minimalPrice;
            if ($dto->price === null || $dto->price === 0.0) {
                $dto->price = $dto->minimalPrice;
                $dto->finalPrice = $dto->finalPrice ?: $dto->minimalPrice;
            }
        }

        // The store crosses out no regular price for a bundle: its price leaves out the options
        if ($dto->type !== \Mage_Catalog_Model_Product_Type::TYPE_BUNDLE && $dto->price !== null && $dto->finalPrice !== null && $dto->finalPrice < $dto->price) {
            $dto->referencePrice = $dto->price;
            $dto->discountPercent = (int) round(($dto->price - $dto->finalPrice) / $dto->price * 100);
        }

        $dto->barcode = $model->getData('barcode') ?: null;

        static $mediaConfig = null;
        $mediaConfig ??= \Mage::getModel('catalog/product_media_config');

        $image = $model->getImage();
        if ($image && $image !== 'no_selection') {
            $dto->imageUrl = $dto->smallImageUrl = $dto->thumbnailUrl = $mediaConfig->getMediaUrl($image);
        }
        $dto->smallImageLabel = $dto->thumbnailLabel = $dto->imageLabel;
    }

    /**
     * Return the final price. Return null for a final price of 0 when the product has no price of its own, or when it
     * is a bundle: the 0 of a bundle does not include the prices of its options.
     */
    public static function getKnownFinalPrice(\Mage_Catalog_Model_Product $product, ?float $qty = null): ?float
    {
        $finalPrice = $product->getFinalPrice($qty);
        $hasOwnPrice = $product->getTypeId() !== \Mage_Catalog_Model_Product_Type::TYPE_BUNDLE
            && $product->getPriceAttributeValue('price') !== null;
        return $finalPrice === 0.0 && !$hasOwnPrice ? null : $finalPrice;
    }

    private static function getLowestChildPrice(object $product): ?float
    {
        try {
            if ($product->getTypeId() === \Mage_Catalog_Model_Product_Type::TYPE_BUNDLE) {
                $price = \Mage::helper('bundle')->getPriceModel($product)->getCatalogMinimalPrice($product);
                // The price is also 0 when no selection can be bought
                return $price > 0 || $product->isSalable() ? $price : null;
            }
            $typeInstance = $product->getTypeInstance(true);
            $associated = $typeInstance->getAssociatedProducts($product);
            $prices = [];
            foreach ($associated as $child) {
                $price = self::getKnownFinalPrice($child);
                if ($price !== null) {
                    $prices[] = $price;
                }
            }
            return $prices === [] ? null : min($prices);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Attribute codes already covered by a dedicated DTO property, derived from
     * the field mappings so it never drifts from the class definition. The
     * generic customAttributes map excludes these; system attributes are
     * excluded separately via is_user_defined.
     *
     * @return array<string, true>
     */
    public static function dedicatedAttributeCodes(): array
    {
        static $codes = null;
        if ($codes === null) {
            $codes = [];
            foreach (self::metadata()->fields as $field) {
                $codes[$field->modelField] = true;
            }
        }
        return $codes;
    }

    /**
     * Return the attributes of customAttributes: the user-defined product attributes without a
     * dedicated field, keyed by code. With $product, only those of its attribute set.
     *
     * @return array<string, \Mage_Eav_Model_Entity_Attribute_Abstract>
     */
    public static function customAttributeDefinitions(?\Mage_Catalog_Model_Product $product = null): array
    {
        $dedicated = self::dedicatedAttributeCodes();
        $attributes = $product ? $product->getAttributes() : \Mage::getSingleton('eav/config')->getAttributes(\Mage_Catalog_Model_Product::ENTITY);
        $result = [];
        foreach ($attributes as $attribute) {
            $code = (string) $attribute->getAttributeCode();
            if ($attribute->getIsUserDefined() && !isset($dedicated[$code])) {
                $result[$code] = $attribute;
            }
        }
        return $result;
    }

    /**
     * Create a Product DTO from an associative array.
     * Only sets properties that exist on the class; unknown keys are ignored.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $dto = new self();
        foreach ($data as $key => $value) {
            if (property_exists($dto, $key)) {
                $dto->$key = $value;
            }
        }
        return $dto;
    }
}
