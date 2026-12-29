<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

namespace Mage\Sales\Api;

use Maho\ApiPlatform\Metadata\ListFilter;
use Maho\ApiPlatform\Metadata\ListFilterResourceMetadataCollectionFactory;
use Maho\Config\ApiResource;
use Maho\ApiPlatform\Metadata\EnumSource;
use Maho\ApiPlatform\Metadata\CustomAttributeSchema;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\RequestBody;
use Mage\Checkout\Api\Cart;
use ApiPlatform\Metadata\GraphQl\Query;
use ApiPlatform\Metadata\GraphQl\QueryCollection;
use ApiPlatform\Metadata\GraphQl\Mutation;
use Maho\ApiPlatform\CrudResource;
use Maho\ApiPlatform\Security\OperationAccessChecker;
use Maho\ApiPlatform\GraphQl\CustomQueryResolver;
use Mage\Customer\Api\Address;
use ApiPlatform\Metadata\Exception\AccessDeniedException as MetadataAccessDeniedException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

#[ApiResource(
    mahoOperations: ['read' => 'View', 'create' => 'Place', 'write' => 'Manage'],
    mahoCustomerScoped: true,
    shortName: 'Order',
    description: 'View order history, place orders at checkout',
    operations: [
        new Get(
            uriTemplate: '/orders/{id}',
            // Row-level: the object clause defers evaluation to post-read, and a
            // denial maps to 404 so a foreign id is indistinguishable from a
            // missing one.
            security: "has_backend_access('orders') or is_owner(object, 'customerId')",
            exceptionToStatus: [AccessDeniedException::class => 404, MetadataAccessDeniedException::class => 404],
            description: 'Get an order by ID',
        ),
        new GetCollection(
            uriTemplate: '/orders',
            security: "is_granted('ROLE_ADMIN') or is_granted('orders/read')",
            description: 'Get order collection (admin only)',
            // The old name of updatedSince
            extraProperties: [ListFilterResourceMetadataCollectionFactory::QUERY_PARAMETERS => ['since']],
        ),
        new GetCollection(
            uriTemplate: '/customers/me/orders',
            name: 'my_orders',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('orders/read')",
            description: 'Get current customer order history',
            paginationItemsPerPage: 10,
            parameters: ['status' => new ListFilter('Only the orders with this status')],
        ),
        new Post(
            // Numeric-cart checkout is for authenticated customers (or admin /
            // orders-create service tokens); guests place orders through the
            // dedicated /guest-carts/{maskedQuoteId}/place-order endpoint, whose
            // masked id is the unguessable credential. Requiring auth here means
            // an anonymous caller gets 401 rather than being able to probe
            // enumerable numeric cart ids.
            uriTemplate: '/orders',
            name: 'place_order',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/create'],
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('orders/create')",
            description: 'Place a new order from an authenticated customer cart. Body: cartId, plus the full checkout state in one shot: shippingAddress, billingAddress (each with the fields of the shipping-address body of a cart, and an optional customAttributes map that follows the Address Book and Checkout form), guestEmail, guestCustomer (a guest order only: prefix, firstname, middlename, lastname, suffix, dob, taxvat and gender, for a store that asks a guest for them), customerCustomAttributes (a guest order only: the values of the Checkout Registration form, with each required attribute of it), paymentMethod, paymentData, shippingMethod (carrier_method), orderNote, agreementIds (the IDs of the terms and conditions that the customer accepted: each required one when the store asks for them), sendConfirmation (an admin or an API token with the grant to create orders only: false places the order without the new order email)',
        ),
        new Post(
            // The placeholder is named `maskedQuoteId` rather than `id` so
            // API Platform's auto-identifier converter doesn't try to coerce
            // the 32-char hex maskedId into Order.id (which is typed int and
            // would silently truncate to the leading digits).
            uriTemplate: '/guest-carts/{maskedQuoteId}/place-order',
            name: 'place_guest_order',
            uriVariables: [
                'maskedQuoteId' => new Link(fromClass: Cart::class, identifiers: []),
            ],
            requirements: ['maskedQuoteId' => \Mage_Checkout_Service_Cart::MASKED_ID_PATTERN],
            security: 'true',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/create'],
            description: 'Place order from guest cart. Body carries the full checkout state in one shot: shippingAddress, billingAddress (each with the fields of the shipping-address body of a cart, and an optional customAttributes map that follows the Address Book and Checkout form), guestEmail, guestCustomer (a guest order only: prefix, firstname, middlename, lastname, suffix, dob, taxvat and gender, for a store that asks a guest for them), customerCustomAttributes (a guest order only: the values of the Checkout Registration form, with each required attribute of it), paymentMethod, paymentData, shippingMethod (carrier_method), orderNote, agreementIds (the IDs of the terms and conditions that the customer accepted: each required one when the store asks for them), sendConfirmation (an admin or an API token with the grant to create orders only: false places the order without the new order email)',
        ),
        new Post(
            // Authenticated counterpart to place_guest_order: place an order from
            // the customer's own numeric cart. OrderProcessor::placeOrder() recovers
            // the cart id from the path and verifyCartOwnership() enforces that the
            // authenticated customer (or a privileged service/admin token) owns it,
            // so this can't be used to check out an arbitrary enumerable cart id.
            uriTemplate: '/carts/{id}/place-order',
            name: 'place_customer_order',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/create'],
            requirements: ['id' => '\d+'],
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('orders/create')",
            description: 'Place order from the authenticated customer cart. Body carries the full checkout state in one shot: shippingAddress, billingAddress (each with the fields of the shipping-address body of a cart, and an optional customAttributes map that follows the Address Book and Checkout form), guestEmail, guestCustomer (a guest order only: prefix, firstname, middlename, lastname, suffix, dob, taxvat and gender, for a store that asks a guest for them), customerCustomAttributes (a guest order only: the values of the Checkout Registration form, with each required attribute of it), paymentMethod, paymentData, shippingMethod (carrier_method), orderNote, agreementIds (the IDs of the terms and conditions that the customer accepted: each required one when the store asks for them), sendConfirmation (an admin or an API token with the grant to create orders only: false places the order without the new order email)',
        ),
        // Order lifecycle actions. hold/unhold and comments are management
        // operations (admin or orders/write grant); cancel additionally lets a
        // customer cancel their own order, matching the cancelOrder GraphQL
        // mutation. All return the updated Order (statusHistory reflects the change).
        new Post(
            uriTemplate: '/orders/{id}/hold',
            name: 'order_hold',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/hold'],
            requirements: ['id' => '\d+'],
            status: 200,
            security: "is_granted('ROLE_ADMIN') or is_granted('orders/write')",
            description: 'Put an order on hold',
        ),
        new Post(
            uriTemplate: '/orders/{id}/unhold',
            name: 'order_unhold',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/unhold'],
            requirements: ['id' => '\d+'],
            status: 200,
            security: "is_granted('ROLE_ADMIN') or is_granted('orders/write')",
            description: 'Release an order from hold',
        ),
        new Post(
            uriTemplate: '/orders/{id}/cancel',
            name: 'order_cancel',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/cancel'],
            requirements: ['id' => '\d+'],
            status: 200,
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('orders/write')",
            description: 'Cancel an order',
        ),
        new Post(
            uriTemplate: '/orders/{id}/comments',
            name: 'order_add_comment',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/comment'],
            requirements: ['id' => '\d+'],
            // The processor reads the body and rejects an unknown field
            deserialize: false,
            openapi: new OpenApiOperation(
                requestBody: new RequestBody(
                    content: new \ArrayObject([
                        'application/json' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'comment' => ['type' => 'string', 'description' => 'Text of the comment'],
                                    'status' => ['type' => 'string', 'description' => 'New status of the order. It must be a status of the current state of the order. Default: the status does not change'],
                                    'notifyCustomer' => ['type' => 'boolean', 'default' => false, 'description' => 'Send the order update email, with the comment, to the customer'],
                                    'visibleOnFront' => ['type' => 'boolean', 'default' => false, 'description' => 'Show the comment to the customer in the storefront account'],
                                ],
                                'required' => ['comment'],
                            ],
                        ],
                    ]),
                ),
            ),
            security: "is_granted('ROLE_ADMIN') or is_granted('orders/write')",
            description: 'Add a status-history comment to an order. Body: comment (required), status (must be one assigned to the current state of the order), notifyCustomer, visibleOnFront',
        ),
        new Get(
            // Read an order by its human-readable increment id, authenticated
            // by the one-time `guest_access_token` issued at placement
            // (X-Order-Token header). Symmetric counterpart to the standard
            // /orders/{id} Get which uses JWT customer/admin auth. Token is
            // single-use: consumed (column cleared) on successful read.
            //
            // Headless clients (storefronts, mobile apps, kiosks, agents)
            // call this to render an order-confirmation view without
            // requiring the customer to be authenticated.
            uriTemplate: '/orders/{incrementId}/details',
            name: 'get_order_by_token',
            uriVariables: [
                'incrementId' => new Link(fromClass: Order::class, identifiers: []),
            ],
            requirements: ['incrementId' => '[a-zA-Z0-9_-]+'],
            extraProperties: ['no_iri' => true],
            security: 'true',
            description: 'Read an order by increment ID, authorised by the one-time guest access token issued at checkout. The token travels in the X-Order-Token request header, not in the payload.',
        ),
    ],
    graphQlOperations: [
        new Query(
            name: 'item_query',
            description: 'Get an order by ID',
            // Row-level denial is converted to a null result by
            // OwnershipDenialProvider, matching the missing-row shape.
            security: "has_backend_access('orders') or is_owner(object, 'customerId')",
        ),
        new QueryCollection(
            name: 'collection_query',
            description: 'Get orders',
            security: "is_granted('ROLE_ADMIN') or is_granted('orders/read')",
            extraArgs: [
                'createdFrom' => ['type' => 'String', 'description' => 'Created at or after this UTC date or datetime; a bare date means from 00:00:00'],
                'createdTo' => ['type' => 'String', 'description' => 'Created at or before this UTC date or datetime; a bare date includes the whole day'],
                'updatedSince' => ['type' => 'String', 'description' => 'Updated at or after this UTC date or datetime'],
                'state' => ['type' => 'String', 'description' => 'Filter by order state (new, pending_payment, processing, complete, closed, canceled, holded, payment_review). An order that waits for a shipment is in the state new (status Pending: no invoice yet), pending_payment (the payment is not confirmed) or processing. A shipment needs no invoice: the store lets you ship a new order, and its payment is then not recorded yet'],
                'storeId' => ['type' => 'Int', 'description' => 'Filter by store view ID'],
                'customerId' => ['type' => 'Int', 'description' => 'All orders belonging to one customer'],
                'status' => ['type' => 'String', 'description' => 'Filter by order status (pending, processing, complete, …)'],
                'email' => ['type' => 'String', 'description' => 'Exact customer-email match'],
                'emailLike' => ['type' => 'String', 'description' => 'Partial customer-email match'],
                'incrementId' => ['type' => 'String', 'description' => 'Exact increment-ID lookup (returns 0 or 1 order)'],
                'search' => ['type' => 'String', 'description' => 'Free text: every word must match part of the order number, email, customer name, or billing name'],
            ],
        ),
        new Query(
            // Named 'guest' → field `guestOrder` (not `guestOrderOrder`).
            security: 'true',
            name: 'guest',
            args: ['incrementId' => ['type' => 'String!'], 'accessToken' => ['type' => 'String!']],
            description: 'Get guest order by increment ID and access token',
            resolver: CustomQueryResolver::class,
        ),
        new QueryCollection(
            // Named 'customer' → field `customerOrders` (not `customerOrdersOrders`).
            name: 'customer',
            args: ['page' => ['type' => 'Int'], 'pageSize' => ['type' => 'Int'], 'status' => ['type' => 'String']],
            description: 'Get orders for authenticated customer',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('orders/read')",
        ),
        // Names omit the "Order" noun: ApiPlatform appends the resource shortName,
        // so `place` → field `placeOrder` and `cancel` → `cancelOrder`.
        new Mutation(
            security: 'true',
            name: 'place',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/create'],
            args: [
                'cartId' => ['type' => 'ID'],
                'maskedId' => ['type' => 'String'],
                'paymentMethod' => ['type' => 'String'],
                'shippingMethod' => ['type' => 'String'],
                'guestEmail' => ['type' => 'String'],
                'guestCustomer' => ['type' => 'Iterable', 'description' => 'A guest order only: prefix, firstname, middlename, lastname, suffix, dob, taxvat and gender of the customer, for a store that asks a guest for them'],
                'customerCustomAttributes' => ['type' => 'Iterable', 'description' => 'A guest order only: the values of the custom attributes of the Checkout Registration form, keyed by attribute code. Each required attribute of the form must be in it'],
                'orderNote' => ['type' => 'String'],
                'agreementIds' => ['type' => '[Int]', 'description' => 'The IDs of the terms and conditions that the customer accepted. When the store asks for them, each required one must be in it'],
                'sendConfirmation' => ['type' => 'Boolean', 'description' => 'An admin or an API token with the grant to create orders only. False places the order without the new order email'],
            ],
            description: 'Place order from cart (requires maskedId for guest, or authentication for customer carts)',
        ),
        new Mutation(
            name: 'cancel',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/cancel'],
            args: [
                'orderId' => ['type' => 'ID'],
                'incrementId' => ['type' => 'String'],
                'reason' => ['type' => 'String', 'description' => 'Optional cancellation reason'],
            ],
            description: 'Cancel an order',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('orders/write')",
        ),
        // Names omit the "Order" noun: ApiPlatform appends the resource shortName,
        // so these surface as holdOrder / unholdOrder / addCommentOrder rather than
        // a stuttering holdOrderOrder.
        new Mutation(
            name: 'hold',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/hold'],
            args: [
                'orderId' => ['type' => 'ID'],
                'incrementId' => ['type' => 'String'],
                'reason' => ['type' => 'String', 'description' => 'Optional reason'],
            ],
            description: 'Put an order on hold',
            security: "is_granted('ROLE_ADMIN') or is_granted('orders/write')",
        ),
        new Mutation(
            name: 'unhold',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/unhold'],
            args: [
                'orderId' => ['type' => 'ID'],
                'incrementId' => ['type' => 'String'],
                'reason' => ['type' => 'String', 'description' => 'Optional reason'],
            ],
            description: 'Release an order from hold',
            security: "is_granted('ROLE_ADMIN') or is_granted('orders/write')",
        ),
        new Mutation(
            name: 'addComment',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/comment'],
            args: [
                'orderId' => ['type' => 'ID'],
                'incrementId' => ['type' => 'String'],
                'comment' => ['type' => 'String!'],
                'status' => ['type' => 'String', 'description' => 'New order status; must be one assigned to the order\'s current state'],
                'notifyCustomer' => ['type' => 'Boolean'],
                'visibleOnFront' => ['type' => 'Boolean'],
            ],
            description: 'Add a status-history comment to an order',
            security: "is_granted('ROLE_ADMIN') or is_granted('orders/write')",
        ),
    ],
    provider: OrderProvider::class,
    processor: OrderProcessor::class,
)]
class Order extends CrudResource
{
    public const string MODEL = 'sales/order';

