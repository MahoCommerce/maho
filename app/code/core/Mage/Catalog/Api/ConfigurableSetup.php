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
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;

#[ApiResource(
    shortName: 'ConfigurableSetup',
    description: 'Configurable product super attributes and child assignments',
    operations: [
        new GetCollection(
            uriTemplate: '/products/{productId}/configurable',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            security: 'true',
            description: 'Get super attributes and child product IDs',
            paginationEnabled: false,
        ),
        new Patch(
            uriTemplate: '/products/{productId}/configurable',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            processor: ConfigurableSetupProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Change the super attributes or the children (JSON merge patch): only the fields in the body change. childProductIds replaces the list of children, and an empty list removes them all. The super attributes cannot change once saved',
            read: false,
        ),
        new Post(
            uriTemplate: '/products/{productId}/configurable/children',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            processor: ConfigurableSetupProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/write')",
            description: 'Add a child product',
        ),
        new Delete(
            uriTemplate: '/products/{productId}/configurable/children/{childId}',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            processor: ConfigurableSetupProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('products/delete')",
            description: 'Remove a child product',
        ),
    ],
    security: 'true',
    graphQlOperations: [],
    provider: ConfigurableSetupProvider::class,
)]
class ConfigurableSetup extends \Maho\ApiPlatform\Resource
{
    /** Admin ACL gate. Gated under product management. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Catalog_ProductController::ADMIN_RESOURCE;

    #[ApiProperty(description: 'Product ID', writable: false, identifier: true)]
    public ?int $id = null;

    /** @var list<string> */
    #[ApiProperty(description: 'Super attribute codes')]
    public array $superAttributes = [];

    /** @var list<int> */
    #[ApiProperty(description: 'Child product IDs')]
    public array $childProductIds = [];
}
