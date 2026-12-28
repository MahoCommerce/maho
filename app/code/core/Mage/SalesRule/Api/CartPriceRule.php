<?php

/**
 * A cart price rule with its conditions and actions trees.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_SalesRule
 */

declare(strict_types=1);

namespace Mage\SalesRule\Api;

use ApiPlatform\Metadata\ApiProperty;
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\ApiPlatform\Metadata\ValueLists;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use Maho\Config\ApiResource;
use Maho\ApiPlatform\Metadata\ListFilter;

#[ApiResource(
    mahoSection: 'Sales',
    // The processor loads and checks the rule itself, so writes skip the provider read
    mahoSelfResolvingWrites: true,
    shortName: 'CartPriceRule',
    description: 'Cart price rules with their conditions and actions',
    operations: [
        new GetCollection(
            uriTemplate: '/cart-price-rules',
            security: "is_granted('ROLE_ADMIN') or is_granted('cart-price-rules/read')",
            description: 'List cart price rules without their trees',
            parameters: [
                'search' => new ListFilter('Every word must match part of the name, the description or the coupon code'),
                'isActive' => new ListFilter('Only the active rules, or only the inactive rules', 'boolean'),
                'couponType' => new ListFilter('Only the rules with this coupon type', enum: ['none', 'specific', 'auto']),
                'websiteId' => new ListFilter('Only the rules of this website', 'integer'),
                'customerGroupId' => new ListFilter('Only the rules of this customer group', 'integer'),
                'activeOn' => new ListFilter('Only the rules that apply on this date, YYYY-MM-DD'),
                'code' => new ListFilter('Only the rule with this exact coupon code'),
                'usesAttribute' => new ListFilter('Only the rules whose trees use this product attribute code'),
                'sort' => new ListFilter('The field to sort by', enum: ['id', 'name', 'sortOrder', 'fromDate', 'toDate']),
                'order' => new ListFilter('The sort direction', enum: ['asc', 'desc']),
            ],
        ),
        new Get(
            uriTemplate: '/cart-price-rules/{id}',
            requirements: ['id' => '\d+'],
            security: "is_granted('ROLE_ADMIN') or is_granted('cart-price-rules/read')",
            description: 'Get a cart price rule with its conditions and actions trees',
        ),
        new Post(
            uriTemplate: '/cart-price-rules',
            deserialize: false,
            security: "is_granted('ROLE_ADMIN') or is_granted('cart-price-rules/create')",
            description: 'Create a cart price rule. Required: name, websiteIds, customerGroupIds, and couponCode for couponType "specific". The trees use the types of GET /cart-price-rules/condition-metadata. '
                . 'For the customers of a customer segment, put every customer group in customerGroupIds and add the Customer Segment condition of the metadata to the conditions tree',
        ),
        new Patch(
            uriTemplate: '/cart-price-rules/{id}',
            requirements: ['id' => '\d+'],
            deserialize: false,
            security: "is_granted('ROLE_ADMIN') or is_granted('cart-price-rules/write')",
            description: 'Change some fields of a cart price rule (JSON merge patch): only the fields in the body change. A conditions or actions tree in the body replaces the stored tree, and null resets it to an empty tree',
        ),
        new Put(
            uriTemplate: '/cart-price-rules/{id}',
            requirements: ['id' => '\d+'],
            deserialize: false,
            security: "is_granted('ROLE_ADMIN') or is_granted('cart-price-rules/write')",
            description: 'Replace a cart price rule: a field that the body leaves out gets the value that a new rule has, and a missing conditions or actions tree becomes an empty tree. Required: name, websiteIds, customerGroupIds. Use PATCH to change only some fields',
        ),
        new Delete(
            uriTemplate: '/cart-price-rules/{id}',
            requirements: ['id' => '\d+'],
            security: "is_granted('ROLE_ADMIN') or is_granted('cart-price-rules/delete')",
            description: 'Delete a cart price rule and all its coupons',
        ),
    ],
    // The operations that API Platform adds by itself, for example the GraphQL queries, use this expression
    security: "is_granted('ROLE_ADMIN') or is_granted('cart-price-rules/read')",
    graphQlOperations: [],
    provider: CartPriceRuleProvider::class,
    processor: CartPriceRuleProcessor::class,
)]
class CartPriceRule extends \Maho\ApiPlatform\Resource
{
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Promo_QuoteController::ADMIN_RESOURCE;

