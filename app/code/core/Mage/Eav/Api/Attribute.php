<?php

/**
 * An attribute of any entity type that the admin manages, with its options.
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
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\ApiPlatform\Metadata\ValueLists;
use Maho\Config\ApiResource;

#[ApiResource(
    mahoLabel: 'Attributes',
    mahoSection: 'System',
    mahoOperations: self::PERMISSIONS,
    // The processor loads and checks the attribute itself, so writes skip the provider read
    mahoSelfResolvingWrites: true,
    shortName: 'Attribute',
    description: 'The attributes of products, categories, customers, customer addresses, CMS pages, blog posts and blog categories',
    operations: [
        new Get(
            uriTemplate: '/attributes/{id}',
            requirements: ['id' => '\d+'],
            security: self::SECURITY_READ,
            description: 'Get an attribute of any entity type by ID, with its options and the attribute sets that hold it',
        ),
        new GetCollection(
            uriTemplate: '/attributes',
            security: self::SECURITY_READ,
            description: 'List the attributes of an entity type, with their options and the attribute sets that hold them. '
                . 'Query: entityType (required): ' . self::ENTITY_TYPE_LIST . '. '
                . 'search (partial match on the attribute code or label), code (exact attribute code). '
                . 'Products list every attribute. The other entity types list only the attributes that an admin added, which customAttributes of their records takes',
        ),
        new Post(
            uriTemplate: '/attributes',
            deserialize: false,
            security: self::SECURITY_WRITE,
            description: 'Create an attribute. Required: entityType, attributeCode (letters a-z, digits and underscores, starts with a letter, 2 to 64 characters) and frontendLabel. '
                . 'frontendInput is one of the input types that the admin offers for the entity type, such as text, textarea, date, boolean, select or multiselect (default text), and sets the storage type. '
                . 'The description of each field names its entity types when it is not for all of them: a field of another entity type is an error. '
                . 'A new product attribute is in no attribute set until POST /attribute-sets/{id}/attributes assigns it. A new attribute of another entity type goes into the first group of the default set. '
                . 'Options of a select or multiselect attribute: POST /attributes/{id}/options',
        ),
        new Patch(
            uriTemplate: '/attributes/{id}',
            requirements: ['id' => '\d+'],
            deserialize: false,
            security: self::SECURITY_WRITE,
            description: 'Change some fields of an attribute (JSON merge patch): only the fields in the body change. entityType, attributeCode and frontendInput cannot change after creation. '
                . 'A system attribute keeps its unique flag and the fields that the store locks, such as the scope of sku',
        ),
        new Delete(
            uriTemplate: '/attributes/{id}',
            requirements: ['id' => '\d+'],
            security: self::SECURITY_DELETE,
            description: 'Delete a user defined attribute and the values that the records hold for it. A system attribute, or an attribute that a condition of another attribute reads, cannot be deleted',
        ),
        new Post(
            uriTemplate: '/attributes/{id}/options',
            name: 'attribute_option_create',
            requirements: ['id' => '\d+'],
            status: 200,
            deserialize: false,
            openapi: new OpenApiOperation(requestBody: new RequestBody(content: new \ArrayObject(['application/json' => ['schema' => [
                'type' => 'object',
                'properties' => self::OPTION_BODY,
                'required' => ['label'],
            ]]]))),
            security: self::SECURITY_WRITE,
            description: 'Add an option to a select or multiselect attribute. Body: label (required, the admin label), sortOrder, isDefault (true makes it the default value), '
                . 'storeLabels (an object of store view ID to label). Response: the attribute with its options; the value of each option is the option ID',
        ),
        new Patch(
            uriTemplate: '/attributes/{id}/options/{optionId}',
            name: 'attribute_option_update',
            requirements: ['id' => '\d+', 'optionId' => '\d+'],
            deserialize: false,
            openapi: new OpenApiOperation(requestBody: new RequestBody(content: new \ArrayObject([
                'application/merge-patch+json' => ['schema' => ['type' => 'object', 'properties' => self::OPTION_BODY]],
                'application/json' => ['schema' => ['type' => 'object', 'properties' => self::OPTION_BODY]],
            ]))),
            security: self::SECURITY_WRITE,
            description: 'Change an option of a select or multiselect attribute. Only the fields in the body change: label, sortOrder, isDefault, storeLabels (a store view ID with null removes that label). Response: the attribute with its options',
        ),
        new Delete(
            uriTemplate: '/attributes/{id}/options/{optionId}',
            name: 'attribute_option_delete',
            requirements: ['id' => '\d+', 'optionId' => '\d+'],
            security: self::SECURITY_WRITE,
            description: 'Delete an option of a select or multiselect attribute. The records that hold this value lose it',
        ),
    ],
    security: self::SECURITY_READ,
    graphQlOperations: [
        new Query(
            name: 'item_query',
            description: 'Get an attribute by ID (canonical)',
            security: self::SECURITY_READ,
        ),
        new QueryCollection(
            name: 'collection_query',
            description: 'Get the attributes of an entity type (canonical)',
            security: self::SECURITY_READ,
            extraArgs: [
                'entityType' => ['type' => 'String!', 'description' => self::ENTITY_TYPE_LIST],
                'code' => ['type' => 'String', 'description' => 'Exact attribute code (returns 0 or 1 attribute)'],
                'search' => ['type' => 'String', 'description' => 'Partial match on the attribute code or label'],
            ],
        ),
    ],
    provider: AttributeProvider::class,
    processor: AttributeProcessor::class,
)]
class Attribute extends \Maho\ApiPlatform\Resource
{
    public const string PERMISSION_RESOURCE = 'attributes';

    public const string ENTITY_TYPE_LIST = 'catalog_product, catalog_category, customer, customer_address, cms_page, blog_post or blog_category';

    /** The admin page of the products. Each other entity type gives its page in Mage_Eav_Model_Entity_Attribute_AdminPageSettings. */
    public const string PRODUCT_ADMIN_RESOURCE = \Mage_Adminhtml_Catalog_Product_AttributeController::ADMIN_RESOURCE;

    /** An admin needs one of these. The provider and the processor then check the page of the entity type. */
    public const array ADMIN_RESOURCE = [\Mage_Adminhtml_Eav_AttributeController::ADMIN_RESOURCE, self::PRODUCT_ADMIN_RESOURCE];

    public const string SECURITY_READ = "is_granted('ROLE_ADMIN')"
        . " or is_granted('attributes/blog_category.read')"
        . " or is_granted('attributes/blog_post.read')"
        . " or is_granted('attributes/catalog_category.read')"
        . " or is_granted('attributes/catalog_product.read')"
        . " or is_granted('attributes/cms_page.read')"
        . " or is_granted('attributes/customer.read')"
        . " or is_granted('attributes/customer_address.read')";

    public const string SECURITY_WRITE = "is_granted('ROLE_ADMIN')"
        . " or is_granted('attributes/blog_category.write')"
        . " or is_granted('attributes/blog_post.write')"
        . " or is_granted('attributes/catalog_category.write')"
        . " or is_granted('attributes/catalog_product.write')"
        . " or is_granted('attributes/cms_page.write')"
        . " or is_granted('attributes/customer.write')"
        . " or is_granted('attributes/customer_address.write')";

    public const string SECURITY_DELETE = "is_granted('ROLE_ADMIN')"
        . " or is_granted('attributes/blog_category.delete')"
        . " or is_granted('attributes/blog_post.delete')"
        . " or is_granted('attributes/catalog_category.delete')"
        . " or is_granted('attributes/catalog_product.delete')"
        . " or is_granted('attributes/cms_page.delete')"
        . " or is_granted('attributes/customer.delete')"
        . " or is_granted('attributes/customer_address.delete')";

    /** One permission for each entity type and action. The permission "all" also covers the entity types of other modules. */
    public const array PERMISSIONS = [
        'all' => 'All Entity Types',
        'catalog_product.read' => 'Products: View',
        'catalog_product.write' => 'Products: Create & Update',
        'catalog_product.delete' => 'Products: Delete',
        'catalog_category.read' => 'Categories: View',
        'catalog_category.write' => 'Categories: Create & Update',
        'catalog_category.delete' => 'Categories: Delete',
        'customer.read' => 'Customers: View',
        'customer.write' => 'Customers: Create & Update',
        'customer.delete' => 'Customers: Delete',
        'customer_address.read' => 'Customer Addresses: View',
        'customer_address.write' => 'Customer Addresses: Create & Update',
        'customer_address.delete' => 'Customer Addresses: Delete',
        'cms_page.read' => 'CMS Pages: View',
        'cms_page.write' => 'CMS Pages: Create & Update',
        'cms_page.delete' => 'CMS Pages: Delete',
        'blog_post.read' => 'Blog Posts: View',
        'blog_post.write' => 'Blog Posts: Create & Update',
        'blog_post.delete' => 'Blog Posts: Delete',
        'blog_category.read' => 'Blog Categories: View',
        'blog_category.write' => 'Blog Categories: Create & Update',
        'blog_category.delete' => 'Blog Categories: Delete',
    ];

    /**
     * The settings that a client can write, with the type of each value. The model data key is the name in snake case.
     * getEditableFields() of the attribute model tells which settings an entity type has.
     */
    public const array SETTINGS = [
        'frontendLabel' => 'string',
        'storeLabels' => 'storeLabels',
        'isRequired' => 'bool',
        'isUnique' => 'bool',
        'defaultValue' => 'defaultValue',
        'frontendClass' => 'text',
        'note' => 'text',
        'dependsOn' => 'condition',
        'requiredWhen' => 'condition',
        'isGlobal' => 'int',
        'isWysiwygEnabled' => 'bool',
        'isHtmlAllowedOnFront' => 'bool',
        'isVisibleOnFront' => 'bool',
        'applyTo' => 'list',
        'isConfigurable' => 'bool',
        'isSearchable' => 'bool',
        'isVisibleInAdvancedSearch' => 'bool',
        'isComparable' => 'bool',
        'isFilterable' => 'int',
        'isFilterableMultiple' => 'bool',
        'filterOperation' => 'string',
        'filterSort' => 'string',
        'isFilterableInSearch' => 'bool',
        'isUsedForPromoRules' => 'bool',
        'isUsedForPriceRules' => 'bool',
        'position' => 'int',
        'usedInProductListing' => 'bool',
        'usedForSortBy' => 'bool',
        'isVisible' => 'bool',
        'usedInForms' => 'list',
        'websiteModes' => 'websiteModes',
        'sortOrder' => 'int',
        'inputFilter' => 'text',
        'validateRules' => 'validateRules',
        'multilineCount' => 'int',
    ];

    /** The values of is_global by the name of the scope. */
    public const array SCOPES = [
        'store' => \Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_STORE,
        'global' => \Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_GLOBAL,
        'website' => \Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_WEBSITE,
    ];

    private const array LABEL_MAP = ['type' => 'object', 'additionalProperties' => ['type' => ['string', 'null']]];

    private const array OPTION_BODY = [
        'label' => ['type' => 'string', 'description' => 'Admin label of the option, required on create, at most 255 characters'],
        'sortOrder' => ['type' => 'integer', 'description' => 'Position of the option in the list, 0 or more'],
        'isDefault' => ['type' => 'boolean', 'description' => 'True makes this option the default value of the attribute. A multiselect attribute can have more than one default option'],
        'storeLabels' => ['description' => 'Labels by store view ID, for example {"2": "Rot"}. null or an empty label removes the label of that store view'] + self::LABEL_MAP,
    ];

    private const array CONDITION = ['type' => ['object', 'null'], 'additionalProperties' => true];

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    #[ApiProperty(description: 'Entity type of the attribute. Set on create only', extraProperties: [EnumSource::KEY => ValueLists::class . '::attributeEntityTypes'])]
    public ?string $entityType = null;

    #[ApiProperty(description: 'Attribute code: the key of the attribute in customAttributes. Set on create only: letters a-z, digits and underscores, starts with a letter, 2 to 64 characters')]
    public ?string $attributeCode = null;

    #[ApiProperty(description: 'Admin label, required on create')]
    public ?string $frontendLabel = null;

    /**
     * The key is the store view ID. API Platform takes an int key for a list, and GraphQL then loses the keys.
     *
     * @var array<string, string>|null
     * @phpstan-var array<int, string>|null
     */
    #[ApiProperty(description: 'Labels by store view ID, for example {"2": "Farbe"}. A store view with no label shows the admin label. A write changes only the store views in the object, and null or an empty text removes a label. A read leaves the field out when no store view has a label', openapiContext: self::LABEL_MAP)]
    public ?array $storeLabels = null;

    #[ApiProperty(description: 'Input type, for example text, textarea, date, boolean, select or multiselect. Products also have price and media_image, categories have image, and customer addresses have multiline. Set on create only', extraProperties: [EnumSource::KEY => self::class . '::inputTypes'])]
    public ?string $frontendInput = null;

    #[ApiProperty(description: 'Storage type, derived from frontendInput (varchar, int, text, decimal, datetime, static)', writable: false)]
    public ?string $backendType = null;

    #[ApiProperty(description: 'Whether a value is required')]
    public ?bool $isRequired = null;

    #[ApiProperty(description: 'Whether the attribute was created by a user (not a system attribute)', writable: false)]
    public ?bool $isUserDefined = null;

    #[ApiProperty(description: 'Whether two records cannot have the same value')]
    public ?bool $isUnique = null;

    #[ApiProperty(description: 'Default value of a new record, in the shape of customAttributes. A write of a select or multiselect attribute uses isDefault on an option instead')]
    public mixed $defaultValue = null;

    #[ApiProperty(description: 'Frontend input validation class (for example validate-number, validate-email) or null')]
    public ?string $frontendClass = null;

    #[ApiProperty(description: 'Admin note shown under the input')]
    public ?string $note = null;

    /** @var array<int|string, mixed>|null */
    #[ApiProperty(description: 'Not for products. The condition that shows the field in a form, or null when the form always shows it. '
        . 'It maps a field code to its wanted values, for example {"country_id": ["IT"]}. An entry with an operator holds a group: '
        . '{"operator": "OR", "condition": {...}}. The operator is AND (each entry), OR (any entry), NOT (no entry) or XOR (exactly one entry), '
        . 'and the entries of one level are joined with AND. The wanted value __any__ matches any value that is not empty. '
        . 'An address condition can read a customer field with the prefix customer., for example customer.group_id. '
        . 'A field that the condition hides is not required, and it keeps its value', openapiContext: self::CONDITION)]
    public ?array $dependsOn = null;

    /** @var array<int|string, mixed>|null */
    #[ApiProperty(description: 'Not for products. The condition that makes an optional field required while the form shows it, in the format of dependsOn, '
        . 'or null when only isRequired decides', openapiContext: self::CONDITION)]
    public ?array $requiredWhen = null;

    #[ApiProperty(description: 'Products and categories: the value scope, global, website or store', extraProperties: [EnumSource::KEY => ['global', 'website', 'store']])]
    public ?string $scope = null;

    #[ApiProperty(description: 'Products and categories: the raw scope flag (0 = store view, 1 = global, 2 = website). scope is the readable form of the same value')]
    public ?int $isGlobal = null;

    #[ApiProperty(description: 'Products, categories, blog posts and blog categories: whether the WYSIWYG editor is enabled')]
    public ?bool $isWysiwygEnabled = null;

    #[ApiProperty(description: 'Not for customers and addresses: whether HTML is allowed in the frontend value')]
    public ?bool $isHtmlAllowedOnFront = null;

    #[ApiProperty(description: 'Not for customers and addresses: whether the storefront page of the record shows the value')]
    public ?bool $isVisibleOnFront = null;

    /** @var list<string>|null */
    #[ApiProperty(description: 'Products: the product types that the attribute applies to (simple, virtual, bundle, downloadable, configurable, grouped); empty = all')]
    public ?array $applyTo = null;

    #[ApiProperty(description: 'Products: whether the attribute can be used to create configurable products')]
    public ?bool $isConfigurable = null;

    #[ApiProperty(description: 'Products: whether the attribute is used in quick search')]
    public ?bool $isSearchable = null;

    #[ApiProperty(description: 'Products: whether the attribute is visible in advanced search')]
    public ?bool $isVisibleInAdvancedSearch = null;

    #[ApiProperty(description: 'Products: whether the attribute is comparable on the frontend')]
    public ?bool $isComparable = null;

    #[ApiProperty(description: 'Products: layered navigation use (0 = no, 1 = filterable with results, 2 = filterable no results)')]
    public ?int $isFilterable = null;

    #[ApiProperty(description: 'Products: whether the layered navigation accepts more than one selected value')]
    public ?bool $isFilterableMultiple = null;

    #[ApiProperty(description: 'Products: how the layered navigation joins the selected values: or, and, or not. The value and requires isFilterableMultiple', extraProperties: [EnumSource::KEY => \Mage_Catalog_Model_Resource_Eav_Attribute::FILTER_OPERATIONS])]
    public ?string $filterOperation = null;

    #[ApiProperty(description: 'Products: the order of the values in layered navigation', extraProperties: [EnumSource::KEY => \Mage_Catalog_Model_Resource_Eav_Attribute::FILTER_SORTS])]
    public ?string $filterSort = null;

    #[ApiProperty(description: 'Products: whether the attribute is filterable in layered navigation on search results')]
    public ?bool $isFilterableInSearch = null;

    #[ApiProperty(description: 'Products: whether the conditions of cart and catalog price rules can use the attribute')]
    public ?bool $isUsedForPromoRules = null;

    #[ApiProperty(description: 'Products: a flag for the code of other modules. Price rules read isUsedForPromoRules, not this field')]
    public ?bool $isUsedForPriceRules = null;

    #[ApiProperty(description: 'Products: position in layered navigation')]
    public ?int $position = null;

    #[ApiProperty(description: 'Products: whether the attribute is loaded in product listings')]
    public ?bool $usedInProductListing = null;

    #[ApiProperty(description: 'Products: whether the attribute can be used to sort product listings')]
    public ?bool $usedForSortBy = null;

    #[ApiProperty(description: 'Customers and addresses: whether the forms show the field. isVisible false is the mode Hidden of the admin. websiteModes can change it for one website')]
    public ?bool $isVisible = null;

    /** @var list<string>|null */
    #[ApiProperty(description: 'Customers and addresses: the forms that show the attribute, for example adminhtml_customer, customer_account_create, customer_account_edit, checkout_register, adminhtml_customer_address, customer_address_edit or customer_register_address. '
        . 'A write replaces the list. The API checks a customer against adminhtml_customer and an address against adminhtml_customer_address. A new attribute starts with that form')]
    public ?array $usedInForms = null;

    /**
     * The key is the website ID. API Platform takes an int key for a list, and GraphQL then loses the keys.
     *
     * @var array<string, string>|null
     * @phpstan-var array<int, string>|null
     */
    #[ApiProperty(description: 'Customers and addresses: the mode of the field on a website, by website ID: hidden, optional or required, for example {"1": "required"}. A website that is not in the object uses isVisible and isRequired. '
        . 'A write changes only the websites in the object, and null removes the mode of a website. A read leaves the field out when no website has a mode', openapiContext: ['type' => 'object', 'additionalProperties' => ['type' => ['string', 'null']]])]
    public ?array $websiteModes = null;

    #[ApiProperty(description: 'Customers and addresses: the order of the field in the forms')]
    public ?int $sortOrder = null;

    #[ApiProperty(description: 'Customers and addresses: striptags, escapehtml or null. A date attribute always has date')]
    public ?string $inputFilter = null;

    /** @var array<string, int|string>|null */
    #[ApiProperty(description: 'Customers and addresses: the input rules, with the keys min_text_length, max_text_length and input_validation (alphanumeric, alpha, numeric, email or url). '
        . 'A write changes only the rules in the object, and null removes a rule. A read leaves the field out when the attribute has no rule', openapiContext: ['type' => 'object', 'properties' => [
            'min_text_length' => ['type' => ['integer', 'null']],
            'max_text_length' => ['type' => ['integer', 'null']],
            'input_validation' => ['type' => ['string', 'null']],
        ]])]
    public ?array $validateRules = null;

    #[ApiProperty(description: 'Addresses: the number of lines of a multiline attribute')]
    public ?int $multilineCount = null;

    /** @var list<array{value: int|string, label: string}> */
    #[ApiProperty(description: 'Options of a select or multiselect attribute: [{value, label}], value is the option ID that customAttributes takes. Managed through /attributes/{id}/options', writable: false)]
    public array $options = [];

    /** @var list<array{id: int, name: string, groupId: int, groupName: string}> */
    #[ApiProperty(description: 'The attribute sets that hold the attribute, with the group in each set. A record accepts the attribute only when its set holds it. For customers and addresses, the customer group picks the set', writable: false)]
    public array $attributeSets = [];

    /**
     * Return the input types that an attribute can have, for every entity type.
     *
     * @return list<string>
     */
    public static function inputTypes(): array
    {
        /** @var \Mage_Eav_Service_Attribute $service */
        $service = \Mage::getService('eav/attribute');
        $types = [];
        foreach (ValueLists::attributeEntityTypes() as $entityType) {
            $types += $service->newAttribute($entityType)->getInputTypes();
        }
        return array_map(strval(...), array_keys($types));
    }
}
