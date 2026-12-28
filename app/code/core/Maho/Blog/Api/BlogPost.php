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
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\RequestBody;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use Maho\ApiPlatform\CrudResource;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

#[ApiResource(
    mahoSection: 'Content',
    mahoOperations: ['read' => 'View', 'write' => 'Create & Update', 'delete' => 'Delete'],
    shortName: 'BlogPost',
    description: 'Blog post resource',
    operations: [
        new Get(
            uriTemplate: '/blog-posts/{id}',
            security: 'true',
            description: 'Get a blog post by ID',
        ),
        new GetCollection(
            uriTemplate: '/blog-posts',
            security: 'true',
            description: 'Get blog post collection',
        ),
        new Post(
            uriTemplate: '/blog-posts',
            processor: BlogPostProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('blog-posts/write')",
            description: 'Creates a new blog post',
        ),
        new Patch(
            uriTemplate: '/blog-posts/{id}',
            processor: BlogPostProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('blog-posts/write')",
            description: 'Change some fields of a blog post (JSON merge patch): only the fields in the body change, and null resets a field to its default. customAttributes changes only the attributes that it holds',
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            uriTemplate: '/blog-posts/{id}',
            processor: BlogPostProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('blog-posts/write')",
            description: 'Replace a blog post: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields',
        ),
        new Delete(
            uriTemplate: '/blog-posts/{id}',
            processor: BlogPostProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('blog-posts/delete')",
            description: 'Deletes a blog post',
        ),
        new Post(
            uriTemplate: '/blog-posts/{id}/image',
            name: 'blog_post_image_upload',
            requirements: ['id' => '\d+'],
            status: 200,
            read: false,
            deserialize: false,
            processor: BlogPostImageProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('blog-posts/write')",
            description: 'Uploads the image of a blog post and replaces the current image. Body: base64 (a JPEG, PNG, GIF, WEBP or AVIF image, at most 5 MB after decoding), filename (for example photo.jpg). Response: the blog post',
            // The processor reads the raw body, so no writable property of the DTO describes it
            openapi: new OpenApiOperation(
                responses: ['200' => new OpenApiResponse(description: 'The blog post with its new image')],
                summary: 'Upload the image of a blog post',
                description: 'Saves the image under media/blog as the admin does, replaces the current image and deletes the old file. Returns the blog post.',
                requestBody: new RequestBody(
                    content: new \ArrayObject([
                        'application/json' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'base64' => ['type' => 'string', 'format' => 'byte', 'description' => 'The image file, base64 encoded. At most 5 MB after decoding'],
                                    'filename' => ['type' => 'string', 'description' => 'The file name, for example photo.jpg. The file is saved under media/blog with this name, or with a number added when the name is in use'],
                                ],
                                'required' => ['base64', 'filename'],
                            ],
                        ],
                    ]),
                ),
            ),
        ),
        new Delete(
            uriTemplate: '/blog-posts/{id}/image',
            name: 'blog_post_image_delete',
            requirements: ['id' => '\d+'],
            read: false,
            processor: BlogPostImageProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('blog-posts/write')",
            description: 'Removes the image of a blog post and deletes its file, as the "Delete Image" checkbox of the admin does',
            openapi: new OpenApiOperation(
                responses: ['204' => new OpenApiResponse(description: 'The image is removed')],
                summary: 'Remove the image of a blog post',
                description: 'Removes the image of a blog post and deletes its file, as the "Delete Image" checkbox of the admin does.',
            ),
        ),
    ],
    graphQlOperations: [
        new Query(
            security: 'true',
            name: 'item_query',
            description: 'Get a blog post by ID',
        ),
        new QueryCollection(
            security: 'true',
            name: 'collection_query',
            // extraArgs (not args) so the auto-generated cursor pagination
            // args (first/last/before/after) survive alongside the lookup arg.
            extraArgs: [
                'urlKey' => ['type' => 'String', 'description' => 'Exact URL-key lookup (returns 0 or 1 post)'],
                'search' => ['type' => 'String', 'description' => 'Partial match on the post title or body'],
                'scope' => ['type' => 'String', 'description' => 'Give "all" to list the records of every store view, the disabled and unpublished ones too, as the admin grid does. It needs backend access. Without it, the list holds only the published records of the current store view'],
                'categoryId' => ['type' => 'Int', 'description' => 'Only posts in this blog category'],
                'createdFrom' => ['type' => 'String', 'description' => 'Created at or after this UTC date or datetime; a bare date means from 00:00:00'],
                'createdTo' => ['type' => 'String', 'description' => 'Created at or before this UTC date or datetime; a bare date includes the whole day'],
                'updatedSince' => ['type' => 'String', 'description' => 'Updated at or after this UTC date or datetime'],
            ],
            description: 'Get blog posts, optionally filter by URL key',
        ),
    ],
    provider: BlogPostProvider::class,
)]
class BlogPost extends CrudResource
{
    public const string MODEL = 'blog/post';

