<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 Tony MageMEGA <https://magemega.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

namespace Maho\PriceHistory\Api;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\GetCollection;
use Maho\ApiPlatform\Metadata\ListFilter;
use Maho\Config\ApiResource;

/**
 * A product whose regular price is above the lowest price of the period before its reduction. Without the price
 * history, the store would cross out a price that the EU Omnibus Directive does not allow.
 */
#[ApiResource(
    mahoId: 'price-history-noncompliant-products',
    mahoLabel: 'Price History Non-Compliant Products',
    mahoSection: 'Catalog',
    mahoOperations: ['read' => 'View'],
    shortName: 'NonCompliantProduct',
    description: 'Products with a reduction whose regular price is above the lowest price of the period before the '
        . 'reduction (30 days for the EU Omnibus Directive). referencePrice is the price that the storefront crosses '
        . 'out: the lowest price, or null when the store hides the reduction.',
    operations: [
        new GetCollection(
            uriTemplate: '/price-history/noncompliant-products',
            security: "is_granted('ROLE_ADMIN') or is_granted('price-history-noncompliant-products/read')",
            description: 'List the non-compliant products, the biggest difference first. Query: websiteId, '
                . 'customerGroupId (default 0, NOT LOGGED IN), page and itemsPerPage (default 100, max 500).',
            paginationItemsPerPage: 100,
            paginationMaximumItemsPerPage: 500,
            parameters: [
                'websiteId' => new ListFilter('Only the prices of this website', type: 'integer'),
                'customerGroupId' => new ListFilter('The customer group of the prices, 0 (NOT LOGGED IN) by default', type: 'integer'),
            ],
        ),
    ],
    security: "is_granted('ROLE_ADMIN') or is_granted('price-history-noncompliant-products/read')",
    graphQlOperations: [],
    provider: NonCompliantProductProvider::class,
)]
class NonCompliantProduct extends \Maho\ApiPlatform\Resource
{
    public const string ADMIN_RESOURCE = 'report/products/price_reductions';

    #[ApiProperty(description: 'Product ID', identifier: true)]
    public int $productId = 0;

    #[ApiProperty(description: 'Product SKU')]
    public string $sku = '';

    #[ApiProperty(description: 'Product name in the admin')]
    public string $name = '';

    #[ApiProperty(description: 'Website ID')]
    public int $websiteId = 0;

    #[ApiProperty(description: 'Customer group ID')]
    public int $customerGroupId = 0;

    #[ApiProperty(description: 'Regular price, in the base currency of the website')]
    public float $price = 0.0;

    #[ApiProperty(description: 'Final price, in the base currency of the website')]
    public float $finalPrice = 0.0;

    #[ApiProperty(description: 'Lowest price of the period before the reduction')]
    public float $lowestPrice = 0.0;

    #[ApiProperty(description: 'The price that the storefront crosses out, or null when it hides the reduction')]
    public ?float $referencePrice = null;

    #[ApiProperty(description: 'How much the regular price is above the lowest price')]
    public float $difference = 0.0;

    #[ApiProperty(description: 'When the current price started (UTC)')]
    public string $reductionStartedAt = '';

    #[ApiProperty(description: 'When the row was computed (UTC)')]
    public string $computedAt = '';
}