    /** Admin ACL gate for admin-token requests. Mirrors backend Mage_Adminhtml_Sales_OrderController. */
    public const string ADMIN_RESOURCE = 'sales/order';

    #[ApiProperty(description: 'Order entity ID', writable: false, identifier: true)]
    public ?int $id = null;

    #[ApiProperty(description: 'Human-readable order number (e.g., 100000123)', writable: false)]
    public ?string $incrementId = null;

    #[ApiProperty(description: 'Customer ID, null for guest orders', writable: false)]
    public ?int $customerId = null;

    #[ApiProperty(description: 'Customer email address', writable: false)]
    public ?string $customerEmail = null;

    #[ApiProperty(description: 'Customer first name', writable: false)]
    public ?string $customerFirstname = null;

    #[ApiProperty(description: 'Customer last name', writable: false)]
    public ?string $customerLastname = null;

    #[ApiProperty(description: 'Customer middle name snapshot', writable: false)]
    public ?string $customerMiddlename = null;

    #[ApiProperty(description: 'Customer name prefix snapshot', writable: false)]
    public ?string $customerPrefix = null;

    #[ApiProperty(description: 'Customer name suffix snapshot', writable: false)]
    public ?string $customerSuffix = null;

    #[ApiProperty(description: 'Customer VAT/tax number snapshot', writable: false)]
    public ?string $customerTaxvat = null;

