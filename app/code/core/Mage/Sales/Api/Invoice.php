<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

namespace Mage\Sales\Api;

use ApiPlatform\Metadata\ApiProperty;
use Maho\Config\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\RequestBody;
use Maho\ApiPlatform\CrudResource;
use Maho\ApiPlatform\Security\OperationAccessChecker;
use Maho\ApiPlatform\Metadata\ListFilter;

#[ApiResource(
    mahoOperations: ['read' => 'View', 'create' => 'Create', 'write' => 'Manage'],
    shortName: 'Invoice',
    description: 'Order invoice resource',
    operations: [
        new GetCollection(
            uriTemplate: '/invoices',
            name: 'invoice_list',
            description: 'List the invoices of all orders, newest first',
            parameters: [
                'search' => new ListFilter('Every word must match part of the invoice number, the order number or the billing name. An invoice and an order can have the same number'),
                'orderId' => new ListFilter('Only the invoices of this order ID', 'integer'),
                'state' => new ListFilter('Only the invoices in this state', enum: ['open', 'paid', 'canceled']),
                'createdFrom' => new ListFilter('Created at or after this UTC date or datetime; a bare date means from 00:00:00'),
                'createdTo' => new ListFilter('Created at or before this UTC date or datetime; a bare date includes the whole day'),
            ],
            security: "is_granted('ROLE_ADMIN') or is_granted('invoices/read')",
        ),
        new Get(
            uriTemplate: '/invoices/{id}',
            name: 'invoice_get',
            requirements: ['id' => '\d+'],
            description: 'Get an invoice by ID',
            security: "is_granted('ROLE_ADMIN') or is_granted('invoices/read')",
        ),
        new GetCollection(
            uriTemplate: '/orders/{orderId}/invoices',
            name: 'order_invoices',
            uriVariables: ['orderId' => new Link(toProperty: 'orderId')],
            description: 'List invoices for an order',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('invoices/read')",
            paginationEnabled: false,
        ),
        new Get(
            uriTemplate: '/orders/{orderId}/invoices/{id}/pdf',
            name: 'invoice_pdf',
            uriVariables: [
                'orderId' => new Link(toProperty: 'orderId'),
                'id' => new Link(identifiers: ['id']),
            ],
            // The provider answers with the PDF itself. The JSON formats stay for error bodies and
            // for clients that sent the API default before the PDF format was declared.
            outputFormats: ['pdf' => ['application/pdf'], 'jsonld' => ['application/ld+json'], 'json' => ['application/json']],
            description: 'Download invoice PDF',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('invoices/read')",
        ),
        new GetCollection(
            uriTemplate: '/customers/me/orders/{orderId}/invoices',
            name: 'my_order_invoices',
            uriVariables: ['orderId' => new Link(toProperty: 'orderId')],
            description: 'List invoices for an authenticated customer\'s order',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('invoices/read')",
            paginationEnabled: false,
        ),
        new Get(
            uriTemplate: '/customers/me/orders/{orderId}/invoices/{id}/pdf',
            name: 'my_invoice_pdf',
            uriVariables: [
                'orderId' => new Link(toProperty: 'orderId'),
                'id' => new Link(identifiers: ['id']),
            ],
            // The provider answers with the PDF itself. The JSON formats stay for error bodies and
            // for clients that sent the API default before the PDF format was declared.
            outputFormats: ['pdf' => ['application/pdf'], 'jsonld' => ['application/ld+json'], 'json' => ['application/json']],
            description: 'Download invoice PDF for an authenticated customer\'s order',
            security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('invoices/read')",
        ),
        new Post(
            uriTemplate: '/orders/{orderId}/invoices',
            name: 'order_invoice_create',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/invoice'],
            uriVariables: ['orderId' => new Link(toProperty: 'orderId')],
            security: "is_granted('ROLE_ADMIN') or is_granted('invoices/create')",
            description: 'Create an invoice for an order (full or partial). Body: items [{orderItemId, qty}] (all invoiceable items if omitted), capture ("online"|"offline"|"not_capture"), comment, notifyCustomer',
        ),
        new Post(
            uriTemplate: '/invoices/{id}/capture',
            name: 'invoice_capture',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/capture'],
            requirements: ['id' => '\d+'],
            status: 200,
            security: "is_granted('ROLE_ADMIN') or is_granted('invoices/write')",
            description: 'Capture an open invoice through the order\'s payment gateway',
        ),
        new Post(
            uriTemplate: '/invoices/{id}/void',
            name: 'invoice_void',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/cancel'],
            requirements: ['id' => '\d+'],
            status: 200,
            security: "is_granted('ROLE_ADMIN') or is_granted('invoices/write')",
            description: 'Void a captured invoice',
        ),
        new Post(
            uriTemplate: '/invoices/{id}/cancel',
            name: 'invoice_cancel',
            extraProperties: [OperationAccessChecker::OPERATION_RESOURCE_KEY => 'sales/order/actions/cancel'],
            requirements: ['id' => '\d+'],
            status: 200,
            security: "is_granted('ROLE_ADMIN') or is_granted('invoices/write')",
            description: 'Cancel an open invoice',
        ),
        new Post(
            uriTemplate: '/invoices/{id}/comments',
            name: 'invoice_add_comment',
            requirements: ['id' => '\d+'],
            security: "is_granted('ROLE_ADMIN') or is_granted('invoices/create')",
            description: 'Add a comment to an existing invoice',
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
                                    'notifyCustomer' => ['type' => 'boolean', 'default' => false, 'description' => 'Send the update email of the document, with the comment, to the customer'],
                                    'visibleOnFront' => ['type' => 'boolean', 'default' => false, 'description' => 'Show the comment to the customer in the storefront account'],
                                ],
                                'required' => ['comment'],
                            ],
                        ],
                    ]),
                ),
            ),
        ),
    ],
    security: "is_granted('ROLE_CUSTOMER') or is_granted('ROLE_ADMIN') or is_granted('invoices/read')",
    // No GraphQL surface: the provider resolves invoices through their order,
    // and auto-generated operations would dangle off the class-level security.
    graphQlOperations: [],
    provider: InvoiceProvider::class,
    processor: InvoiceProcessor::class,
)]
class Invoice extends CrudResource
{
    public const string MODEL = 'sales/order_invoice';

