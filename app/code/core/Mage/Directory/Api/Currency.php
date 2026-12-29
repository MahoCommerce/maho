<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Directory
 */

declare(strict_types=1);

namespace Mage\Directory\Api;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use Maho\ApiPlatform\CrudResource;

#[ApiResource(
    shortName: 'Currency',
    description: 'Available currencies with exchange rates',
    operations: [
        new GetCollection(
            uriTemplate: '/stores/currencies',
            name: 'list_currencies',
            security: 'true',
            description: 'Get available currencies with exchange rates',
            paginationEnabled: false,
        ),
    ],
    security: 'true',
    provider: CurrencyProvider::class,
)]
class Currency extends CrudResource
{
    public const string MODEL = 'directory/currency';

    #[ApiProperty(writable: false, identifier: true, extraProperties: ['modelField' => 'currency_code'])]
    public string $code = '';

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $symbol = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?float $exchangeRate = null;
}
