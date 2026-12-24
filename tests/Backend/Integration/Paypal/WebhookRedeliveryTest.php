<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoBackendTestCase::class)->group('backend', 'paypal');

/**
 * PayPal sends an event again until the store answers with a 2xx status. The store must handle the event in one of
 * these deliveries, and only once.
 */

// Registers a capture, and runs a step of the test before and after this work.
class WebhookRedeliveryHandler extends Maho_Paypal_Model_Webhook_Handler_CaptureCompleted
{
    public static int $calls = 0;
    public static ?Closure $before = null;
    public static ?Closure $after = null;

    #[\Override]
    public function handle(array $payload): void
    {
        self::$calls++;
        self::$before?->__invoke($payload);
        parent::handle($payload);
        self::$after?->__invoke($payload);
    }
}

class WebhookRedeliveryVerifier extends Maho_Paypal_Model_Webhook_Verifier
{
    #[\Override]
    public function verify(array $headers, string $body): bool
    {
        return true;
    }
}

function webhookRedeliveryOrder(): Mage_Sales_Model_Order
{
    $order = Mage::getModel('sales/order')
        ->setIncrementId('REDELIVERY-' . uniqid())
        ->setStoreId(1)
        ->setCustomerIsGuest()->setCustomerEmail('redelivery@example.com')
        ->setState(Mage_Sales_Model_Order::STATE_NEW)->setStatus('pending')
        ->setBaseCurrencyCode('USD')->setOrderCurrencyCode('USD')->setGlobalCurrencyCode('USD')
        ->setStoreToOrderRate(1)->setBaseToOrderRate(1)
        ->setSubtotal(100.0)->setBaseSubtotal(100.0)
        ->setGrandTotal(100.0)->setBaseGrandTotal(100.0);
    $order->addItem(Mage::getModel('sales/order_item')->setData([
        'sku' => 'redelivery', 'name' => 'Redelivery', 'product_type' => 'simple', 'qty_ordered' => 1,
        'price' => 100, 'base_price' => 100, 'row_total' => 100, 'base_row_total' => 100,
    ]));
    $order->setPayment(Mage::getModel('sales/order_payment')->setMethod(Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT));
    $order->save();

    return $order;
}

/**
 * @return array<string, mixed>
 */
function webhookRedeliveryEvent(string $orderIncrementId, string $eventType = 'PAYMENT.CAPTURE.COMPLETED'): array
{
    return [
        'id' => 'WH-REDELIVERY-' . strtoupper(bin2hex(random_bytes(6))),
        'event_type' => $eventType,
        'resource_type' => 'capture',
        'resource' => [
            'id' => 'CAP' . strtoupper(bin2hex(random_bytes(6))),
            'invoice_id' => $orderIncrementId,
            'amount' => ['currency_code' => 'USD', 'value' => '100.00'],
        ],
    ];
}

/**
 * @param array<string, mixed> $payload
 */
function webhookRedeliveryStatus(array $payload): int
{
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create(
        '/paypal/webhook',
        'POST',
        server: ['CONTENT_TYPE' => 'application/json'],
        content: Mage::helper('core')->jsonEncode($payload),
    ));
    $request->setRouteName('paypal')->setControllerName('webhook')->setActionName('index')->setDispatched(true);
    $controller = new Maho_Paypal_WebhookController($request, new Mage_Core_Controller_Response_Http());
    $controller->indexAction();

    return $controller->getResponse()->getHttpResponseCode();
}

/**
 * @param array<string, mixed> $payload
 * @param array<string, mixed> $data
 */
function webhookRedeliveryRecord(array $payload, array $data): Maho_Paypal_Model_Webhook_Event
{
    return Mage::getModel('paypal/webhook_event')
        ->setData($data + ['paypal_event_id' => $payload['id'], 'event_type' => $payload['event_type']])
        ->save();
}

/**
 * @param array<string, mixed> $payload
 */
function webhookRedeliveryLoad(array $payload): Maho_Paypal_Model_Webhook_Event
{
    return Mage::getModel('paypal/webhook_event')->load($payload['id'], 'paypal_event_id');
}