    #[ApiProperty(description: 'Customer date of birth snapshot', writable: false)]
    public ?string $customerDob = null;

    #[ApiProperty(description: 'Customer gender option ID snapshot', writable: false)]
    public ?int $customerGender = null;

    #[ApiProperty(description: 'Customer group ID', writable: false)]
    public ?int $customerGroupId = null;

    #[ApiProperty(description: 'Whether the order was placed as a guest', writable: false)]
    public bool $customerIsGuest = false;

    /** @var array<string, mixed>|null */
    #[ApiProperty(description: 'Values of the user-defined customer attributes when the order was placed, keyed by attribute code, in the shape of customAttributes of a customer. A customer or a guest gets the attributes of the storefront customer forms only', writable: false, extraProperties: [CustomAttributeSchema::KEY => 'customer'])]
    public ?array $customerCustomAttributes = null;

    /** @var array<string, string|list<string>>|null */
    #[ApiProperty(description: 'The option labels of the dropdown, multiselect and Yes/No values of customerCustomAttributes, keyed by attribute code, as the customer saw them when the order was placed. A multiselect has a list of labels', writable: false, extraProperties: ['computed' => true])]
    public ?array $customerCustomAttributeLabels = null;

    #[ApiProperty(description: 'Customer note captured at checkout (orderNote at placement)', writable: false)]
    public ?string $customerNote = null;

