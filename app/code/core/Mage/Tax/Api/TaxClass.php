<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

namespace Mage\Tax\Api;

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
    mahoLabel: 'Tax Classes',
    mahoSection: 'Tax',
    mahoOperations: ['read' => 'View', 'write' => 'Create & Update', 'delete' => 'Delete'],
    shortName: 'TaxClass',
    description: 'Tax Class resource',
    operations: [
        new Get(
            uriTemplate: '/tax-classes/{id}',
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-classes/read')",
            description: 'Get a tax class by ID. A PRODUCT class is set on a product, and a CUSTOMER class on a customer group. A tax rule gives tax rates to a pair of a customer class and a product class',
        ),
        new GetCollection(
            uriTemplate: '/tax-classes',
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-classes/read')",
            description: 'Get the tax classes. Give classType to get only the PRODUCT or only the CUSTOMER classes',
        ),
        new Post(
            uriTemplate: '/tax-classes',
            processor: TaxClassProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-classes/write')",
            description: 'Creates a new tax class',
        ),
        new Patch(
            uriTemplate: '/tax-classes/{id}',
            processor: TaxClassProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-classes/write')",
            description: 'Change some fields of a tax class (JSON merge patch): only the fields in the body change, and null resets a field to its default',
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            uriTemplate: '/tax-classes/{id}',
            processor: TaxClassProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-classes/write')",
            description: 'Replace a tax class: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields',
        ),
        new Delete(
            uriTemplate: '/tax-classes/{id}',
            processor: TaxClassProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-classes/delete')",
            description: 'Deletes a tax class',
        ),
    ],
    graphQlOperations: [
        new Query(
            name: 'item_query',
            description: 'Get a tax class by ID. A PRODUCT class is set on a product, and a CUSTOMER class on a customer group. A tax rule gives tax rates to a pair of a customer class and a product class',
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-classes/read')",
        ),
        new QueryCollection(
            name: 'collection_query',
            description: 'Get the tax classes. Give classType to get only the PRODUCT or only the CUSTOMER classes',
            security: "is_granted('ROLE_ADMIN') or is_granted('tax-classes/read')",
            extraArgs: [
                'search' => ['type' => 'String', 'description' => 'Partial match on the class name'],
                'classType' => ['type' => 'String', 'description' => 'Either CUSTOMER or PRODUCT'],
            ],
        ),
    ],
    provider: TaxClassProvider::class,
    processor: TaxClassProcessor::class,
)]
class TaxClass extends CrudResource
{
    public const string MODEL = 'tax/class';

    public const string PRIMARY_KEY = 'class_id';

    /**
     * Admin ACL gate. Both Customer and Product tax class admin pages live under
     * sales/tax (Mage_Adminhtml_Tax_ClassController declares no ADMIN_RESOURCE of
     * its own), so gate the unified resource at the parent tax node.
     */
    public const string ADMIN_RESOURCE = 'sales/tax';

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    #[ApiProperty(extraProperties: ['modelField' => 'class_name'])]
    public string $className = '';

    #[ApiProperty(extraProperties: [EnumSource::KEY => ['PRODUCT', 'CUSTOMER'], 'modelField' => 'class_type'])]
    public string $classType = 'PRODUCT';
}
