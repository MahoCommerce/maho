<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Directory
 */

declare(strict_types=1);

namespace Mage\Directory\Api;

use ApiPlatform\Metadata\ApiProperty;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use Maho\ApiPlatform\CrudResource;

#[ApiResource(
    mahoSection: 'System',
    mahoOperations: ['read' => 'View'],
    shortName: 'Country',
    description: 'Country and region resource for addresses',
    operations: [
        new Get(
            uriTemplate: '/countries/{id}',
            security: 'true',
            description: 'Get a country by ISO code',
        ),
        new GetCollection(
            uriTemplate: '/countries',
            security: 'true',
            description: 'Get all available countries',
            paginationEnabled: false,
        ),
    ],
    security: 'true',
    graphQlOperations: [
        // Fields `country` / `countries`. The Country identifier is the ISO code,
        // so item_query already serves `country(id: "US")` — no custom ops needed.
        new Query(name: 'item_query', description: 'Get a country by ISO code', security: 'true'),
        new QueryCollection(name: 'collection_query', description: 'Get all available countries with regions', security: 'true'),
    ],
    provider: CountryProvider::class,
)]
class Country extends CrudResource
{
    public const string MODEL = 'directory/country';

    #[ApiProperty(writable: false, identifier: true, extraProperties: ['modelField' => 'country_id'])]
    public ?string $id = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public string $name = '';

    #[ApiProperty(writable: false)]
    public ?string $iso2Code = null;

    #[ApiProperty(writable: false)]
    public ?string $iso3Code = null;

    /** @var array<int, array<string, mixed>> Regions/states for the country; Region is a plain DTO (not a standalone ApiResource per its own docblock) so kept as Iterable scalar. */
    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public array $availableRegions = [];

    public static function afterLoad(self $dto, object $model): void
    {
        $dto->name = $model->getName() ?? $model->getCountryId() ?? '';

        $regions = [];
        /** @var \Mage_Directory_Helper_Data $helper */
        $helper = \Mage::helper('directory');
        foreach ($model->getRegionCollection() as $mahoRegion) {
            // Plain array shape (not a Region DTO) to match the
            // array<int, array<string, mixed>> property type. Region is a
            // non-ApiResource DTO so the typed-array form trips GraphQL's
            // CursorConnection wrapping with null edges.
            $regions[] = [
                'id'   => (int) $mahoRegion->getRegionId(),
                'code' => $mahoRegion->getCode() ?? '',
                'name' => $helper->getRegionName($mahoRegion),
            ];
        }

        usort($regions, fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        $dto->availableRegions = $regions;
    }
}
