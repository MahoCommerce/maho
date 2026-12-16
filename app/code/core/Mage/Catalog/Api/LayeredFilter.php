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
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\GraphQl\Query;
use Maho\ApiPlatform\Metadata\EnumSource;

/**
 * One value of a layered filter.
 * - value: the value that the client sends to apply the filter
 * - count: the number of products with this value
 * - swatch: the image or the color of the value, null when the attribute has no swatches
 * @phpstan-type FilterOptionRow array{value: string, label: string, count: int, swatch: array{type: 'image'|'color', value: string}|null}
 */
#[ApiResource(
    security: 'true',
    shortName: 'LayeredFilter',
    description: 'Layered navigation filters (facets) for a category',
    provider: LayeredFilterProvider::class,
    operations: [
        new GetCollection(
            uriTemplate: '/layered-filters',
            security: 'true',
            description: 'Get available filters for a category',
        ),
    ],
    graphQlOperations: [
        new Query(name: 'item_query', description: 'Get a layered filter', security: 'true'),
        // Field `layeredFilters`; category-scoped navigation filters.
        new QueryCollection(
            name: 'collection_query',
            description: 'Get available layered navigation filters for a category',
            security: 'true',
            extraArgs: [
                'categoryId' => ['type' => 'Int!', 'description' => 'Category ID to get filters for'],
            ],
        ),
    ],
)]
class LayeredFilter extends \Maho\ApiPlatform\Resource
{
    #[ApiProperty(identifier: true, description: 'Attribute code')]
    public string $code = '';

    #[ApiProperty(description: 'Display label')]
    public string $label = '';

    #[ApiProperty(description: 'Frontend input type: select, multiselect, price')]
    public string $type = 'select';

    #[ApiProperty(description: 'Sort position')]
    public int $position = 0;

    #[ApiProperty(description: 'Whether several options can be selected at once. Read operation to know whether they combine with OR or AND.')]
    public bool $multiple = false;

    #[ApiProperty(description: 'How several selected options combine: or, and', extraProperties: [EnumSource::KEY => ['or', 'and']])]
    public string $operation = 'or';

    #[ApiProperty(description: 'Whether the selected options are excluded from the result')]
    public bool $reverse = false;

    /** @var list<FilterOptionRow> FilterOption entries; plain-DTO elements kept as Iterable scalar. */
    #[ApiProperty(description: 'Available filter options with counts')]
    public array $options = [];
}
