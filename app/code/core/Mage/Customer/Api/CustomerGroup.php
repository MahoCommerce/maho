<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

namespace Mage\Customer\Api;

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
    mahoLabel: 'Customer Groups',
    mahoSection: 'Customers',
    mahoOperations: ['read' => 'View', 'write' => 'Create & Update', 'delete' => 'Delete'],
    shortName: 'CustomerGroup',
    description: 'Customer Group resource',
    operations: [
        new Get(
            uriTemplate: '/customer-groups/{id}',
            security: "is_granted('ROLE_ADMIN') or is_granted('customer-groups/read')",
            description: 'Get a customer group by ID, with its tax class. The group of a customer decides the group prices, the price rules and the customer tax class that apply. Group 0 is NOT LOGGED IN: the group of the guests',
        ),
        new GetCollection(
            uriTemplate: '/customer-groups',
            security: "is_granted('ROLE_ADMIN') or is_granted('customer-groups/read')",
            description: 'Get the customer groups, with their tax classes. Group 0 is NOT LOGGED IN: the group of the guests',
        ),
        new Post(
            uriTemplate: '/customer-groups',
            processor: CustomerGroupProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('customer-groups/write')",
            description: 'Creates a new customer group',
        ),
        new Patch(
            uriTemplate: '/customer-groups/{id}',
            processor: CustomerGroupProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('customer-groups/write')",
            description: 'Change some fields of a customer group (JSON merge patch): only the fields in the body change, and null resets a field to its default',
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            uriTemplate: '/customer-groups/{id}',
            processor: CustomerGroupProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('customer-groups/write')",
            description: 'Replace a customer group: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields',
        ),
        new Delete(
            uriTemplate: '/customer-groups/{id}',
            processor: CustomerGroupProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('customer-groups/delete')",
            description: 'Deletes a customer group',
        ),
    ],
    graphQlOperations: [
        new Query(
            name: 'item_query',
            description: 'Get a customer group by ID, with its tax class. The group of a customer decides the group prices, the price rules and the customer tax class that apply. Group 0 is NOT LOGGED IN: the group of the guests',
            security: "is_granted('ROLE_ADMIN') or is_granted('customer-groups/read')",
        ),
        new QueryCollection(
            name: 'collection_query',
            description: 'Get the customer groups, with their tax classes. Group 0 is NOT LOGGED IN: the group of the guests',
            // Customer groups are a small, fixed enumerable set — expose them as
            // a plain GraphQL list rather than a paginated cursor connection.
            paginationEnabled: false,
            security: "is_granted('ROLE_ADMIN') or is_granted('customer-groups/read')",
            extraArgs: [
                'search' => ['type' => 'String', 'description' => 'Partial match on the group code'],
            ],
        ),
    ],
    provider: CustomerGroupProvider::class,
    processor: CustomerGroupProcessor::class,
)]
class CustomerGroup extends CrudResource
{
    public const string MODEL = 'customer/group';

    public const string PRIMARY_KEY = 'customer_group_id';

    /** Admin ACL gate. Mirrors backend Mage_Adminhtml_Customer_GroupController. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Customer_GroupController::ADMIN_RESOURCE;

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    #[ApiProperty(extraProperties: ['modelField' => 'customer_group_code'])]
    public string $code = '';

    #[ApiProperty(extraProperties: [EnumSource::KEY => 'tax/class_source_customer'])]
    public ?int $taxClassId = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $taxClassName = null;

    #[ApiProperty(description: 'Attribute set of the customers of the group. Null uses the default customer set', extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::customerAttributeSets'])]
    public ?int $customerAttributeSetId = null;

    #[ApiProperty(description: 'Attribute set of the addresses of the customers of the group. Null uses the default address set', extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::customerAddressAttributeSets'])]
    public ?int $customerAddressAttributeSetId = null;

    /**
     * Enrich DTO with the resolved tax class name after model data is mapped.
     */
    public static function afterLoad(self $dto, object $model): void
    {
        if ($dto->taxClassId !== null) {
            $taxClass = \Mage::getModel('tax/class')->load($dto->taxClassId);
            $dto->taxClassName = $taxClass->getId() ? $taxClass->getClassName() : null;
        }
    }
}