    #[ApiProperty(description: 'Order status (pending, processing, complete, canceled, etc.)', writable: false, extraProperties: [EnumSource::KEY => 'sales/order_config::getStatuses'])]
    public ?string $status = null;

    #[ApiProperty(description: 'Order state (new, processing, complete, closed, canceled)', writable: false, extraProperties: [EnumSource::KEY => 'sales/order_config::getStates'])]
    public ?string $state = null;

    /**
     * Order line items. Typed as untyped array so GraphQL exposes as Iterable
     * scalar (queryable bare). OrderItem is a plain DTO with no #[ApiResource],
     * so wrapping in IterableCursorConnection breaks: the connection resolver
     * can't materialize edges without a registered Read operation on the
     * element type and returns null edges.
     * @var array<int, array<string, mixed>>
     */
    #[ApiProperty(description: 'Order line items', writable: false, extraProperties: ['computed' => true])]
    public array $items = [];

    #[ApiProperty(description: 'Billing address', writable: false, readableLink: true, extraProperties: ['computed' => true])]
    public ?Address $billingAddress = null;

    #[ApiProperty(description: 'Shipping address', writable: false, readableLink: true, extraProperties: ['computed' => true])]
    public ?Address $shippingAddress = null;

    /** @var array<string, float|null> */
    #[ApiProperty(description: 'Order price totals', writable: false, extraProperties: ['computed' => true])]
    public array $prices = [];

