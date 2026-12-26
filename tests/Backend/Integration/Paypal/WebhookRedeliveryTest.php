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

class WebhookRedeliveryVerifier extends Maho_Paypal_Model_Webhook_Verifier
{
    #[\Override]
    public function verify(array $headers, string $body): bool
    {
        return true;
    }
}

// Fails after the other observers of the event, as an error in a module does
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

beforeEach(function (): void {
    WebhookRedeliveryObserver::$fails = false;
    Mage::getConfig()->setNode('global/models/paypal/rewrite/webhook_verifier', WebhookRedeliveryVerifier::class);
    // Before the first save of an order, because Maho keeps the observers of an event after its first dispatch
    foreach (['sales_order_invoice_pay', 'sales_order_save_before'] as $eventName) {
        $node = "global/events/{$eventName}/observers/webhook_redelivery/";
        Mage::getConfig()->setNode($node . 'class', WebhookRedeliveryObserver::class);
        Mage::getConfig()->setNode($node . 'method', 'fail');
    }

    $this->order = webhookRedeliveryOrder();
    $this->payload = [
        'id' => 'WH-REDELIVERY-' . strtoupper(bin2hex(random_bytes(6))),
        'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
        'resource_type' => 'capture',
        'resource' => [
            'id' => 'CAP' . strtoupper(bin2hex(random_bytes(6))),
            'invoice_id' => $this->order->getIncrementId(),
            'amount' => ['currency_code' => 'USD', 'value' => '100.00'],
        ],
    ];
    $this->reload = fn(): Mage_Sales_Model_Order => Mage::getModel('sales/order')->load($this->order->getId());
    $this->event = fn(): Maho_Paypal_Model_Webhook_Event => Mage::getModel('paypal/webhook_event')
        ->load($this->payload['id'], 'paypal_event_id');
});

afterEach(function (): void {
    ($this->event)()->delete();
    Mage::register('isSecureArea', true, true);
    ($this->reload)()->delete();
    Mage::unregister('isSecureArea');
});

it('registers the capture and creates one gift card when PayPal sends the event again after an error', function (): void {
    $this->order->getItemsCollection()->getFirstItem()->setProductType('giftcard')
        ->setProductOptions(['info_buyRequest' => ['giftcard_amount' => 100]])->save();
    $cards = fn(): Maho_Giftcard_Model_Resource_Giftcard_Collection => Mage::getResourceModel('giftcard/giftcard_collection')
        ->addFieldToFilter('purchase_order_id', $this->order->getId());

    WebhookRedeliveryObserver::$fails = true;
    expect(webhookRedeliveryStatus($this->payload))->toBe(500)
        ->and($cards()->getSize())->toBe(0);

    // The third delivery finds the event processed
    WebhookRedeliveryObserver::$fails = false;
    foreach ([2, 3] as $delivery) {
        expect(webhookRedeliveryStatus($this->payload))->toBe(200, "delivery {$delivery}")
            ->and($cards()->getSize())->toBe(1)
            ->and(($this->reload)()->getInvoiceCollection()->getSize())->toBe(1);
    }

    $cards()->walk('delete');
});

it('handles an event that is still in progress only after one hour', function (): void {
    $event = Mage::getModel('paypal/webhook_event')->setData([
        'paypal_event_id' => $this->payload['id'], 'event_type' => $this->payload['event_type'], 'status' => 'processing',
    ])->save();
    expect(webhookRedeliveryStatus($this->payload))->toBe(500)
        ->and(($this->reload)()->getInvoiceCollection()->getSize())->toBe(0);

    $event->setData('created_at', Mage::app()->getLocale()->formatDateForDb('-61 minutes'))->save();
    expect(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and(($this->reload)()->getInvoiceCollection()->getSize())->toBe(1);
});

it('changes the order in the next delivery when another request holds the order', function (string $eventType, string $state): void {
    $this->payload['event_type'] = $eventType;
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
        ->and(($this->reload)()->getState())->toBe(Mage_Sales_Model_Order::STATE_NEW)
        ->and(webhookRedeliveryStatus($this->payload))->toBe(200)
        ->and(($this->reload)()->getState())->toBe($state);
})->with([
    'capture' => ['PAYMENT.CAPTURE.COMPLETED', Mage_Sales_Model_Order::STATE_PROCESSING],
    'cancel' => ['PAYMENT.AUTHORIZATION.VOIDED', Mage_Sales_Model_Order::STATE_CANCELED],
]);

it('keeps a change that another request makes to the order before the capture', function (): void {
    $stale = ($this->reload)();
    ($this->reload)()->setCustomerEmail('changed@example.com')->save();
    $handler = new class ($stale) extends Maho_Paypal_Model_Webhook_Handler_CaptureCompleted {
        public function __construct(private Mage_Sales_Model_Order $stale) {}

        #[\Override]
        protected function _findOrder(array $payload): ?Mage_Sales_Model_Order
        {
            return $this->stale;
        }
    };

    $handler->handle($this->payload);

    expect(($this->reload)()->getInvoiceCollection()->getSize())->toBe(1)
        ->and(($this->reload)()->getCustomerEmail())->toBe('changed@example.com');
});

it('gives back the gift card balance once when the save of the canceled order fails in the first delivery', function (): void {
    $card = Mage::getModel('giftcard/giftcard')
        ->setCode('REDELIVERY-' . uniqid())
        ->setInitialBalance(100.0)->setBalance(80.0)
        ->setStatus(Maho_Giftcard_Model_Giftcard::STATUS_ACTIVE)
        ->setWebsiteIds([1])
        ->save();
    $this->order->setGiftcardAmount(20.0)->setBaseGiftcardAmount(20.0)
        ->setGiftcardCodes(Mage::helper('core')->jsonEncode([$card->getCode() => 20.0]))
        ->save();
    $balance = fn(): float => Mage::getModel('giftcard/giftcard')->load($card->getId())->getBalance();
    $this->payload['event_type'] = 'PAYMENT.AUTHORIZATION.VOIDED';

    try {
        WebhookRedeliveryObserver::$fails = true;
        expect(webhookRedeliveryStatus($this->payload))->toBe(500)
            ->and($balance())->toBe(80.0);

        WebhookRedeliveryObserver::$fails = false;
        expect(webhookRedeliveryStatus($this->payload))->toBe(200)
            ->and($balance())->toBe(100.0);
    } finally {
        $card->delete();
    }
});
