<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

namespace Mage\Core\Api;

use ApiPlatform\Metadata\ApiProperty;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Maho\ApiPlatform\CrudResource;

#[ApiResource(
    mahoLabel: 'Stores & Store Views',
    mahoSection: 'System',
    mahoOperations: ['read' => 'View', 'write' => 'Manage'],
    shortName: 'Store',
    description: 'Store and website listing',
    operations: [
        new GetCollection(
            uriTemplate: '/stores',
            name: 'list_stores',
            provider: StoreProvider::class,
            security: 'true',
            description: 'List all active stores and websites',
            paginationEnabled: false,
        ),
        new Get(
            uriTemplate: '/stores/{id}',
            name: 'get_store',
            requirements: ['id' => '\d+'],
            provider: StoreProvider::class,
            security: 'true',
            description: 'Get a single active store by ID',
        ),
        new Post(
            uriTemplate: '/stores/switch/{storeCode}',
            name: 'switch_store',
            // String-typed Link so the converter passes the code through; the
            // processor resolves it itself, so skip the read phase.
            uriVariables: ['storeCode' => new Link(fromClass: self::class, identifiers: ['code'])],
            status: 200,
            read: false,
            processor: StoreProcessor::class,
            security: 'true',
            description: 'Switch current store context',
            // A session switch means nothing to a stateless MCP client, and an agent mistakes it for a write.
            extraProperties: ['maho_mcp' => false],
        ),
    ],
    security: 'true',
)]
class Store extends CrudResource
{
    public const string MODEL = 'core/store';

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    #[ApiProperty(writable: false)]
    public string $code = '';

    #[ApiProperty(writable: false)]
    public string $name = '';

    #[ApiProperty(writable: false)]
    public ?int $websiteId = null;

    #[ApiProperty(writable: false)]
    public ?int $groupId = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $groupName = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?int $rootCategoryId = null;

    #[ApiProperty(writable: false)]
    public bool $isActive = true;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $baseUrl = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $baseLinkUrl = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $baseMediaUrl = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $locale = null;

    /** @var array{base: string, default: string}|null */
    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?array $currency = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?bool $success = null;

    public static function afterLoad(self $dto, object $model): void
    {
        $storeGroup = \Mage::app()->getGroup($model->getGroupId());
        $dto->groupName = $storeGroup ? $storeGroup->getName() : null;
        $dto->rootCategoryId = (int) $model->getRootCategoryId();
        $dto->baseUrl = $model->getBaseUrl(\Mage_Core_Model_Store::URL_TYPE_WEB);
        $dto->baseLinkUrl = $model->getBaseUrl(\Mage_Core_Model_Store::URL_TYPE_LINK);
        $dto->baseMediaUrl = $model->getBaseUrl(\Mage_Core_Model_Store::URL_TYPE_MEDIA);
        $dto->locale = \Mage::getStoreConfig('general/locale/code', $model);
        $dto->currency = [
            'base' => $model->getBaseCurrencyCode(),
            'default' => $model->getDefaultCurrencyCode(),
        ];
    }
}