    #[ApiProperty(description: 'Payment method code', writable: false, extraProperties: ['computed' => true])]
    public ?string $paymentMethod = null;

    #[ApiProperty(description: 'Payment method display title', writable: false, extraProperties: ['computed' => true])]
    public ?string $paymentMethodTitle = null;

    #[ApiProperty(description: 'Shipping method code (carrier_method)', writable: false)]
    public ?string $shippingMethod = null;

    #[ApiProperty(description: 'Shipping method description', writable: false)]
    public ?string $shippingDescription = null;

    #[ApiProperty(description: 'Applied coupon code', writable: false)]
    public ?string $couponCode = null;

    #[ApiProperty(description: 'Display name of the coupon rule', writable: false)]
    public ?string $couponRuleName = null;

    #[ApiProperty(description: 'Description of the applied discount', writable: false)]
    public ?string $discountDescription = null;

    /** @var int[] */
    #[ApiProperty(description: 'Sales rule IDs applied to the order', writable: false, extraProperties: ['computed' => true])]
    public array $appliedRuleIds = [];

    /** @var array<string, float> */
    #[ApiProperty(description: 'Applied gift card codes with the amount consumed per code', writable: false, extraProperties: ['computed' => true])]
    public array $giftcardCodes = [];

    #[ApiProperty(description: 'Store ID', writable: false)]
    public int $storeId = 1;

    #[ApiProperty(description: 'Store name snapshot at placement', writable: false)]
    public ?string $storeName = null;

