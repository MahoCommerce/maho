<?php

/**
 * One index process of System > Index Management.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

namespace Mage\Index\Api;

use ApiPlatform\Metadata\ApiProperty;
use Maho\ApiPlatform\Metadata\EnumSource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use Maho\ApiPlatform\CrudResource;
use Maho\Config\ApiResource;

#[ApiResource(
    mahoLabel: 'Index Management',
    mahoSection: 'System',
    mahoOperations: ['read' => 'View', 'write' => 'Change mode and reindex'],
    shortName: 'IndexProcess',
    description: 'Index process',
    operations: [
        new GetCollection(
            uriTemplate: '/index-processes',
            security: "is_granted('ROLE_ADMIN') or is_granted('index-processes/read')",
            description: 'List the index processes of System > Index Management with their status (pending, working or require_reindex), '
                . 'mode (real_time updates the index on save, manual waits for a reindex) and updateRequired (true when unprocessed or failed events exist).',
            paginationEnabled: false,
        ),
        new Get(
            uriTemplate: '/index-processes/{id}',
            requirements: ['id' => '\d+'],
            security: "is_granted('ROLE_ADMIN') or is_granted('index-processes/read')",
            description: 'Get one index process by its id.',
        ),
        new Patch(
            uriTemplate: '/index-processes/{id}',
            requirements: ['id' => '\d+'],
            read: false,
            deserialize: false,
            security: "is_granted('ROLE_ADMIN') or is_granted('index-processes/write')",
            description: 'Change the mode of one index process. Body: mode (real_time or manual). Response: the index process after the change.',
        ),
        new Post(
            uriTemplate: '/index-processes/{id}/reindex',
            name: 'index_process_reindex',
            requirements: ['id' => '\d+'],
            status: 200,
            read: false,
            deserialize: false,
            security: "is_granted('ROLE_ADMIN') or is_granted('index-processes/write')",
            description: 'Rebuild one index now and wait until it is done. The call runs the reindex in the request, so it can take minutes on a large catalog. '
                . 'An index that is already working is refused. Response: the index process after the reindex.',
        ),
        new Post(
            uriTemplate: '/index-processes/reindex-all',
            name: 'index_process_reindex_all',
            status: 200,
            read: false,
            deserialize: false,
            security: "is_granted('ROLE_ADMIN') or is_granted('index-processes/write')",
            description: 'Rebuild every index now and wait until all are done. The call runs the reindex in the request, so it can take many minutes on a large catalog. '
                . 'Response: success, reindexed (the number of processes) and processes (the index processes after the reindex).',
        ),
    ],
    security: "is_granted('ROLE_ADMIN') or is_granted('index-processes/read')",
    graphQlOperations: [
        new Query(
            name: 'item_query',
            description: 'Get an index process by its id',
            security: "is_granted('ROLE_ADMIN') or is_granted('index-processes/read')",
        ),
        new QueryCollection(
            name: 'collection_query',
            description: 'List the index processes',
            security: "is_granted('ROLE_ADMIN') or is_granted('index-processes/read')",
        ),
    ],
    provider: IndexProcessProvider::class,
    processor: IndexProcessProcessor::class,
)]
class IndexProcess extends CrudResource
{
    public const string MODEL = 'index/process';

    /** Admin ACL gate. Mirrors backend Mage_Index_Adminhtml_ProcessController. */
    public const string ADMIN_RESOURCE = \Mage_Index_Adminhtml_ProcessController::ADMIN_RESOURCE;

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    #[ApiProperty(description: 'Code of the indexer, for example catalog_product_price or catalogsearch_fulltext', writable: false)]
    public string $indexerCode = '';

    #[ApiProperty(description: 'Name of the index', writable: false, extraProperties: ['computed' => true])]
    public ?string $name = null;

    #[ApiProperty(description: 'What the index holds', writable: false, extraProperties: ['computed' => true])]
    public ?string $description = null;

    #[ApiProperty(description: 'pending (ready), working (a reindex runs) or require_reindex (the index is out of date)', writable: false)]
    public ?string $status = null;

    #[ApiProperty(description: 'real_time (update on save) or manual (update only on reindex)', extraProperties: [EnumSource::KEY => ['real_time', 'manual']])]
    public ?string $mode = null;

    #[ApiProperty(description: 'Start of the last reindex, UTC', writable: false)]
    public ?string $startedAt = null;

    #[ApiProperty(description: 'End of the last reindex, UTC', writable: false)]
    public ?string $endedAt = null;

    #[ApiProperty(description: 'True when index events wait for this process, or when the update of an event failed', writable: false, extraProperties: ['computed' => true])]
    public bool $updateRequired = false;

    public static function afterLoad(self $dto, object $model): void
    {
        /** @var \Mage_Index_Model_Process $model */
        $indexer = $model->getIndexer();
        $dto->name = $indexer->getName();
        $dto->description = $indexer->getDescription();
        /** @var \Mage_Index_Model_Resource_Event $eventResource */
        $eventResource = \Mage::getResourceSingleton('index/event');
        $dto->updateRequired = $eventResource->hasUnprocessedEvents($model) || $eventResource->hasFailedEvents($model);
        if ($model->isLocked()) {
            $dto->status = \Mage_Index_Model_Process::STATUS_RUNNING;
        }
    }
}
