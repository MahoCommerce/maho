<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogInventory
 */

declare(strict_types=1);

namespace Mage\CatalogInventory\Api;

use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\ApiProperty;
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\GraphQl\Mutation;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\RequestBody;
use Maho\ApiPlatform\CrudResource;

#[ApiResource(
    mahoId: 'inventory',
    mahoSection: 'Catalog',
    mahoOperations: ['read' => 'View Stock', 'write' => 'Update Stock'],
    shortName: 'Stock',
    description: 'Fast inventory / stock update resource',
    operations: [
        new Patch(
            uriTemplate: '/inventory/{sku}',
            uriVariables: ['sku' => new Link(fromClass: self::class, identifiers: ['sku'])],
            // A SKU can hold a slash
            requirements: ['sku' => '.+'],
            security: "is_granted('ROLE_ADMIN') or is_granted('inventory/write')",
            description: 'Change some stock fields of the product with this SKU (JSON merge patch): only the fields in the body change, and null resets a field to its default',
            read: false,
            deserialize: false,
        ),
        new Post(
            uriTemplate: '/inventory/bulk',
            status: 200,
            security: "is_granted('ROLE_ADMIN') or is_granted('inventory/write')",
            description: 'Change some stock fields of several products (max 100). Body: items, a list of objects with a sku and the stock fields to change',
            deserialize: false,
            openapi: new OpenApiOperation(requestBody: new RequestBody(content: new \ArrayObject(['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => ['items' => [
                    'type' => 'array',
                    'maxItems' => 100,
                    'description' => 'The stock changes. Each object takes a sku and the fields of PATCH /inventory/{sku}',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'sku' => ['type' => 'string'],
                            'qty' => ['type' => 'number'],
                            'isInStock' => ['type' => 'boolean'],
                            'manageStock' => ['type' => 'boolean'],
                        ],
                        'required' => ['sku'],
                    ],
                ]],
                'required' => ['items'],
            ]]]))),
        ),
    ],
    security: "is_granted('ROLE_ADMIN') or is_granted('inventory/read')",
    graphQlOperations: [
        new Query(name: 'item_query', description: 'Get a stock update', security: "is_granted('ROLE_ADMIN') or is_granted('inventory/read')"),
        new QueryCollection(name: 'collection_query', description: 'Get stock updates', security: "is_granted('ROLE_ADMIN') or is_granted('inventory/read')"),
        new Mutation(
            name: 'update',
            description: 'Update stock for a single product by SKU',
            args: [
                'sku' => ['type' => 'String!'],
                'qty' => ['type' => 'Float!'],
                'isInStock' => ['type' => 'Boolean'],
                'manageStock' => ['type' => 'Boolean'],
                'minQty' => ['type' => 'Float'],
                'minSaleQty' => ['type' => 'Float'],
                'maxSaleQty' => ['type' => 'Float'],
                'backorders' => ['type' => 'Int'],
                'notifyStockQty' => ['type' => 'Float'],
                'isQtyDecimal' => ['type' => 'Boolean'],
                'qtyIncrements' => ['type' => 'Float'],
                'enableQtyIncrements' => ['type' => 'Boolean'],
                'useConfigMinQty' => ['type' => 'Boolean'],
                'useConfigMinSaleQty' => ['type' => 'Boolean'],
                'useConfigMaxSaleQty' => ['type' => 'Boolean'],
                'useConfigBackorders' => ['type' => 'Boolean'],
                'useConfigNotifyStockQty' => ['type' => 'Boolean'],
                'useConfigQtyIncrements' => ['type' => 'Boolean'],
                'useConfigEnableQtyInc' => ['type' => 'Boolean'],
                'useConfigManageStock' => ['type' => 'Boolean'],
            ],
            security: "is_granted('ROLE_ADMIN') or is_granted('inventory/write')",
        ),
        new Mutation(
            name: 'bulkUpdate',
            description: 'Update stock for multiple products',
            args: [
                'items' => ['type' => 'Iterable!'],
            ],
            security: "is_granted('ROLE_ADMIN') or is_granted('inventory/write')",
        ),
    ],
    processor: StockUpdateProcessor::class,
)]
class StockUpdate extends CrudResource
{
    public const string MODEL = 'cataloginventory/stock_item';

    /** Admin ACL gate. Stock changes are gated under product management. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Catalog_ProductController::ADMIN_RESOURCE;

    /** Stock has no admin page of its own: it is a tab of the product page. */
    public const bool ADMIN_RECORD_PAGE = false;

    #[ApiProperty(identifier: true)]
    public string $sku = '';

    public float $qty = 0;

    public ?bool $isInStock = null;

    public ?bool $manageStock = null;

    public ?float $minQty = null;

    public ?float $minSaleQty = null;

    public ?float $maxSaleQty = null;

    #[ApiProperty(description: 'Backorders mode: 0 = no, 1 = allow qty below 0, 2 = allow and notify customer', extraProperties: [EnumSource::KEY => [0, 1, 2]])]
    public ?int $backorders = null;

    public ?float $notifyStockQty = null;

    public ?bool $isQtyDecimal = null;

    public ?float $qtyIncrements = null;

    public ?bool $enableQtyIncrements = null;

    public ?bool $useConfigMinQty = null;

    public ?bool $useConfigMinSaleQty = null;

    public ?bool $useConfigMaxSaleQty = null;

    public ?bool $useConfigBackorders = null;

    public ?bool $useConfigNotifyStockQty = null;

    public ?bool $useConfigQtyIncrements = null;

    public ?bool $useConfigEnableQtyInc = null;

    public ?bool $useConfigManageStock = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?float $previousQty = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public bool $success = false;

    /** @var StockUpdate[]|null Bulk results (null for single updates) */
    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?array $results = null;
}