    /** Admin ACL gate. References backend abstract controller's constant. */
    public const string ADMIN_RESOURCE = \Mage_Adminhtml_Controller_Sales_Invoice::ADMIN_RESOURCE;

    #[ApiProperty(writable: false, identifier: true)]
    public ?int $id = null;

    #[ApiProperty(writable: false)]
    public ?string $incrementId = null;

    #[ApiProperty(writable: false)]
    public ?int $orderId = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $orderIncrementId = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $billingName = null;

    #[ApiProperty(writable: false)]
    public ?int $storeId = null;

    #[ApiProperty(writable: false)]
    public float $grandTotal = 0.0;

    #[ApiProperty(writable: false)]
    public float $subtotal = 0.0;

    #[ApiProperty(writable: false)]
    public float $taxAmount = 0.0;

    #[ApiProperty(writable: false)]
    public float $shippingAmount = 0.0;

    #[ApiProperty(writable: false)]
    public float $discountAmount = 0.0;

    #[ApiProperty(writable: false)]
    public float $subtotalInclTax = 0.0;

    #[ApiProperty(writable: false)]
    public float $shippingInclTax = 0.0;

    #[ApiProperty(writable: false)]
    public float $totalQty = 0.0;

    #[ApiProperty(writable: false)]
    public float $baseGrandTotal = 0.0;

    #[ApiProperty(writable: false)]
    public float $baseSubtotal = 0.0;

    #[ApiProperty(writable: false)]
    public float $baseTaxAmount = 0.0;

    #[ApiProperty(writable: false)]
    public float $baseShippingAmount = 0.0;

    #[ApiProperty(writable: false)]
    public float $baseDiscountAmount = 0.0;

    #[ApiProperty(writable: false)]
    public ?string $transactionId = null;