function webhookRedeliveryAgo(int $minutes): string
{
    return (string) Mage::app()->getLocale()->formatDateForDb("-{$minutes} minutes");
}

beforeEach(function (): void {
    WebhookRedeliveryHandler::$calls = 0;
    WebhookRedeliveryHandler::$before = null;
    WebhookRedeliveryHandler::$after = null;
    Mage::getConfig()->setNode('global/models/paypal/rewrite/webhook_handler_captureCompleted', WebhookRedeliveryHandler::class);
    Mage::getConfig()->setNode('global/models/paypal/rewrite/webhook_verifier', WebhookRedeliveryVerifier::class);

    $this->order = webhookRedeliveryOrder();
    $this->payload = webhookRedeliveryEvent($this->order->getIncrementId());
    $this->invoices = fn(): int => Mage::getModel('sales/order')->load($this->order->getId())->getInvoiceCollection()->getSize();
    $this->captures = fn(): int => Mage::getResourceModel('sales/order_payment_transaction_collection')
        ->addFieldToFilter('txn_id', $this->payload['resource']['id'])
        ->getSize();
});

afterEach(function (): void {
    webhookRedeliveryLoad($this->payload)->delete();
    Mage::register('isSecureArea', true, true);
    Mage::getModel('sales/order')->load($this->order->getId())->delete();
    Mage::unregister('isSecureArea');
});

it('registers the capture when PayPal sends the event again after a delivery that failed', function (): void {
    WebhookRedeliveryHandler::$before = fn() => throw new RuntimeException('The database went away');

    expect(webhookRedeliveryStatus($this->payload))->toBe(500);
    $event = webhookRedeliveryLoad($this->payload);
    expect($event->getStatus())->toBe('error')
        ->and($event->getErrorMessage())->toBe('The database went away')
        ->and(($this->captures)())->toBe(0);

    WebhookRedeliveryHandler::$before = null;
    expect(webhookRedeliveryStatus($this->payload))->toBe(200);
    $event = webhookRedeliveryLoad($this->payload);
    expect($event->getStatus())->toBe('processed')
        ->and($event->getErrorMessage())->toBeNull()
        ->and($event->getPayload())->toBeNull()
        ->and(($this->captures)())->toBe(1)
        ->and(($this->invoices)())->toBe(1);

    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and(WebhookRedeliveryHandler::$calls)->toBe(2)
        ->and(($this->invoices)())->toBe(1);
});

it('asks PayPal to send the event again after each delivery that fails', function (): void {
    WebhookRedeliveryHandler::$before = fn() => throw new RuntimeException('Failure ' . WebhookRedeliveryHandler::$calls);

    foreach ([1, 2, 3] as $attempt) {
        expect(webhookRedeliveryStatus($this->payload))->toBe(500);
        $event = webhookRedeliveryLoad($this->payload);
        expect($event->getStatus())->toBe('error')
            ->and($event->getErrorMessage())->toBe("Failure {$attempt}");
    }

    expect(WebhookRedeliveryHandler::$calls)->toBe(3);
});

it('registers the capture once when the first delivery failed after it saved the invoice', function (): void {
    WebhookRedeliveryHandler::$after = fn() => throw new RuntimeException('The process stopped after the invoice');
    expect(webhookRedeliveryStatus($this->payload))->toBe(500)
        ->and(($this->invoices)())->toBe(1);

    WebhookRedeliveryHandler::$after = null;
    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('processed')
        ->and(($this->captures)())->toBe(1)
        ->and(($this->invoices)())->toBe(1);
});

