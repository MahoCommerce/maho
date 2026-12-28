<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cms
 */

declare(strict_types=1);

namespace Mage\Cms\Api;

use ApiPlatform\Metadata\ApiProperty;
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use Maho\ApiPlatform\CrudResource;

#[ApiResource(
    mahoLabel: 'CMS Blocks',
    mahoSection: 'Content',
    mahoOperations: ['read' => 'View', 'write' => 'Create & Update', 'delete' => 'Delete'],
    shortName: 'CmsBlock',
    description: 'CMS Block resource',
    operations: [
        new Get(uriTemplate: '/cms-blocks/{id}', security: 'true', description: 'Get a CMS block by ID. A guest or a customer gets an enabled block of the store view. Admin and API tokens with CMS block access also get disabled blocks and the blocks of other store views'),
        new GetCollection(uriTemplate: '/cms-blocks', security: 'true', description: 'Get CMS blocks. A guest or a customer gets the enabled blocks of the store view. With identifier, it returns the one block that the store view shows. With scope "all", admin and API tokens get the blocks of every store view, the disabled ones too'),
        new Post(
            uriTemplate: '/cms-blocks',
            processor: CmsBlockProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('cms-blocks/write')",
            description: 'Creates a new CMS block',
        ),
        new Patch(
            uriTemplate: '/cms-blocks/{id}',
            processor: CmsBlockProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('cms-blocks/write')",
            description: 'Change some fields of a CMS block (JSON merge patch): only the fields in the body change, and null resets a field to its default',
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            uriTemplate: '/cms-blocks/{id}',
            processor: CmsBlockProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('cms-blocks/write')",
            description: 'Replace a CMS block: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields',
        ),
        new Delete(
            uriTemplate: '/cms-blocks/{id}',
            processor: CmsBlockProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('cms-blocks/delete')",
            description: 'Deletes a CMS block',
        ),
    ],
    graphQlOperations: [
        new Query(name: 'item_query', description: 'Get a CMS block by ID. A guest or a customer gets an enabled block of the store view. Admin and API tokens with CMS block access also get disabled blocks and the blocks of other store views', security: 'true'),
        new QueryCollection(
            name: 'collection_query',
            description: 'Get CMS blocks. A guest or a customer gets the enabled blocks of the store view. With identifier, it returns the one block that the store view shows. With scope "all", admin and API tokens get the blocks of every store view, the disabled ones too',
            security: 'true',
            extraArgs: [
                'createdFrom' => ['type' => 'String', 'description' => 'Created at or after this UTC date or datetime; a bare date means from 00:00:00'],
                'createdTo' => ['type' => 'String', 'description' => 'Created at or before this UTC date or datetime; a bare date includes the whole day'],
                'updatedSince' => ['type' => 'String', 'description' => 'Updated at or after this UTC date or datetime'],
                'identifier' => ['type' => 'String', 'description' => 'Exact identifier lookup. Returns one block, or with scope "all", every block with this identifier'],
                'search' => ['type' => 'String', 'description' => 'Partial match on the block title, content or identifier'],
                'scope' => ['type' => 'String', 'description' => 'Give "all" to list the records of every store view, the disabled and unpublished ones too, as the admin grid does. It needs backend access. Without it, the list holds only the published records of the current store view'],
            ],
        ),
    ],
    provider: CmsBlockProvider::class,
    processor: CmsBlockProcessor::class,
)]
class CmsBlock extends CrudResource
{
    public const string MODEL = 'cms/block';

    /** Admin ACL gate. Mirrors backend Mage_Adminhtml_Cms_BlockController. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Cms_BlockController::ADMIN_RESOURCE;

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    public string $identifier = '';
    public string $title = '';
    public ?string $content = null;

    #[ApiProperty(writable: false, extraProperties: [EnumSource::KEY => ['enabled', 'disabled'], 'computed' => true, 'writeAs' => 'isActive'])]
    public string $status = 'enabled';

    public ?bool $isActive = null;

    /** @var int[]|null */
    #[ApiProperty(description: 'Store view ids the block belongs to. 0 means every store view. Several blocks can share an identifier, one per store view, and the store view\'s own block wins over the one for every store view.')]
    public ?array $stores = null;

    #[ApiProperty(writable: false, extraProperties: ['modelField' => 'creation_time'])]
    public ?string $createdAt = null;

    #[ApiProperty(writable: false, extraProperties: ['modelField' => 'update_time'])]
    public ?string $updatedAt = null;

    /**
     * Enrich DTO with computed fields after model data is mapped.
     */
    public static function afterLoad(self $dto, object $model): void
    {
        $dto->content = self::filterContent($dto->content ?? '');
        $dto->status = ($dto->isActive ?? false) ? 'enabled' : 'disabled';

        if (method_exists($model->getResource(), 'lookupStoreIds')) {
            $dto->stores = array_map(intval(...), $model->getResource()->lookupStoreIds($model->getId()));
        }
    }
}
