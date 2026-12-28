<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Cms
 */

declare(strict_types=1);

namespace Mage\Cms\Api;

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
use Maho\ApiPlatform\Service\CustomAttributes;

#[ApiResource(
    mahoLabel: 'CMS Pages',
    mahoSection: 'Content',
    mahoOperations: ['read' => 'View', 'write' => 'Create & Update', 'delete' => 'Delete'],
    shortName: 'CmsPage',
    description: 'CMS Page resource',
    operations: [
        new Get(uriTemplate: '/cms-pages/{id}', security: 'true', description: 'Get a CMS page by ID. A guest or a customer gets an enabled page of the store view. Admin and API tokens with CMS page access also get disabled pages and the pages of other store views'),
        new GetCollection(uriTemplate: '/cms-pages', security: 'true', description: 'Get CMS pages. A guest or a customer gets the enabled pages of the store view. With identifier, it returns the page that the store view shows. With scope "all", admin and API tokens get the pages of every store view, the disabled ones too'),
        new Post(
            uriTemplate: '/cms-pages',
            processor: CmsPageProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('cms-pages/write')",
            description: 'Creates a new CMS page',
        ),
        new Patch(
            uriTemplate: '/cms-pages/{id}',
            processor: CmsPageProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('cms-pages/write')",
            description: 'Change some fields of a CMS page (JSON merge patch): only the fields in the body change, and null resets a field to its default. customAttributes changes only the attributes that it holds',
            // The processor loads the record itself
            read: false,
        ),
        new Put(
            uriTemplate: '/cms-pages/{id}',
            processor: CmsPageProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('cms-pages/write')",
            description: 'Replace a CMS page: a field that the body leaves out gets the value that a new record has. Use PATCH to change only some fields',
        ),
        new Delete(
            uriTemplate: '/cms-pages/{id}',
            processor: CmsPageProcessor::class,
            security: "is_granted('ROLE_ADMIN') or is_granted('cms-pages/delete')",
            description: 'Deletes a CMS page',
        ),
    ],
    graphQlOperations: [
        new Query(name: 'item_query', description: 'Get a CMS page by ID. A guest or a customer gets an enabled page of the store view. Admin and API tokens with CMS page access also get disabled pages and the pages of other store views', security: 'true'),
        new QueryCollection(
            name: 'collection_query',
            description: 'Get CMS pages. A guest or a customer gets the enabled pages of the store view. With identifier, it returns the page that the store view shows. With scope "all", admin and API tokens get the pages of every store view, the disabled ones too',
            security: 'true',
            extraArgs: [
                'createdFrom' => ['type' => 'String', 'description' => 'Created at or after this UTC date or datetime; a bare date means from 00:00:00'],
                'createdTo' => ['type' => 'String', 'description' => 'Created at or before this UTC date or datetime; a bare date includes the whole day'],
                'updatedSince' => ['type' => 'String', 'description' => 'Updated at or after this UTC date or datetime'],
                'identifier' => ['type' => 'String', 'description' => 'Exact identifier lookup. Returns one page: for a guest or a customer, the enabled page that the store view shows. A backend caller also gets a disabled page, and the page of another store view when the store view has none. With scope "all", returns every page with this identifier, with its store views'],
                'search' => ['type' => 'String', 'description' => 'Partial match on the page title, content or identifier, minimum 3 characters'],
                'scope' => ['type' => 'String', 'description' => 'Give "all" to list the records of every store view, the disabled and unpublished ones too, as the admin grid does. It needs backend access. Without it, the list holds only the published records of the current store view'],
            ],
        ),
    ],
    provider: CmsPageProvider::class,
    processor: CmsPageProcessor::class,
)]
class CmsPage extends CrudResource
{
    public const string MODEL = 'cms/page';

    /** Admin ACL gate. Backend PageController has no ADMIN_RESOURCE; declare directly. */
    public const string ADMIN_RESOURCE = 'cms/page';

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    public ?string $identifier = null;

    public ?string $title = null;

    public ?string $contentHeading = null;

    public ?string $content = null;

    public ?string $metaKeywords = null;

    public ?string $metaDescription = null;

    #[ApiProperty(description: 'Page layout code, one of the codes the theme declares. Omitted on create, the page gets the default layout.', extraProperties: ['modelField' => 'root_template', EnumSource::KEY => 'page/source_layout'])]
    public ?string $pageLayout = null;

    public ?int $sortOrder = null;

