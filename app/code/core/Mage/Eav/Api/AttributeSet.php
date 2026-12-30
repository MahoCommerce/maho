<?php

/**
 * An attribute set of any entity type that the admin manages, with its groups.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

namespace Mage\Eav\Api;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\RequestBody;
use Maho\ApiPlatform\CrudResource;
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\ApiPlatform\Metadata\ValueLists;
use Maho\Config\ApiResource;

#[ApiResource(
    mahoLabel: 'Attribute Sets',
    mahoSection: 'System',
    mahoOperations: Attribute::PERMISSIONS,
    // The processor loads and checks the set itself, so writes skip the provider read
    mahoSelfResolvingWrites: true,
    shortName: 'AttributeSet',
    description: 'The attribute sets of products, categories, customers, customer addresses, CMS pages, blog posts and blog categories',
    operations: [
        new Get(
            uriTemplate: '/attribute-sets/{id}',
            requirements: ['id' => '\d+'],
            security: self::SECURITY_READ,
            description: 'Get an attribute set of any entity type by ID, with its groups and the attributes of each group',
        ),
        new GetCollection(
            uriTemplate: '/attribute-sets',
            security: self::SECURITY_READ,
            description: 'List the attribute sets of an entity type. '
                . 'Query: entityType (required): ' . Attribute::ENTITY_TYPE_LIST,
        ),
        new Post(
            uriTemplate: '/attribute-sets',
            deserialize: false,
            openapi: new OpenApiOperation(requestBody: new RequestBody(content: new \ArrayObject(['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => [
                    'entityType' => ['type' => 'string', 'description' => 'catalog_product, catalog_category, customer, customer_address, blog_post or blog_category'],
                    'name' => self::NAME,
                    'skeletonId' => ['type' => 'integer', 'description' => 'The ID of the set of the same entity type whose groups and attributes the new set copies. Default: the default set of the entity type'],
                ],
                'required' => ['entityType', 'name'],
            ]]]))),
            security: self::SECURITY_WRITE,
            description: 'Create an attribute set. Body: entityType (required), name (required, unique for the entity type), skeletonId (the ID of an existing set whose groups and attributes the new set copies; default: the default set of the entity type). '
                . 'CMS pages have one set, so a new one is an error',
        ),
        new Patch(
            uriTemplate: '/attribute-sets/{id}',
            requirements: ['id' => '\d+'],
            deserialize: false,
            openapi: new OpenApiOperation(requestBody: new RequestBody(content: new \ArrayObject([
                'application/merge-patch+json' => ['schema' => ['type' => 'object', 'properties' => ['name' => self::NAME]]],
                'application/json' => ['schema' => ['type' => 'object', 'properties' => ['name' => self::NAME]]],
            ]))),
            security: self::SECURITY_WRITE,
            description: 'Rename an attribute set. Body: name',
        ),
        new Delete(
            uriTemplate: '/attribute-sets/{id}',
            requirements: ['id' => '\d+'],
            security: self::SECURITY_DELETE,
            description: 'Delete an attribute set. The products that use a product set are deleted with it. The categories, the blog posts and the blog categories of a set move to the default set, and lose their values of the attributes that the default set does not have. '
                . 'The customer groups of a customer or address set use the default set, and the customers keep their values. The default set of an entity type cannot be deleted',
        ),
        new Post(
            uriTemplate: '/attribute-sets/{id}/groups',
            name: 'attribute_set_group_create',
            requirements: ['id' => '\d+'],
            deserialize: false,
            openapi: new OpenApiOperation(requestBody: new RequestBody(content: new \ArrayObject(['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => self::GROUP_BODY,
                'required' => ['name'],
            ]]]))),
            security: self::SECURITY_WRITE,
            description: 'Add an attribute group (a tab or a part of a form) to an attribute set. Body: name (required, unique in the set), sortOrder, labels (an object of store view ID to label). Response: the attribute set',
        ),
        new Patch(
            uriTemplate: '/attribute-sets/{id}/groups/{groupId}',
            name: 'attribute_set_group_update',
            requirements: ['id' => '\d+', 'groupId' => '\d+'],
            deserialize: false,
            openapi: new OpenApiOperation(requestBody: new RequestBody(content: new \ArrayObject([
                'application/merge-patch+json' => ['schema' => ['type' => 'object', 'properties' => self::GROUP_BODY]],
                'application/json' => ['schema' => ['type' => 'object', 'properties' => self::GROUP_BODY]],
            ]))),
            security: self::SECURITY_WRITE,
            description: 'Change a group of an attribute set. Only the fields in the body change: name, sortOrder, labels (a store view ID with null removes that label). Response: the attribute set',
        ),
        new Delete(
            uriTemplate: '/attribute-sets/{id}/groups/{groupId}',
            name: 'attribute_set_group_delete',
            requirements: ['id' => '\d+', 'groupId' => '\d+'],
            security: self::SECURITY_WRITE,
            description: 'Delete a group of an attribute set. Its user defined attributes leave the set, as with DELETE /attribute-sets/{id}/attributes/{attributeId}. A group that holds a system attribute, or an attribute that configurable products of the set use, cannot be deleted: assign these attributes to another group first',
        ),
        new Post(
            uriTemplate: '/attribute-sets/{id}/attributes',
            name: 'attribute_set_attribute_assign',
            requirements: ['id' => '\d+'],
            // The attribute can be in the set already, and the action then moves it
            status: 200,
            deserialize: false,
            openapi: new OpenApiOperation(requestBody: new RequestBody(content: new \ArrayObject(['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => self::ASSIGN_BODY,
            ]]]))),
            security: self::SECURITY_WRITE,
            description: 'Assign an attribute of the entity type to a group of an attribute set, or move it to another group. Body: attributeId or attributeCode (required), groupId or groupName (required), sortOrder. Response: the attribute set',
        ),
        new Delete(
            uriTemplate: '/attribute-sets/{id}/attributes/{attributeId}',
            name: 'attribute_set_attribute_unassign',
            requirements: ['id' => '\d+', 'attributeId' => '\d+'],
            security: self::SECURITY_WRITE,
            description: 'Remove a user defined attribute from an attribute set. The products, categories and blog records of the set lose their values for it. Customers, addresses and CMS pages keep them. '
                . 'A system attribute, or an attribute that configurable products of the set use, cannot be removed',
        ),
    ],
    // A group with no label for a store view gives labels as {} and not as []
    normalizationContext: ['preserve_empty_objects' => true],
    security: self::SECURITY_READ,
    graphQlOperations: [
        new Query(
            name: 'item_query',
            description: 'Get an attribute set by ID (canonical)',
            security: self::SECURITY_READ,
        ),
        new QueryCollection(
            name: 'collection_query',
            description: 'Get the attribute sets of an entity type (canonical)',
            security: self::SECURITY_READ,
            extraArgs: [
                'entityType' => ['type' => 'String!', 'description' => Attribute::ENTITY_TYPE_LIST],
            ],
        ),
    ],
    provider: AttributeSetProvider::class,
    processor: AttributeSetProcessor::class,
)]
class AttributeSet extends CrudResource
{
    public const string MODEL = 'eav/entity_attribute_set';
    public const string PRIMARY_KEY = 'attribute_set_id';

    public const string PERMISSION_RESOURCE = 'attribute-sets';

    /** The admin page of the products. Each other entity type gives its page in Mage_Eav_Model_Entity_Attribute_AdminPageSettings. */
    public const string PRODUCT_ADMIN_RESOURCE = \Mage_Adminhtml_Catalog_Product_SetController::ADMIN_RESOURCE;

    /** An admin needs one of these. The provider and the processor then check the page of the entity type. */
    public const array ADMIN_RESOURCE = [\Mage_Adminhtml_Eav_SetController::ADMIN_RESOURCE, self::PRODUCT_ADMIN_RESOURCE];

    public const string SECURITY_READ = "is_granted('ROLE_ADMIN')"
        . " or is_granted('attribute-sets/blog_category.read')"
        . " or is_granted('attribute-sets/blog_post.read')"
        . " or is_granted('attribute-sets/catalog_category.read')"
        . " or is_granted('attribute-sets/catalog_product.read')"
        . " or is_granted('attribute-sets/cms_page.read')"
        . " or is_granted('attribute-sets/customer.read')"
        . " or is_granted('attribute-sets/customer_address.read')";

    public const string SECURITY_WRITE = "is_granted('ROLE_ADMIN')"
        . " or is_granted('attribute-sets/blog_category.write')"
        . " or is_granted('attribute-sets/blog_post.write')"
        . " or is_granted('attribute-sets/catalog_category.write')"
        . " or is_granted('attribute-sets/catalog_product.write')"
        . " or is_granted('attribute-sets/cms_page.write')"
        . " or is_granted('attribute-sets/customer.write')"
        . " or is_granted('attribute-sets/customer_address.write')";

    public const string SECURITY_DELETE = "is_granted('ROLE_ADMIN')"
        . " or is_granted('attribute-sets/blog_category.delete')"
        . " or is_granted('attribute-sets/blog_post.delete')"
        . " or is_granted('attribute-sets/catalog_category.delete')"
        . " or is_granted('attribute-sets/catalog_product.delete')"
        . " or is_granted('attribute-sets/cms_page.delete')"
        . " or is_granted('attribute-sets/customer.delete')"
        . " or is_granted('attribute-sets/customer_address.delete')";

    private const array NAME = ['type' => 'string', 'description' => 'Name of the attribute set, unique among the sets of the entity type, at most 255 characters'];

    private const array GROUP_BODY = [
        'name' => ['type' => 'string', 'description' => 'Name of the group, unique in the set, at most 255 characters'],
        'sortOrder' => ['type' => ['integer', 'null'], 'description' => 'Position of the group among the groups of the set. Default, and 0: after the last group'],
        'labels' => ['type' => ['object', 'null'], 'additionalProperties' => ['type' => ['string', 'null']], 'description' => 'Labels by store view ID, for example {"2": "Firma"}. A store view with no label shows the name. null or an empty label removes the label of that store view'],
    ];

    private const array ASSIGN_BODY = [
        'attributeId' => ['type' => 'integer', 'description' => 'ID of the attribute. Give attributeId or attributeCode'],
        'attributeCode' => ['type' => 'string', 'description' => 'Code of the attribute. Give attributeId or attributeCode'],
        'groupId' => ['type' => 'integer', 'description' => 'ID of a group of the set. Give groupId or groupName'],
        'groupName' => ['type' => 'string', 'description' => 'Name of a group of the set. Give groupId or groupName'],
        'sortOrder' => ['type' => 'integer', 'description' => 'Position of the attribute in the group, 0 or more. Default: after the last attribute of the group'],
    ];

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    #[ApiProperty(description: 'Entity type of the set', writable: false, extraProperties: ['computed' => true, EnumSource::KEY => ValueLists::class . '::attributeEntityTypes'])]
    public ?string $entityType = null;

    #[ApiProperty(description: 'Attribute set name', writable: false)]
    public ?string $attributeSetName = null;

    /**
     * Attribute codes assigned to this set. Populated by the provider.
     *
     * @var string[]
     */
    #[ApiProperty(description: 'Attribute codes assigned to this set', writable: false, extraProperties: ['computed' => true])]
    public array $attributeCodes = [];

    /**
     * Attribute groups with their assigned attributes. Populated by the provider.
     *
     * @var array<array{id: int, name: string, sortOrder: int, labels: \ArrayObject<int, string>, attributes: array<array{id: int, code: string, sortOrder: int}>}>
     */
    #[ApiProperty(description: 'Attribute groups: [{id, name, sortOrder, labels, attributes: [{id, code, sortOrder}]}]. labels is an object of store view ID to label', writable: false, extraProperties: ['computed' => true])]
    public array $groups = [];
}
