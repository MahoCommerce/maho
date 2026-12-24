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

// Registers a capture, and runs a step of the test before this work, after the search for the order, and after this work.
class WebhookRedeliveryHandler extends Maho_Paypal_Model_Webhook_Handler_CaptureCompleted
{
    public static int $calls = 0;
    public static ?Closure $before = null;
    public static ?Closure $afterSearch = null;
    public static ?Closure $after = null;

    #[\Override]
    public function handle(array $payload): void
    {
        self::$calls++;
        self::$before?->__invoke($payload);
        parent::handle($payload);
        self::$after?->__invoke($payload);
    }

    #[\Override]
    protected function _findOrder(array $payload): ?Mage_Sales_Model_Order
    {
        $order = parent::_findOrder($payload);
        self::$afterSearch?->__invoke($payload);
        return $order;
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

// Fails after the other observers of the event, in one test
class WebhookRedeliveryObserver
{
    public static bool $fails = false;

    public function fail(): void
    {
        if (self::$fails) {
            throw new RuntimeException('An observer failed');
        }
    }
}

// A read connection that is late: it does not have the row that another delivery wrote
class WebhookRedeliveryLateTransaction extends Mage_Sales_Model_Order_Payment_Transaction
{
    #[\Override]
    public function load(int|string|null $id, ?string $field = null): static
    {
        return $this;
    }
}

// The events in a store with a late replica: a read of the replica fails
class WebhookRedeliveryEventResource extends Maho_Paypal_Model_Resource_Webhook_Event
{
    public static ?Closure $afterStart = null;
    private bool $isSaving = false;

    #[\Override]
    public function startRetry(string $paypalEventId, int $timeout): ?string
    {
        $start = parent::startRetry($paypalEventId, $timeout);
        self::$afterStart?->__invoke();
        return $start;
    }

    #[\Override]
    public function save(Mage_Core_Model_Abstract $object): static
    {
        $this->isSaving = true;
        try {
            return parent::save($object);
        } finally {
            $this->isSaving = false;
        }
    }

    #[\Override]
    protected function _getReadAdapter(): Maho\Db\Adapter\AdapterInterface|false
    {
        // A save reads the columns of the table here
        return $this->isSaving ? parent::_getReadAdapter() : throw new LogicException('Read from the replica');
    }
}

function webhookRedeliveryObserve(string $eventName): void
{
    $node = "global/events/{$eventName}/observers/webhook_redelivery/";
    Mage::getConfig()->setNode($node . 'class', WebhookRedeliveryObserver::class);
    Mage::getConfig()->setNode($node . 'method', 'fail');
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
 */
function webhookRedeliveryStatusWithReplica(array $payload): int
{
    $key = '_resource_singleton/paypal/webhook_event';
    Mage::unregister($key);
    Mage::register($key, new WebhookRedeliveryEventResource());
    try {
        return webhookRedeliveryStatus($payload);
    } finally {
        Mage::unregister($key);
    }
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
    WebhookRedeliveryHandler::$afterSearch = null;
    WebhookRedeliveryHandler::$after = null;
    WebhookRedeliveryEventResource::$afterStart = null;
    WebhookRedeliveryObserver::$fails = false;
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

it('registers the capture once when the first delivery failed after it saved the invoice', function (bool $isReplicaLate): void {
    if ($isReplicaLate) {
        Mage::getConfig()->setNode('global/models/sales/rewrite/order_payment_transaction', WebhookRedeliveryLateTransaction::class);
    }
    WebhookRedeliveryHandler::$after = fn() => throw new RuntimeException('The process stopped after the invoice');
    expect(webhookRedeliveryStatus($this->payload))->toBe(500)
        ->and(($this->invoices)())->toBe(1);

    WebhookRedeliveryHandler::$after = null;
    $comments = fn(): int => Mage::getModel('sales/order')->load($this->order->getId())->getStatusHistoryCollection()->getSize();
    $commentsBefore = $comments();
    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('processed')
        ->and(($this->captures)())->toBe(1)
        ->and(($this->invoices)())->toBe(1)
        ->and($comments())->toBe($commentsBefore);
})->with([
    'a store with one connection' => [false],
    'a store with a late replica' => [true],
]);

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
    'in progress for 59 minutes' => [['status' => 'processing', 'created_at' => 59], 500, 0, 'processing'],
    'dead for 61 minutes' => [['status' => 'processing', 'created_at' => 61], 200, 1, 'processed'],
    'retry in progress for 59 minutes' => [['status' => 'processing', 'created_at' => 1440, 'processed_at' => 59], 500, 0, 'processing'],
    'retry dead for 61 minutes' => [['status' => 'processing', 'created_at' => 1440, 'processed_at' => 61], 200, 1, 'processed'],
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

    $start = $resource->startRetry($this->payload['id'], 3600);
    expect($start)->toBe(webhookRedeliveryLoad($this->payload)->getProcessedAt())
        ->and($start)->not->toBeNull()
        ->and($resource->startRetry($this->payload['id'], 3600))->toBeNull();
});

it('does not run the handler when a later attempt has started since the start of a retry', function (string $status, int $code): void {
    webhookRedeliveryRecord($this->payload, ['status' => 'error', 'error_message' => 'Failure']);
    WebhookRedeliveryEventResource::$afterStart = function () use ($status): void {
        $resource = Mage::getSingleton('core/resource');
        $resource->getConnection('core_write')->update(
            $resource->getTableName('paypal/webhook_event'),
            ['status' => $status, 'processed_at' => Mage::app()->getLocale()->formatDateForDb('+61 minutes')],
            ['paypal_event_id = ?' => $this->payload['id']],
        );
    };

    expect(webhookRedeliveryStatusWithReplica($this->payload))->toBe($code)
        ->and(WebhookRedeliveryHandler::$calls)->toBe(0)
        ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe($status);
})->with([
    'the later attempt is in progress' => ['processing', 500],
    'the later attempt has ended' => ['processed', 200],
]);

it('registers the capture only when no other request changes the order', function (): void {
    $connection = Mage::getSingleton('core/resource')->createUnsharedConnection();
    $lock = "maho_order_mutate:{$this->order->getId()}";
    expect($connection->getLock($lock))->toBeTrue();
    try {
        $status = webhookRedeliveryStatus($this->payload);
    } finally {
        $connection->releaseLock($lock);
        $connection->closeConnection();
    }
    expect($status)->toBe(500)
        ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('error')
        ->and(($this->invoices)())->toBe(0);

    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and(($this->captures)())->toBe(1)
        ->and(($this->invoices)())->toBe(1);
});

it('keeps a change that another request makes to the order before the capture', function (): void {
    WebhookRedeliveryHandler::$afterSearch = function (): void {
        Mage::getModel('sales/order')->load($this->order->getId())->setCustomerEmail('changed@example.com')->save();
    };

    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and(($this->invoices)())->toBe(1)
        ->and(Mage::getModel('sales/order')->load($this->order->getId())->getCustomerEmail())->toBe('changed@example.com');
});

it('does not place an order in a second delivery', function (string $eventType, array $record): void {
    $this->payload['event_type'] = $eventType;
    webhookRedeliveryRecord($this->payload, $record + ['created_at' => webhookRedeliveryAgo(61)]);

    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe($record['status']);
})->with(['CHECKOUT.ORDER.APPROVED', 'CHECKOUT.ORDER.COMPLETED'])->with([
    'failed' => [['status' => 'error', 'error_message' => 'Failure']],
    'dead' => [['status' => 'processing']],
]);

it('keeps the result of the later attempt when an attempt ends after the timeout', function (?array $record, bool $fails): void {
    if ($record !== null) {
        webhookRedeliveryRecord($this->payload, $record);
    }
    WebhookRedeliveryHandler::$before = function (array $payload) use ($fails): void {
        WebhookRedeliveryHandler::$before = null;
        $column = webhookRedeliveryLoad($payload)->getProcessedAt() === null ? 'created_at' : 'processed_at';
        $resource = Mage::getSingleton('core/resource');
        $resource->getConnection('core_write')->update(
            $resource->getTableName('paypal/webhook_event'),
            [$column => webhookRedeliveryAgo(61)],
            ['paypal_event_id = ?' => $payload['id']],
        );
        expect(webhookRedeliveryStatus($payload))->toBe(200);
        if ($fails) {
            WebhookRedeliveryHandler::$after = fn() => throw new RuntimeException('Late failure');
        }
    };

    expect(webhookRedeliveryStatus($this->payload))->toBe($fails ? 500 : 200)
        ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('processed')
        ->and(webhookRedeliveryLoad($this->payload)->getErrorMessage())->toBeNull()
        ->and(($this->captures)())->toBe(1);

    // PayPal sends the event again after the failure of the first attempt
    WebhookRedeliveryHandler::$after = null;
    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and(WebhookRedeliveryHandler::$calls)->toBe(2);
})->with([
    'the first attempt fails' => [null, true],
    'the first attempt ends well' => [null, false],
    'a retry fails' => [['status' => 'error', 'error_message' => 'Failure'], true],
]);

it('ignores the result of an attempt while a later attempt is in progress', function (array $record): void {
    $first = webhookRedeliveryRecord($this->payload, array_map(
        static fn(int|string $value): string => is_int($value) ? webhookRedeliveryAgo($value) : $value,
        $record,
    ));
    $resource = Mage::getResourceModel('paypal/webhook_event');
    expect($resource->startRetry($this->payload['id'], 3600))->not->toBeNull();
    $second = webhookRedeliveryLoad($this->payload);

    $resource->finish($first, 'error', ['error_message' => 'Late failure']);
    expect(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('processing');

    $resource->finish($second, 'processed');
    expect(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('processed')
        ->and(webhookRedeliveryLoad($this->payload)->getErrorMessage())->toBeNull();
})->with([
    'the first attempt' => [['status' => 'processing', 'created_at' => 61]],
    'a retry' => [['status' => 'processing', 'created_at' => 1440, 'processed_at' => 61]],
]);

it('reads the event on the write connection, because a replica can be late', function (): void {
    webhookRedeliveryRecord($this->payload, ['status' => 'error', 'error_message' => 'Failure']);

    expect(webhookRedeliveryStatusWithReplica($this->payload))->toBe(200)
        ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('processed');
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

it('cancels the order in the next delivery when another request holds the order', function (string $eventType): void {
    $payload = webhookRedeliveryEvent($this->order->getIncrementId(), $eventType);
    $connection = Mage::getSingleton('core/resource')->createUnsharedConnection();
    $lock = "maho_order_mutate:{$this->order->getId()}";
    expect($connection->getLock($lock))->toBeTrue();
    try {
        $status = webhookRedeliveryStatus($payload);
    } finally {
        $connection->releaseLock($lock);
        $connection->closeConnection();
    }
    expect($status)->toBe(500)
        ->and(webhookRedeliveryLoad($payload)->getStatus())->toBe('error')
        ->and(webhookRedeliveryStatus($payload))->toBe(200)
        ->and(Mage::getModel('sales/order')->load($this->order->getId())->getState())->toBe(Mage_Sales_Model_Order::STATE_CANCELED);
})->with(['PAYMENT.AUTHORIZATION.VOIDED', 'PAYMENT.CAPTURE.DECLINED']);

it('leaves an order that cannot be canceled as it is', function (): void {
    expect(webhookRedeliveryStatus($this->payload))->toBe(200);
    $payload = webhookRedeliveryEvent($this->order->getIncrementId(), 'PAYMENT.AUTHORIZATION.VOIDED');

    expect(webhookRedeliveryStatus($payload))->toBe(200)
        ->and(webhookRedeliveryLoad($payload)->getStatus())->toBe('processed')
        ->and(Mage::getModel('sales/order')->load($this->order->getId())->getState())->toBe(Mage_Sales_Model_Order::STATE_PROCESSING);
});

it('skips an event type that Maho does not know, in each delivery', function (): void {
    $this->payload['event_type'] = 'BILLING.PLAN.CREATED';

    foreach ([1, 2] as $delivery) {
        expect(webhookRedeliveryStatus($this->payload))->toBe(200, "delivery {$delivery}")
            ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('skipped');
    }
});

it('creates one gift card when an observer of the paid invoice fails in the first delivery', function (): void {
    $this->order->getItemsCollection()->getFirstItem()->setProductType('giftcard')->setProductOptions(['info_buyRequest' => [
        'giftcard_amount' => 100, 'giftcard_recipient_name' => 'Anna', 'giftcard_recipient_email' => 'anna@example.com',
    ]])->save();
    webhookRedeliveryObserve('sales_order_invoice_pay');
    $cards = fn(): int => Mage::getResourceModel('giftcard/giftcard_collection')
        ->addFieldToFilter('purchase_order_id', $this->order->getId())->getSize();
    $emails = count(fetchQueueRows());

    WebhookRedeliveryObserver::$fails = true;
    expect(webhookRedeliveryStatus($this->payload))->toBe(500)
        ->and($cards())->toBe(0)
        ->and(fetchQueueRows())->toHaveCount($emails)
        ->and(($this->invoices)())->toBe(0);

    WebhookRedeliveryObserver::$fails = false;
    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and($cards())->toBe(1)
        ->and(fetchQueueRows())->toHaveCount($emails + 1)
        ->and(($this->invoices)())->toBe(1);

    Mage::getResourceModel('giftcard/giftcard_collection')->addFieldToFilter('purchase_order_id', $this->order->getId())->walk('delete');
    $email = array_last(fetchQueueRows());
    queueAdapter()->delete(\Maho\Queue\QueueManager::tableName(), ['message_id = ?' => $email['message_id']]);
});

it('does not save a payment token again after its deletion', function (bool $isDeleted, int $tokens): void {
    $customer = Mage::getModel('customer/customer')->setWebsiteId(1)->setEmail(uniqid('vault-') . '@example.com')
        ->setFirstname('Vault')->setLastname('Test')->save();
    $this->payload = webhookRedeliveryEvent('', 'VAULT.PAYMENT-TOKEN.CREATED');
    $tokenId = strtolower($this->payload['resource']['id']);
    $this->payload['resource'] = ['id' => $tokenId, 'customer' => ['id' => (string) $customer->getId()], 'payment_source' => ['paypal' => []]];
    webhookRedeliveryRecord($this->payload, ['status' => 'error', 'error_message' => 'Failure']);
    $deletion = webhookRedeliveryEvent('', 'VAULT.PAYMENT-TOKEN.DELETED');
    $deletion['resource'] = ['id' => $isDeleted ? $tokenId : 'another-token'];

    try {
        expect(webhookRedeliveryStatus($deletion))->toBe(200)
            ->and(webhookRedeliveryStatusWithReplica($this->payload))->toBe(200)
            ->and(webhookRedeliveryLoad($this->payload)->getStatus())->toBe('processed')
            ->and(Mage::getResourceModel('paypal/vault_token_collection')->addPaypalTokenFilter($tokenId)->getSize())->toBe($tokens);
    } finally {
        webhookRedeliveryLoad($deletion)->delete();
        Mage::register('isSecureArea', true, true);
        $customer->delete();
        Mage::unregister('isSecureArea');
    }
})->with([
    'the token of the event' => [true, 0],
    'another token' => [false, 1],
]);