    // Design and layout internals: the layout update is executable markup and
    // the theme assignment leaks the storefront's internals, while page reads
    // are public. Backend callers only, in both directions.
    #[ApiProperty(security: "has_backend_access('cms-pages')")]
    public ?string $layoutUpdateXml = null;

    #[ApiProperty(security: "has_backend_access('cms-pages')", extraProperties: [EnumSource::KEY => 'core/design_source_design'])]
    public ?string $customTheme = null;

    #[ApiProperty(description: 'Layout code the custom design uses while it is active', security: "has_backend_access('cms-pages')", extraProperties: [EnumSource::KEY => 'page/source_layout'])]
    public ?string $customRootTemplate = null;

    #[ApiProperty(security: "has_backend_access('cms-pages')")]
    public ?string $customLayoutUpdateXml = null;

    /** Date string (Y-m-d); empty string clears */
    #[ApiProperty(security: "has_backend_access('cms-pages')")]
    public ?string $customThemeFrom = null;

    /** Date string (Y-m-d); empty string clears */
    #[ApiProperty(security: "has_backend_access('cms-pages')")]
    public ?string $customThemeTo = null;

    /** One of INDEX,FOLLOW / NOINDEX,FOLLOW / INDEX,NOFOLLOW / NOINDEX,NOFOLLOW; empty string clears */
    #[ApiProperty(extraProperties: [EnumSource::KEY => ValueLists::META_ROBOTS])]
    public ?string $metaRobots = null;

    #[ApiProperty(writable: false, extraProperties: [EnumSource::KEY => ['enabled', 'disabled'], 'computed' => true, 'writeAs' => 'isActive'])]
    public string $status = 'enabled';

    public ?bool $isActive = null;

    /** @var int[]|null */
    #[ApiProperty(description: 'Store view ids the page belongs to. 0 means every store view. Several pages can share an identifier, one per store view, and the store view\'s own page wins over the one for every store view. Filter the list with the store code to get the page one store view shows.')]
    public ?array $stores = null;

    #[ApiProperty(writable: false, extraProperties: ['modelField' => 'creation_time'])]
    public ?string $createdAt = null;

    #[ApiProperty(writable: false, extraProperties: ['modelField' => 'update_time'])]
    public ?string $updatedAt = null;

    /** @var array<string, mixed>|null */
    #[ApiProperty(description: 'Values of the custom attributes of the page, keyed by attribute code. A multiselect is a list of option IDs, a dropdown an option ID, a Yes/No a boolean, a date Y-m-d. GET /attributes?entityType=cms_page lists the attributes and their options. Admin and API tokens only', security: "has_backend_access('cms-pages')", extraProperties: [CustomAttributeSchema::KEY => 'cms_page', 'computed' => true])]
    public ?array $customAttributes = null;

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

        /** @var \Mage_Cms_Model_Resource_Page $resource */
        $resource = \Mage::getResourceSingleton('cms/page');
        // A PUT replaces the custom attributes, and so does a null. A PATCH merges the attributes that it sends
        $isReplace = $newModel !== null
            && ($sentProperties === null || ($customAttributes === null && in_array('customAttributes', $sentProperties, true)));
        if ($isReplace) {
            CustomAttributes::resetMissing($model, $resource->getCustomAttributes(), $customAttributes ?? []);
        }
        if ($customAttributes) {
            CustomAttributes::apply($model, $customAttributes, $resource->getCustomAttributes());
        }
        // The save runs the same check, but its errors name the column, not the key of customAttributes
        $resource->prepareCustomAttributes($model, 'customAttributes.');
    }

    /**
     * Enrich DTO with computed fields after model data is mapped.
     */
    public static function afterLoad(self $dto, object $model): void
    {
        $dto->content = self::filterContent($dto->content ?? '');
        $dto->status = ($dto->isActive ?? false) ? 'enabled' : 'disabled';

        // The resource model re-formats these with a time part before saving, so
        // MySQL/Postgres date columns and SQLite text columns read back differently.
        $dto->customThemeFrom = $dto->customThemeFrom ? substr($dto->customThemeFrom, 0, 10) : null;
        $dto->customThemeTo = $dto->customThemeTo ? substr($dto->customThemeTo, 0, 10) : null;

        if (method_exists($model->getResource(), 'lookupStoreIds')) {
            $dto->stores = array_map(intval(...), $model->getResource()->lookupStoreIds($model->getId()));
        }
        $dto->customAttributes = CustomAttributes::read($model, \Mage::getResourceSingleton('cms/page')->getCustomAttributes());
    }
}