    #[ApiProperty(description: 'Currency code for all amount fields', writable: false, extraProperties: ['computed' => true])]
    public string $currency = '';

    #[ApiProperty(writable: false)]
    public ?int $state = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $stateName = null;

    #[ApiProperty(writable: false)]
    public bool $emailSent = false;

    #[ApiProperty(writable: false)]
    public bool $canVoidFlag = false;

    #[ApiProperty(writable: false)]
    public bool $isUsedForRefund = false;

    #[ApiProperty(writable: false)]
    public ?string $discountDescription = null;

    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public ?string $pdfUrl = null;

    #[ApiProperty(writable: false)]
    public ?string $createdAt = null;

    #[ApiProperty(writable: false)]
    public ?string $updatedAt = null;

    /** @var array<int, InvoiceItem> Invoice line items; plain-DTO elements so kept as Iterable scalar (see Shipment.items rationale). */
    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public array $items = [];

    /** @var array<int, array<string, mixed>> Invoice comments; same reason as $items above. */
    #[ApiProperty(writable: false, extraProperties: ['computed' => true])]
    public array $comments = [];

    public static function afterLoad(self $dto, object $model): void
    {
        $dto->currency = OrderCurrency::of($model);

        $dto->stateName = match ($dto->state) {
            \Mage_Sales_Model_Order_Invoice::STATE_OPEN => 'open',
            \Mage_Sales_Model_Order_Invoice::STATE_PAID => 'paid',
            \Mage_Sales_Model_Order_Invoice::STATE_CANCELED => 'canceled',
            default => 'unknown',
        };

        // Lists of all invoices join these columns from the grid table
        if ($model->hasData('order_increment_id')) {
            $dto->orderIncrementId = $model->getData('order_increment_id');
            $dto->billingName = $model->getData('billing_name');
        } else {
            $order = $model->getOrder();
            $dto->orderIncrementId = $order ? $order->getIncrementId() : null;
            $dto->billingName = $order ? $order->getBillingAddress()?->getName() : null;
        }

        $dto->items = [];
        foreach ($model->getData('_preloaded_items') ?? $model->getAllItems() as $item) {
            $itemDto = new InvoiceItem();
            $itemDto->id = (int) $item->getId();
            $itemDto->orderItemId = (int) $item->getOrderItemId();
            $itemDto->productId = $item->getProductId() !== null ? (int) $item->getProductId() : null;
            $itemDto->sku = $item->getSku() ?? '';
            $itemDto->name = $item->getName() ?? '';
            $itemDto->qty = (float) $item->getQty();
            $itemDto->price = (float) $item->getPrice();
            $itemDto->priceInclTax = (float) $item->getPriceInclTax();
            $itemDto->rowTotal = (float) $item->getRowTotal();
            $itemDto->rowTotalInclTax = (float) $item->getRowTotalInclTax();
            $itemDto->taxAmount = (float) $item->getTaxAmount();
            $itemDto->discountAmount = (float) $item->getDiscountAmount();
            $itemDto->basePrice = (float) $item->getBasePrice();
            $itemDto->basePriceInclTax = (float) $item->getBasePriceInclTax();
            $itemDto->baseRowTotal = (float) $item->getBaseRowTotal();
            $itemDto->baseRowTotalInclTax = (float) $item->getBaseRowTotalInclTax();
            $itemDto->baseTaxAmount = (float) $item->getBaseTaxAmount();
            $itemDto->baseDiscountAmount = (float) $item->getBaseDiscountAmount();
            $dto->items[] = $itemDto;
        }

        $dto->comments = [];
        foreach ($model->getData('_preloaded_comments') ?? $model->getCommentsCollection() as $comment) {
            $dto->comments[] = [
                'id' => (int) $comment->getId(),
                'comment' => $comment->getComment(),
                'createdAt' => $comment->getCreatedAt(),
                'isCustomerNotified' => (bool) $comment->getIsCustomerNotified(),
                'isVisibleOnFront' => (bool) $comment->getIsVisibleOnFront(),
            ];
        }
    }
}