it('handles the event of an earlier delivery by its state', function (array $record, int $status, int $calls, string $finalStatus): void {
    foreach (['created_at', 'processed_at'] as $column) {
        if (isset($record[$column])) {
            $record[$column] = webhookRedeliveryAgo($record[$column]);
        }
    }
    webhookRedeliveryRecord($this->payload, $record);

    expect(webhookRedeliveryStatus($this->payload))->toBe($status)
        ->and(WebhookRedeliveryHandler::$calls)->toBe($calls)
        ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe($finalStatus)
        ->and(($this->captures)())->toBe($calls);
})->with([
    'handled' => [['status' => 'processed', 'created_at' => 60, 'processed_at' => 60], 200, 0, 'processed'],
    'handled a moment ago' => [['status' => 'processed'], 200, 0, 'processed'],
    'skipped' => [['status' => 'skipped', 'created_at' => 60], 200, 0, 'skipped'],
    'failed a moment ago' => [['status' => 'error', 'error_message' => 'Failure'], 200, 1, 'processed'],
    'failed one day ago' => [['status' => 'error', 'created_at' => 1440, 'processed_at' => 1440], 200, 1, 'processed'],
    'in progress' => [['status' => 'processing'], 500, 0, 'processing'],
    'in progress for 9 minutes' => [['status' => 'processing', 'created_at' => 9], 500, 0, 'processing'],
    'dead for 11 minutes' => [['status' => 'processing', 'created_at' => 11], 200, 1, 'processed'],
    'retry in progress' => [['status' => 'processing', 'created_at' => 1440, 'processed_at' => 1], 500, 0, 'processing'],
    'retry dead for 11 minutes' => [['status' => 'processing', 'created_at' => 1440, 'processed_at' => 11], 200, 1, 'processed'],
]);

it('runs the handler once when a second delivery arrives during the work', function (?array $record): void {
    if ($record !== null) {
        webhookRedeliveryRecord($this->payload, $record);
    }
    $second = null;
    WebhookRedeliveryHandler::$before = function (array $payload) use (&$second): void {
        $second = webhookRedeliveryStatus($payload);
    };

    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and($second)->toBe(500)
        ->and(WebhookRedeliveryHandler::$calls)->toBe(1)
        ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('processed')
        ->and(($this->captures)())->toBe(1);

    // PayPal sends the second delivery again
    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and(WebhookRedeliveryHandler::$calls)->toBe(1);
})->with([
    'first attempt' => [null],
    'retry' => [['status' => 'error', 'error_message' => 'Failure']],
]);

it('gives a failed event to only one of two deliveries', function (): void {
    webhookRedeliveryRecord($this->payload, ['status' => 'error', 'error_message' => 'Failure']);
    $resource = Mage::getResourceModel('paypal/webhook_event');

    expect($resource->startRetry($this->payload['id'], 600))->toBeTrue()
        ->and($resource->startRetry($this->payload['id'], 600))->toBeFalse();
});

it('leaves the other events alone when it retries one', function (): void {
    webhookRedeliveryRecord($this->payload, ['status' => 'error', 'error_message' => 'Failure']);
    $other = webhookRedeliveryEvent($this->order->getIncrementId());
    webhookRedeliveryRecord($other, ['status' => 'error', 'error_message' => 'Other failure']);

    try {
        expect(webhookRedeliveryStatus($this->payload))->toBe(200)
            ->and(WebhookRedeliveryHandler::$calls)->toBe(1)
            ->and(webhookRedeliveryLoad($other)->getStatus())->toBe('error')
            ->and(webhookRedeliveryLoad($other)->getErrorMessage())->toBe('Other failure');
    } finally {
        webhookRedeliveryLoad($other)->delete();
    }
});

it('cancels the order when PayPal sends a voided authorization again after a delivery that failed', function (): void {
    $this->payload = webhookRedeliveryEvent($this->order->getIncrementId(), 'PAYMENT.AUTHORIZATION.VOIDED');
    webhookRedeliveryRecord($this->payload, ['status' => 'error', 'error_message' => 'Failure']);

    foreach ([1, 2] as $delivery) {
        expect(webhookRedeliveryStatus($this->payload))->toBe(200, "delivery {$delivery}")
            ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('processed');
        $order = Mage::getModel('sales/order')->load($this->order->getId());
        expect($order->getState())->toBe(Mage_Sales_Model_Order::STATE_CANCELED)
            ->and($order->getStatusHistoryCollection()->addFieldToFilter('comment', ['like' => '%voided%'])->getSize())->toBe(1);
    }
});

it('skips an event type that Maho does not know, in each delivery', function (): void {
    $this->payload['event_type'] = 'BILLING.PLAN.CREATED';

    foreach ([1, 2] as $delivery) {
        expect(webhookRedeliveryStatus($this->payload))->toBe(200, "delivery {$delivery}")
            ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('skipped');
    }
});
