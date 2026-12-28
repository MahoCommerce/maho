<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api;

use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\ApiProperty;
use Maho\ApiPlatform\Metadata\EnumSource;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;

// Writes are gated by products/write|delete in ProductCustomOptionProcessor (a
// product facet, not a separately-grantable resource), so this uses the plain
// API Platform attribute and is intentionally absent from the permission registry.
#[ApiResource(
    shortName: 'ProductCustomOption',
    description: 'Product custom options (personalization, add-ons)',
    operations: [
        new GetCollection(
            uriTemplate: '/products/{productId}/custom-options',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            security: 'true',
            description: 'Get all custom options for a product',
        ),
        new Get(
            uriTemplate: '/custom-option-file/{optionId}/{key}',
            name: 'download_option_file',
            // Returns a raw file with Content-Disposition, which MCP's structured
            // content can't represent, so it isn't derived as a tool.
            extraProperties: ['maho_mcp' => false],
            security: 'true',
            description: 'Download a custom option file by option ID and secret key',
        ),
        new Post(
            uriTemplate: '/products/{productId}/custom-options',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            processor: ProductCustomOptionProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Add a custom option to a product',
        ),
        new Patch(
            uriTemplate: '/products/{productId}/custom-options/{id}',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
                'id' => new Link(fromClass: self::class, identifiers: ['id']),
            ],
            processor: ProductCustomOptionProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Change some fields of a custom option (JSON merge patch): only the fields in the body change, and null resets a field to its default. With ?store=, it writes only the titles of that store view',
            read: false,
            deserialize: false,
        ),
        new Put(
            uriTemplate: '/products/{productId}/custom-options/{id}',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
                'id' => new Link(fromClass: self::class, identifiers: ['id']),
            ],
            processor: ProductCustomOptionProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Replace a custom option: a field that the body leaves out gets the value that a new one has. Use PATCH to change only some fields. With ?store=, it writes only the titles of that store view',
            read: false,
            deserialize: false,
        ),
        new Delete(
            uriTemplate: '/products/{productId}/custom-options/{id}',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
                'id' => new Link(fromClass: self::class, identifiers: ['id']),
            ],
            processor: ProductCustomOptionProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/delete')",
            description: 'Remove a custom option',
            read: false,
        ),
    ],
    security: 'true',
    graphQlOperations: [],
    provider: ProductCustomOptionProvider::class,
)]
class ProductCustomOption extends \Maho\ApiPlatform\Resource
{
    /** Admin ACL gate. Gated under product management. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Catalog_ProductController::ADMIN_RESOURCE;

    #[ApiProperty(description: 'Option ID', identifier: true)]
    public ?int $id = null;

    #[ApiProperty(description: 'Option title. With ?store= or X-Store-Code, the title of that store view: a write saves only the titles of the option and of its values in that store view, and refuses a change of another field')]
    public string $title = '';

    #[ApiProperty(description: 'Option type (field, area, drop_down, radio, checkbox, multiple, file, date, date_time, time)', extraProperties: [EnumSource::KEY => ['field', 'area', 'drop_down', 'radio', 'checkbox', 'multiple', 'file', 'date', 'date_time', 'time']])]
    public string $type = 'field';

    #[ApiProperty(description: 'Whether option is required')]
    public bool $required = false;

    #[ApiProperty(description: 'Sort order')]
    public int $sortOrder = 0;

    #[ApiProperty(description: 'Price (for non-select types)')]
    public ?float $price = null;

    #[ApiProperty(description: 'Price type: fixed or percent (for non-select types)', extraProperties: [EnumSource::KEY => ['fixed', 'percent']])]
    public string $priceType = 'fixed';

    #[ApiProperty(description: 'Max characters (for field/area types)')]
    public ?int $maxCharacters = null;

    #[ApiProperty(description: 'Allowed file extensions (for file type)')]
    public ?string $fileExtensions = null;

    #[ApiProperty(description: 'Maximum image width in px (for file type)')]
    public ?int $imageSizeX = null;

    #[ApiProperty(description: 'Maximum image height in px (for file type)')]
    public ?int $imageSizeY = null;

    #[ApiProperty(description: 'SKU suffix (for non-select types)')]
    public ?string $sku = null;

    /** @var list<array{id?: int, title?: string, price?: float, priceType?: string, sku?: string|null, sortOrder?: int, useDefault?: list<string>}> A read returns every field but useDefault; a write sends the fields that it changes */
    #[ApiProperty(description: 'Values for select-type options (drop_down, radio, checkbox, multiple): [{id, title, price, priceType, sku, sortOrder}]. Without a store view, a write sets the list of values: an entry with the id of a value changes that value (a PATCH keeps the fields that the entry leaves out, a PUT resets them), and the value keeps its id and its store view titles; an entry without an id adds a value; a value that the list leaves out is deleted. An id must be a value of this option, once in the list, or the write answers 422, so the entries of a POST have no id. With ?store= or X-Store-Code, each value names an existing value by its id, and the write changes its title in that store view, or removes it with "useDefault": ["title"], so the store view shows the default title')]
    public array $values = [];

    /** @var list<string>|null Fields whose store view value reverts to the default value; only valid with an explicit ?store= scope */
    #[ApiProperty(description: 'Fields to revert to their default values in the store view: only "title", which removes the store view title of the option. It wins over the title of the same object: the option, or an entry of values. Requires ?store= or X-Store-Code on a PATCH or a PUT; without a store view, the write answers 422', readable: false, extraProperties: [EnumSource::KEY => ['title']])]
    public ?array $useDefault = null;
}
