<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

namespace Mage\Catalog\Api;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;

#[ApiResource(
    shortName: 'GroupedProductLink',
    description: 'Grouped product child associations',
    operations: [
        new GetCollection(
            uriTemplate: '/products/{productId}/grouped',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            security: 'true',
            description: 'List associated products in a grouped product',
            paginationEnabled: false,
        ),
        new Put(
            uriTemplate: '/products/{productId}/grouped',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            processor: GroupedProductLinkProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Replace all grouped associations',
        ),
        new Post(
            uriTemplate: '/products/{productId}/grouped',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            processor: GroupedProductLinkProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Add a grouped association',
        ),
        new Delete(
            uriTemplate: '/products/{productId}/grouped/{childProductId}',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            processor: GroupedProductLinkProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/delete')",
            description: 'Remove a grouped association',
        ),
    ],
    security: 'true',
    graphQlOperations: [],
    provider: GroupedProductLinkProvider::class,
)]
class GroupedProductLink extends \Maho\ApiPlatform\Resource
{
    /** Admin ACL gate. Gated under product management. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Catalog_ProductController::ADMIN_RESOURCE;

    #[ApiProperty(description: 'Composite identifier', identifier: true)]
    public ?string $id = null;

    #[ApiProperty(description: 'Child product ID')]
    public int $childProductId = 0;

    #[ApiProperty(description: 'Child product SKU')]
    public ?string $childProductSku = null;

    #[ApiProperty(description: 'Child product name')]
    public ?string $childProductName = null;

    #[ApiProperty(description: 'Default quantity')]
    public float $qty = 1;

    #[ApiProperty(description: 'Position/sort order')]
    public int $position = 0;
}