    /** Admin ACL gate. Mirrors backend Maho_Blog_Adminhtml_Blog_PostController. */
    public const string ADMIN_RESOURCE = \Maho_Blog_Adminhtml_Blog_PostController::ADMIN_RESOURCE;

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    public string $title = '';
    public string $urlKey = '';
    public ?string $content = null;
    public ?string $shortContent = null;
    public ?string $image = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $imageUrl = null;

    public ?string $publishDate = null;
    public ?string $metaTitle = null;
    public ?string $metaDescription = null;
    public ?string $metaKeywords = null;
    #[ApiProperty(extraProperties: [EnumSource::KEY => ValueLists::META_ROBOTS])]
    public ?string $metaRobots = null;

    #[ApiProperty(writable: false, extraProperties: [EnumSource::KEY => ['enabled', 'disabled'], 'computed' => true, 'writeAs' => 'isActive'])]
    public string $status = 'enabled';

    public ?bool $isActive = null;

    /** @var int[]|null */
    public ?array $stores = null;

    /**
     * Reads always contain plain integer ids. Writes accept either shape,
     * mixed freely: a bare id, or an {id, position} object to also set the
     * blog_post_category.position of that assignment.
     * @var array<int|array{id: int, position?: int}>|null
     */
    #[ApiProperty(extraProperties: ['computed' => true])]
    public ?array $categoryIds = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $excerpt = null;

    #[ApiProperty(description: 'Attribute set ID. A new post without one takes the default set', security: "has_backend_access('blog-posts')", extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::blogPostAttributeSets'])]
    public ?int $attributeSetId = null;

    /** @var array<string, mixed>|null */
    #[ApiProperty(description: 'Values of the user-defined attributes, keyed by attribute code. A multiselect is a list of option IDs, a dropdown an option ID, a Yes/No a boolean, a date Y-m-d. A write takes the attributes of the attribute set of the record. GET /attributes?entityType=blog_post lists the attributes and their options. Admin and API tokens only', security: "has_backend_access('blog-posts')", extraProperties: [CustomAttributeSchema::KEY => 'blog_post', 'computed' => true])]
    public ?array $customAttributes = null;

    #[ApiProperty(writable: false)]
    public ?string $createdAt = null;

    #[ApiProperty(writable: false)]
    public ?string $updatedAt = null;

    #[\Override]
    public function applyToModel(object $model, ?array $sentProperties = null, ?\Mage_Core_Model_Abstract $newModel = null): void
    {
        // The generic mapping would write the raw input, which can hold {id, position} objects, to category_ids
        $categoryIds = $this->categoryIds;
        $customAttributes = $this->customAttributes;
        $this->categoryIds = null;
        $this->customAttributes = null;
        try {
            parent::applyToModel($model, $sentProperties, $newModel);
        } finally {
            $this->categoryIds = $categoryIds;
            $this->customAttributes = $customAttributes;
        }
        // A PUT replaces the custom attributes, and so does a null. A PATCH merges the attributes that it sends
        $isReplace = $newModel !== null
            && ($sentProperties === null || ($customAttributes === null && in_array('customAttributes', $sentProperties, true)));
        if ($customAttributes !== null || $isReplace || !$model->getId()) {
            CustomAttributes::apply($model, $customAttributes ?? [], $isReplace);
        }

        if ($categoryIds !== null || ($newModel !== null && ($sentProperties === null || in_array('categoryIds', $sentProperties, true)))) {
            [$ids, $positions] = self::normalizeCategoryInput($categoryIds ?? []);
            $model->setData('categories', $ids);
            $model->setData('category_positions', $positions);
        }
    }

    /**
     * @param array<int|array{id: int, position?: int}> $entries
     * @return array{list<int>, array<int, int>}
     */
    private static function normalizeCategoryInput(array $entries): array
    {
        $ids = [];
        $positions = [];
        foreach ($entries as $entry) {
            if (is_array($entry)) {
                $id = (int) ($entry['id'] ?? 0);
                if (array_key_exists('position', $entry)) {
                    $positions[$id] = (int) $entry['position'];
                }
            } else {
                $id = (int) $entry;
            }
            if ($id <= 0) {
                throw new BadRequestHttpException(
                    'Each categoryIds entry must be a positive integer id or an {id, position} object',
                );
            }
            $ids[] = $id;
        }

        return [array_values(array_unique($ids)), $positions];
    }

    /**
     * @param \Maho_Blog_Model_Post $model
     */
    public static function afterLoad(self $dto, object $model): void
    {
        $dto->content = self::filterContent($dto->content ?? '');
        if ($dto->shortContent !== null && $dto->shortContent !== '') {
            $dto->shortContent = self::filterContent($dto->shortContent);
        }
        $dto->status = $dto->isActive ? 'enabled' : 'disabled';
        $dto->imageUrl = $model->getImageUrl();

        $dto->stores = array_map(intval(...), $model->getStores());
        $dto->categoryIds = array_map(intval(...), $model->getCategories());
        $dto->customAttributes = CustomAttributes::read($model);

        if ($model->getContent()) {
            $dto->excerpt = \Mage::helper('blog')->truncateContent($model, 200);
        }
    }
}
