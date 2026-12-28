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
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;

// Writes are gated by products/write|delete in ProductMediaProcessor (a product
// facet, not a separately-grantable resource), so this uses the plain API
// Platform attribute and is intentionally absent from the permission registry.
#[ApiResource(
    shortName: 'ProductMedia',
    description: 'Product media gallery images',
    operations: [
        new GetCollection(
            uriTemplate: '/products/{productId}/media',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            security: 'true',
            description: 'List gallery images for a product',
        ),
        new Post(
            uriTemplate: '/products/{productId}/media',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            processor: ProductMediaProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Upload an image (JSON with base64 or URL)',
        ),
        new Patch(
            uriTemplate: '/products/{productId}/media/{id}',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
                'id' => new Link(fromClass: self::class, identifiers: ['id']),
            ],
            processor: ProductMediaProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Change some fields of a gallery image (JSON merge patch): only the fields in the body change, and null resets a field to its default. The file cannot change',
            read: false,
            deserialize: false,
        ),
        new Put(
            uriTemplate: '/products/{productId}/media/{id}',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
                'id' => new Link(fromClass: self::class, identifiers: ['id']),
            ],
            processor: ProductMediaProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Replace a gallery image: a field that the body leaves out gets the value that a new one has. Use PATCH to change only some fields. The file cannot change',
            read: false,
            deserialize: false,
        ),
        new Delete(
            uriTemplate: '/products/{productId}/media/{id}',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
                'id' => new Link(fromClass: self::class, identifiers: ['id']),
            ],
            processor: ProductMediaProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/delete')",
            description: 'Remove a gallery image',
            read: false,
        ),
    ],
    security: 'true',
    graphQlOperations: [],
    provider: ProductMediaProvider::class,
)]
class ProductMedia extends \Maho\ApiPlatform\Resource
{
    /** Admin ACL gate. Gated under product management. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Catalog_ProductController::ADMIN_RESOURCE;

    #[ApiProperty(description: 'Gallery value ID', identifier: true)]
    public ?int $id = null;

    #[ApiProperty(description: 'Relative file path', writable: false)]
    public ?string $file = null;

    #[ApiProperty(description: 'Full image URL', writable: false)]
    public ?string $url = null;

    #[ApiProperty(description: 'Image label/alt text')]
    public ?string $label = null;

    #[ApiProperty(description: 'Sort position')]
    public int $position = 0;

    #[ApiProperty(description: 'Whether image is hidden')]
    public bool $disabled = false;

    /** @var string[] */
    #[ApiProperty(description: 'Image roles. A product has one role, image. small_image and thumbnail are deprecated aliases of image in a write.', extraProperties: [EnumSource::KEY => ['image', 'small_image', 'thumbnail']])]
    public array $types = [];
}
