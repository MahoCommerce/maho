<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Blog
 */

declare(strict_types=1);

namespace Maho\Blog\Api;

use Maho\ApiPlatform\Metadata\CustomAttributeSchema;
use ApiPlatform\Metadata\ApiProperty;
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\ApiPlatform\Metadata\ValueLists;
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
    mahoSection: 'Content',
    mahoOperations: ['read' => 'View', 'write' => 'Create & Update', 'delete' => 'Delete'],
    shortName: 'BlogCategory',
    description: 'Blog category resource',
    operations: [
        new Get(
            uriTemplate: '/blog-categories/{id}',
            security: 'true',
            description: 'Get a blog category by ID',
        ),
        new GetCollection(
            uriTemplate: '/blog-categories',
            security: 'true',
            description: 'Get blog category collection. Query: parentId (the child categories of a category; 0 for the top-level categories)',
        ),
        new Post(
            uriTemplate: '/blog-categories',
            processor: BlogCategoryProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('blog-categories/write')",
            description: 'Creates a new blog category',
        ),
        new Patch(
            uriTemplate: '/blog-categories/{id}',
            processor: BlogCategoryProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('blog-categories/write')",
            description: 'Change some fields of a blog category (JSON merge patch): only the fields in the body change, and null resets a field to its default. customAttributes changes only the attributes that it holds',
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            uriTemplate: '/blog-categories/{id}',
            processor: BlogCategoryProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('blog-categories/write')",
            description: 'Replace a blog category: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields',
        ),
        new Delete(
            uriTemplate: '/blog-categories/{id}',
            processor: BlogCategoryProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('blog-categories/delete')",
            description: 'Deletes a blog category and its descendants',
        ),
    ],
    graphQlOperations: [
        new Query(
            security: 'true',
            name: 'item_query',
            description: 'Get a blog category by ID',
        ),
        new QueryCollection(
            security: 'true',
            name: 'collection_query',
            extraArgs: [
                'urlKey' => ['type' => 'String'],
                'parentId' => ['type' => 'Int', 'description' => 'The child categories of a category; 0 for the top-level categories'],
                'scope' => ['type' => 'String', 'description' => 'Give "all" to list the records of every store view, the disabled and unpublished ones too, as the admin grid does. It needs backend access. Without it, the list holds only the published records of the current store view'],
            ],
            description: 'Get blog categories, optionally filter by URL key',
        ),
    ],
    provider: BlogCategoryProvider::class,
)]
class BlogCategory extends CrudResource
{
    public const string MODEL = 'blog/category';

    /** Admin ACL gate. Mirrors backend Maho_Blog_Adminhtml_Blog_CategoryController. */
    public const string ADMIN_RESOURCE = \Maho_Blog_Adminhtml_Blog_CategoryController::ADMIN_RESOURCE;

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    public ?string $name = null;
    public ?string $urlKey = null;
    public ?int $parentId = null;

    #[ApiProperty(writable: false)]
    public ?string $path = null;

    #[ApiProperty(writable: false)]
    public int $level = 0;

    public ?int $position = null;
    public ?bool $isActive = null;
    public ?string $metaTitle = null;
    public ?string $metaDescription = null;
    public ?string $metaKeywords = null;
    #[ApiProperty(extraProperties: [EnumSource::KEY => ValueLists::META_ROBOTS])]
    public ?string $metaRobots = null;

    /** @var int[]|null */
    public ?array $stores = null;

    #[ApiProperty(description: 'Attribute set ID. A new category without one takes the default set', security: "has_backend_access('blog-categories')", extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::blogCategoryAttributeSets'])]
    public ?int $attributeSetId = null;

    /** @var array<string, mixed>|null */
    #[ApiProperty(description: 'Values of the user-defined attributes, keyed by attribute code. A multiselect is a list of option IDs, a dropdown an option ID, a Yes/No a boolean, a date Y-m-d. A write takes the attributes of the attribute set of the record. GET /attributes?entityType=blog_category lists the attributes and their options. Admin and API tokens only', security: "has_backend_access('blog-categories')", extraProperties: [CustomAttributeSchema::KEY => 'blog_category', 'computed' => true])]
    public ?array $customAttributes = null;

    #[ApiProperty(writable: false)]
    public ?string $createdAt = null;

    #[ApiProperty(writable: false)]
    public ?string $updatedAt = null;

    #[\Override]
    public function applyToModel(object $model, ?array $sentProperties = null, ?\Mage_Core_Model_Abstract $newModel = null): void
    {
        $customAttributes = $this->customAttributes;
        $this->customAttributes = null;
        try {
            parent::applyToModel($model, $sentProperties, $newModel);
        } finally {
            $this->customAttributes = $customAttributes;
        }
        // A PUT replaces the custom attributes, and so does a null. A PATCH merges the attributes that it sends
        $isReplace = $newModel !== null
            && ($sentProperties === null || ($customAttributes === null && in_array('customAttributes', $sentProperties, true)));
        if ($customAttributes !== null || $isReplace || !$model->getId()) {
            CustomAttributes::apply($model, $customAttributes ?? [], $isReplace);
        }
    }

    public static function afterLoad(self $dto, object $model): void
    {
        $dto->stores = array_map(intval(...), $model->getStores());
        $dto->customAttributes = CustomAttributes::read($model);
    }
}
