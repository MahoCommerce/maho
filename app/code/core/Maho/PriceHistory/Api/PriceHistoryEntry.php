<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

namespace Maho\PriceHistory\Api;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use Mage\Catalog\Api\Product;
use Maho\ApiPlatform\Metadata\ListFilter;
use Maho\Config\ApiResource;

/**
 * One recorded price of a product: the price that the shopper saw from recordedAt until the next entry of the same
 * website and customer group.
 */
#[ApiResource(
    mahoId: 'price-history',
    mahoLabel: 'Price History',
    mahoSection: 'Catalog',
    mahoOperations: ['read' => 'View'],
    shortName: 'PriceHistoryEntry',
    description: 'The recorded prices of a product, as the price index gave them to shoppers, newest first',
    operations: [
        new GetCollection(
            uriTemplate: '/products/{productId}/price-history',
            uriVariables: [
                'productId' => new Link(fromClass: Product::class, identifiers: ['id']),
            ],
            security: "is_granted('ROLE_ADMIN') or is_granted('price-history/read')",
            description: 'List the recorded prices of a product, newest first. Query: websiteId, customerGroupId, '
                . 'page and itemsPerPage (default 100, max 500).',
            paginationItemsPerPage: 100,
            paginationMaximumItemsPerPage: 500,
            parameters: [
                'websiteId' => new ListFilter('Only the prices of this website', type: 'integer'),
                'customerGroupId' => new ListFilter('Only the prices of this customer group', type: 'integer'),
            ],
        ),
    ],
    security: "is_granted('ROLE_ADMIN') or is_granted('price-history/read')",
    graphQlOperations: [],
    provider: PriceHistoryEntryProvider::class,
)]
class PriceHistoryEntry extends \Maho\ApiPlatform\Resource
{
    public const string ADMIN_RESOURCE = 'report/products/price_history';

    #[ApiProperty(description: 'Entry ID', identifier: true)]
    public int $id = 0;

    #[ApiProperty(description: 'Product ID')]
    public int $productId = 0;

    #[ApiProperty(description: 'Website ID')]
    public int $websiteId = 0;

    #[ApiProperty(description: 'Customer group ID')]
    public int $customerGroupId = 0;

    #[ApiProperty(description: 'Regular price, in the base currency of the website')]
    public ?float $price = null;

    #[ApiProperty(description: 'Final price, in the base currency of the website')]
    public ?float $finalPrice = null;

    #[ApiProperty(description: 'Minimum price, for a configurable, grouped or bundle product')]
    public ?float $minPrice = null;

    #[ApiProperty(description: 'When the price started (UTC)')]
    public string $recordedAt = '';
}