    public const string COUPON_TYPE_NONE = 'none';
    public const string COUPON_TYPE_SPECIFIC = 'specific';
    public const string COUPON_TYPE_AUTO = 'auto';

    private const array TREE_SCHEMA = [
        'type' => 'object',
        'description' => 'Condition tree. A node has the keys type, attribute, operator, value, aggregator and conditions (the list of child nodes, never "children"), and the read-only key label. GET /cart-price-rules/condition-metadata describes the allowed types, attributes, operators and values.',
        'properties' => [
            'type' => ['type' => 'string'],
            'aggregator' => ['type' => 'string', 'enum' => ['all', 'any']],
            'attribute' => ['type' => 'string'],
            'operator' => ['type' => 'string'],
            'value' => ['description' => 'Boolean for a combine, a string, or a list of strings for list operators'],
            'conditions' => ['type' => 'array', 'items' => ['type' => 'object', 'description' => 'A child node with the same keys']],
            'label' => ['type' => 'string', 'readOnly' => true],
        ],
    ];

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    #[ApiProperty(description: 'Name, at most 255 characters')]
    public ?string $name = null;

    public ?string $description = null;

    #[ApiProperty(description: 'False by default, so that a new rule does not apply before it is complete')]
    public bool $isActive = false;

    /** @var int[] */
    #[ApiProperty(extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::websites'])]
    public array $websiteIds = [];

    /** @var int[] */
    #[ApiProperty(description: 'The rule applies only to customers of these groups. A rule for a customer segment lists every group and selects the segment with a condition', extraProperties: [EnumSource::KEY => \Maho\ApiPlatform\Metadata\ValueLists::class . '::ruleCustomerGroups'])]
    public array $customerGroupIds = [];

    #[ApiProperty(description: 'none, specific (one code in couponCode) or auto (generated codes)', extraProperties: [EnumSource::KEY => ['none', 'specific', 'auto']])]
    public string $couponType = self::COUPON_TYPE_NONE;

    #[ApiProperty(description: 'The code of a rule with couponType "specific", at most 255 characters')]
    public ?string $couponCode = null;

    #[ApiProperty(description: 'Uses of each coupon, 0 for no limit')]
    public int $usesPerCoupon = 0;

    #[ApiProperty(description: 'Uses by each customer, 0 for no limit')]
    public int $usesPerCustomer = 0;

    #[ApiProperty(description: 'First day of the rule, YYYY-MM-DD')]
    public ?string $fromDate = null;

    #[ApiProperty(description: 'Last day of the rule, YYYY-MM-DD')]
    public ?string $toDate = null;

    public int $sortOrder = 0;

    public bool $stopRulesProcessing = false;

    public bool $isRss = false;

    #[ApiProperty(description: 'by_percent, by_fixed, cart_fixed, buy_x_get_y, or an action that a module adds', extraProperties: [EnumSource::KEY => 'salesrule/rule::getSimpleActions'])]
    public string $simpleAction = \Mage_SalesRule_Model_Rule::BY_PERCENT_ACTION;

    #[ApiProperty(description: 'At most 100 for by_percent')]
    public float $discountAmount = 0;

    #[ApiProperty(description: 'Maximum quantity that the discount applies to')]
    public ?float $discountQty = null;

    #[ApiProperty(description: 'Quantity step (Buy X)')]
    public int $discountStep = 0;

    public bool $applyToShipping = false;

    #[ApiProperty(description: '0 (no), 1 (matching items) or 2 (whole shipment)', extraProperties: [EnumSource::KEY => [0, 1, 2]])]
    public int $simpleFreeShipping = 0;

    /** @var list<array{storeId: int, label: string}> */
    #[ApiProperty(description: 'Labels by store, storeId 0 for the default label. A write replaces the labels of the stores that the caller can use')]
    public array $storeLabels = [];

    /** @var array<string, mixed>|null */
    #[ApiProperty(description: 'Conditions tree. Lists leave it out', openapiContext: self::TREE_SCHEMA)]
    public ?array $conditions = null;

    /** @var array<string, mixed>|null */
    #[ApiProperty(description: 'Actions tree: the cart items that the discount applies to. Lists leave it out', openapiContext: self::TREE_SCHEMA)]
    public ?array $actions = null;

    #[ApiProperty(writable: false)]
    public int $timesUsed = 0;

    #[ApiProperty(description: 'Number of coupons of the rule, the generated coupons included', writable: false)]
    public int $couponCount = 0;

    #[ApiProperty(writable: false)]
    public ?int $primaryCouponId = null;
}