    #[ApiProperty(description: 'Quote (cart) ID the order was placed from', writable: false)]
    public ?int $quoteId = null;

    #[ApiProperty(description: 'Whether the order contains only virtual products', writable: false)]
    public bool $isVirtual = false;

    #[ApiProperty(description: 'Total order weight', writable: false)]
    public ?float $weight = null;

    #[ApiProperty(description: 'Whether the order confirmation email was sent', writable: false)]
    public bool $emailSent = false;

    #[ApiProperty(description: 'External system order ID', writable: false)]
    public ?string $extOrderId = null;

    #[ApiProperty(description: 'External system customer ID', writable: false)]
    public ?string $extCustomerId = null;

    #[ApiProperty(description: 'Order currency code', writable: false, extraProperties: ['computed' => true])]
    public string $currency = 'USD';

    #[ApiProperty(description: 'Base (website) currency code', writable: false)]
    public ?string $baseCurrencyCode = null;

    #[ApiProperty(description: 'Global currency code', writable: false)]
    public ?string $globalCurrencyCode = null;

    #[ApiProperty(description: 'Order state before it was put on hold', writable: false)]
    public ?string $holdBeforeState = null;

    #[ApiProperty(description: 'Order status before it was put on hold', writable: false)]
    public ?string $holdBeforeStatus = null;

    // Fraud-relevant request metadata, never echoed to a customer or
    // guest-token reader.
    #[ApiProperty(description: 'Client IP the order was placed from (admin/API readers only)', writable: false, security: "has_backend_access('orders')", extraProperties: ['computed' => true])]
    public ?string $remoteIp = null;

    #[ApiProperty(description: 'X-Forwarded-For header at placement (admin/API readers only)', writable: false, security: "has_backend_access('orders')", extraProperties: ['computed' => true])]
    public ?string $xForwardedFor = null;

    #[ApiProperty(description: 'Total number of distinct items', writable: false)]
    public int $totalItemCount = 0;

    #[ApiProperty(description: 'Total quantity ordered', writable: false)]
    public float $totalQtyOrdered = 0;

    #[ApiProperty(description: 'Access token for guest order lookup', writable: false, extraProperties: ['computed' => true])]
    public ?string $accessToken = null;

    #[ApiProperty(description: 'One-time HMAC token to create a customer account from a guest order (only set when looking up a guest order whose email has no account yet)', writable: false, extraProperties: ['computed' => true])]
    public ?string $accountToken = null;

    #[ApiProperty(description: 'Order creation date (UTC)', writable: false)]
    public ?string $createdAt = null;

    #[ApiProperty(description: 'Last update date (UTC)', writable: false)]
    public ?string $updatedAt = null;

    /** @var array<array{note: string|null, status: string|null, createdAt: string, isCustomerNotified: bool, isVisibleOnFront: bool}> */
    #[ApiProperty(description: 'Order status change history', writable: false, extraProperties: ['computed' => true])]
    public array $statusHistory = [];

    /** @var Shipment[] */
    #[ApiProperty(description: 'Order shipments', writable: false, extraProperties: ['computed' => true])]
    public array $shipments = [];

    /** @var array<array{code: string, label: string}> */
    #[ApiProperty(description: 'Statuses that a comment may set: the ones assigned to the current state (admin/API readers only, single-order views)', writable: false, security: "has_backend_access('orders')", extraProperties: ['computed' => true])]
    public array $availableStatuses = [];

    /** @var string[] */
    #[ApiProperty(description: 'Actions the order allows now, as the order model decides them: invoice, ship, creditmemo, hold, unhold, cancel, comment (admin/API readers only, single-order views). The admin role can still deny an action.', writable: false, security: "has_backend_access('orders')", extraProperties: ['computed' => true])]
    public array $availableActions = [];

    /** @var array<array{code: string, title: string}> */
    #[ApiProperty(description: 'Carriers of the order\'s store that support tracking, as the admin shipment form lists them; "custom" with any title is also accepted (admin/API readers only, single-order views)', writable: false, security: "has_backend_access('orders')", extraProperties: ['computed' => true])]
    public array $trackingCarriers = [];

    public function __construct() {}

    public static function afterLoad(self $dto, object $model): void
    {
        $dto->currency = OrderCurrency::of($model);
    }
}
