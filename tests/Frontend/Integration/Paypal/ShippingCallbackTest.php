<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

uses(Tests\MahoFrontendTestCase::class)->group('frontend', 'paypal');

class ShippingCallbackTestClient extends Maho_Paypal_Model_Api_Client
{
    /** @var array<string, mixed> */
    public static array $orderRequest = [];

    #[\Override]
    public function createOrder(array $orderRequest): array
    {
        self::$orderRequest = $orderRequest;
        return ['id' => 'CALLBACKCREATED'];
    }

    /** @var array<string, mixed> */
    public static array $approvedOrder = [];

    #[\Override]
    public function getOrder(string $orderId, ?string $fields = null): array
    {
        return self::$approvedOrder;
    }
}

/**
 * Save an active quote with one simple product, linked to a PayPal order.
 */
function shippingCallbackQuote(string $paypalOrderId): ?Mage_Sales_Model_Quote
{
    $product = Mage::getResourceModel('catalog/product_collection')
        ->addAttributeToFilter('type_id', 'simple')
        ->addAttributeToFilter('status', 1)
        ->addAttributeToSelect(['price', 'name'])
        ->setPageSize(1)
        ->getFirstItem();
    if (!$product->getId()) {
        return null;
    }

    $quote = Mage::getModel('sales/quote')->setStoreId(1)->setIsActive(true);
    $quote->addProduct($product, 1);
    $quote->getShippingAddress()->setCountryId('US')->setPostcode('90210');
    $quote->getPayment()->setMethod(Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT)
        ->setAdditionalInformation('paypal_order_id', $paypalOrderId)
        ->setData('paypal_order_id', $paypalOrderId);
    $quote->collectTotals()->save();
    return $quote;
}

function shippingCallbackToken(string $url): string
{
    parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
    return (string) ($params['token'] ?? '');
}

function dispatchPaypalCheckoutAction(string $action, SymfonyRequest $symfonyRequest): Mage_Core_Controller_Response_Http
{
    $request = new Mage_Core_Controller_Request_Http($symfonyRequest);
    $request->setRouteName('paypal')
        ->setControllerName('checkout')
        ->setActionName($action)
        ->setDispatched(true);
    Mage::app()->setRequest($request);

    $controller = new Maho_Paypal_CheckoutController($request, new Mage_Core_Controller_Response_Http());
    $controller->dispatch($action);
    return $controller->getResponse();
}

/**
 * @param array<string, mixed> $query
 */
function shippingCallbackDispatch(string $paypalOrderId, array $query): Mage_Core_Controller_Response_Http
{
    $body = Mage::helper('core')->jsonEncode([
        'id' => $paypalOrderId,
        'shipping_address' => ['country_code' => 'US', 'admin_area_1' => 'CA', 'admin_area_2' => 'Los Angeles', 'postal_code' => '90001'],
    ]);
    return dispatchPaypalCheckoutAction('shippingCallback', SymfonyRequest::create(
        '/paypal/checkout/shippingCallback?' . http_build_query($query),
        'POST',
        server: ['CONTENT_TYPE' => 'application/json'],
        content: $body,
    ));
}

beforeEach(function () {
    Mage::unregister(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    Mage::register(Mage_Core_Model_Session_Abstract::REGISTRY_KEY, $session);
    unset($_SESSION['checkout']);
    Mage::unregister('_singleton/checkout/session');
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());

    $this->paypalOrderId = 'CALLBACK' . strtoupper(bin2hex(random_bytes(4)));
    $this->quote = shippingCallbackQuote($this->paypalOrderId);
    if (!$this->quote) {
        $this->markTestSkipped('No simple product available for testing');
    }
});

afterEach(function () {
    if ($this->quote) {
        Mage::register('isSecureArea', true, true);
        $this->quote->delete();
        Mage::unregister('isSecureArea');
    }
    unset($_SESSION['checkout']);
    Mage::unregister('_singleton/checkout/session');
});

it('sends PayPal the shipping callback URL with the token of the quote', function () {
    $cache = new ReflectionProperty(Mage_Core_Model_Config::class, '_classNameCache');
    $cache->setValue(Mage::getConfig(), []);
    Mage::getConfig()->setNode('global/models/paypal/rewrite/api_client', ShippingCallbackTestClient::class);
    Mage::getSingleton('checkout/session')->setQuoteId((int) $this->quote->getId());

    try {
        $response = dispatchPaypalCheckoutAction('createOrder', SymfonyRequest::create('/paypal/checkout/createOrder', 'POST', [
            'method' => Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT,
            'form_key' => Mage::getSingleton('core/session')->getFormKey(),
        ]));
    } finally {
        Mage::getConfig()->setNode('global/models/paypal/rewrite/api_client', '');
        $cache->setValue(Mage::getConfig(), []);
    }

    $result = Mage::helper('core')->jsonDecode($response->getBody());
    expect($result['success'])->toBeTrue();
    $callbackUrl = ShippingCallbackTestClient::$orderRequest['body']['payment_source']['paypal']['experience_context']
        ['order_update_callback_config']['callback_url'];
    expect($callbackUrl)->toContain('paypal/checkout/shippingCallback')
        ->and(Mage::helper('paypal')->isValidShippingCallbackToken($this->quote, shippingCallbackToken($callbackUrl)))->toBeTrue();
});

it('creates a PayPal order only for the total that the page showed', function (float $difference, bool $created, bool $isSavedTotalOld = false) {
    $shownTotal = (float) $this->quote->getGrandTotal() + $difference;
    if ($isSavedTotalOld) {
        // A special price or a gift card can change after the last calculation of the cart
        $resource = Mage::getSingleton('core/resource');
        $resource->getConnection('core_write')->update(
            $resource->getTableName('sales/quote'),
            ['grand_total' => $shownTotal, 'base_grand_total' => $shownTotal],
            ['entity_id = ?' => (int) $this->quote->getId()],
        );
    }
    $cache = new ReflectionProperty(Mage_Core_Model_Config::class, '_classNameCache');
    $cache->setValue(Mage::getConfig(), []);
    Mage::getConfig()->setNode('global/models/paypal/rewrite/api_client', ShippingCallbackTestClient::class);
    ShippingCallbackTestClient::$orderRequest = [];
    Mage::unregister('_singleton/checkout/type_onepage');
    Mage::getSingleton('checkout/session')->setQuoteId((int) $this->quote->getId());

    try {
        $response = dispatchPaypalCheckoutAction('createOrder', SymfonyRequest::create(
            '/paypal/checkout/createOrder',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: Mage::helper('core')->jsonEncode([
                'method' => Maho_Paypal_Model_Config::METHOD_ADVANCED_CHECKOUT,
                'form_key' => Mage::getSingleton('core/session')->getFormKey(),
                'shown_total' => (string) $shownTotal,
            ]),
        ));
    } finally {
        Mage::getConfig()->setNode('global/models/paypal/rewrite/api_client', '');
        $cache->setValue(Mage::getConfig(), []);
        Mage::unregister('_singleton/checkout/type_onepage');
    }

    $result = Mage::helper('core')->jsonDecode($response->getBody());
    expect($result['success'])->toBe($created)
        ->and($result['total_changed'] ?? false)->toBe(!$created)
        ->and(ShippingCallbackTestClient::$orderRequest !== [])->toBe($created);
})->with([
    'the same total' => [0.0, true],
    'an old total' => [-5.0, false],
    'an old total that the cart still holds' => [-5.0, false, true],
]);

it('takes no payment when the total changed after PayPal got it', function (string $status, bool $refused) {
    $quote = createPlaceableQuote(loadSimplePricedProduct());
    $oldTotal = round((float) $quote->getBaseGrandTotal() - 1, 2);
    $quote->reserveOrderId()->save();
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->update(
        $resource->getTableName('sales/quote'),
        ['grand_total' => $oldTotal, 'base_grand_total' => $oldTotal],
        ['entity_id = ?' => (int) $quote->getId()],
    );
    $quote = Mage::getModel('sales/quote')->loadByIdWithoutStore($quote->getId());

    $message = null;
    try {
        Mage::helper('paypal')->prepareQuoteForPaypalOrder($quote, [
            'id' => $this->paypalOrderId,
            'status' => $status,
            'purchase_units' => [[
                'invoice_id' => $quote->getReservedOrderId(),
                'amount' => ['currency_code' => $quote->getBaseCurrencyCode(), 'value' => (string) $oldTotal],
            ]],
        ], (string) $quote->getPayment()->getMethod());
    } catch (Mage_Core_Exception $e) {
        $message = $e->getMessage();
    } finally {
        Mage::register('isSecureArea', true, true);
        $quote->delete();
        Mage::unregister('isSecureArea');
    }

    expect($message)->toBe($refused ? 'PayPal order amount does not match this cart.' : null);
})->with([
    'before the payment' => ['APPROVED', true],
    // The customer has paid, so the store must create the order
    'after the payment' => ['COMPLETED', false],
]);

it('takes no payment when the customer did not accept the terms and conditions', function () {
    $store = Mage::app()->getStore();
    $store->setConfig('paypal/credentials/client_id', 'pest-client');
    $store->setConfig('paypal/credentials/client_secret', 'pest-secret');
    $store->setConfig('payment/paypal_standard_checkout/active', '1');
    $store->setConfig('checkout/options/enable_agreements', '1');
    $agreement = Mage::getModel('checkout/agreement')->setData([
        'name' => 'Pest terms', 'content' => 'Terms', 'checkbox_text' => 'I agree', 'is_active' => 1, 'stores' => [0],
    ])->save();
    // The checkout helper keeps the list of required agreements for the request
    Mage::unregister('_helper/checkout');

    $this->quote->reserveOrderId()->save();
    ShippingCallbackTestClient::$approvedOrder = [
        'id' => $this->paypalOrderId,
        'status' => 'APPROVED',
        'payer' => ['email_address' => 'buyer@example.com', 'name' => ['given_name' => 'Jane', 'surname' => 'Doe']],
        'purchase_units' => [[
            'invoice_id' => $this->quote->getReservedOrderId(),
            'amount' => ['currency_code' => $this->quote->getBaseCurrencyCode(), 'value' => (string) $this->quote->getBaseGrandTotal()],
            'shipping' => [
                'name' => ['full_name' => 'Jane Doe'],
                'address' => ['address_line_1' => '10 Downing St', 'admin_area_2' => 'London', 'postal_code' => 'SW1A 2AA', 'country_code' => 'GB'],
            ],
        ]],
    ];
    $cache = new ReflectionProperty(Mage_Core_Model_Config::class, '_classNameCache');
    $cache->setValue(Mage::getConfig(), []);
    Mage::getConfig()->setNode('global/models/paypal/rewrite/api_client', ShippingCallbackTestClient::class);
    Mage::getSingleton('checkout/session')->setQuoteId((int) $this->quote->getId());

    try {
        $response = dispatchPaypalCheckoutAction('approveOrder', SymfonyRequest::create(
            '/paypal/checkout/approveOrder',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: Mage::helper('core')->jsonEncode([
                'paypal_order_id' => $this->paypalOrderId,
                'method' => Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT,
                'agreement_ids' => [],
                'form_key' => Mage::getSingleton('core/session')->getFormKey(),
            ]),
        ));
    } finally {
        Mage::getConfig()->setNode('global/models/paypal/rewrite/api_client', '');
        $cache->setValue(Mage::getConfig(), []);
        $store->setConfig('checkout/options/enable_agreements', '0');
        $agreement->delete();
        Mage::unregister('_helper/checkout');
    }

    $result = Mage::helper('core')->jsonDecode($response->getBody());
    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('Please agree to all the terms and conditions before placing the order.');
});

it('charges a saved payment with the current total, and only with the accepted terms and conditions', function () {
    $store = Mage::app()->getStore();
    $store->setConfig('paypal/credentials/client_id', 'pest-client');
    $store->setConfig('paypal/credentials/client_secret', 'pest-secret');
    $store->setConfig('payment/paypal_vault/active', '1');
    $store->setConfig('checkout/options/enable_agreements', '1');

    $quote = createPlaceableQuote(loadSimplePricedProduct());
    $customer = Mage::getModel('customer/customer')->setWebsiteId(1)->setGroupId(1)
        ->setFirstname('Vault')->setLastname('Owner')
        ->setEmail('vault-create-' . bin2hex(random_bytes(4)) . '@example.com');
    $customer->save();
    $token = Mage::getModel('paypal/vault_token')->setData([
        'customer_id' => (int) $customer->getId(),
        'paypal_token_id' => 'pest-token-' . bin2hex(random_bytes(8)),
        'payment_source_type' => 'card',
        'is_active' => 1,
    ])->save();
    $agreement = Mage::getModel('checkout/agreement')->setData([
        'name' => 'Pest terms', 'content' => 'Terms', 'checkbox_text' => 'I agree', 'is_active' => 1, 'stores' => [0],
    ])->save();
    Mage::unregister('_helper/checkout');

    // The saved total is old. The selection of the payment method collects the current one.
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->update(
        $resource->getTableName('sales/quote'),
        ['customer_id' => (int) $customer->getId(), 'grand_total' => 0.01, 'base_grand_total' => 0.01],
        ['entity_id = ?' => (int) $quote->getId()],
    );

    $cache = new ReflectionProperty(Mage_Core_Model_Config::class, '_classNameCache');
    $cache->setValue(Mage::getConfig(), []);
    Mage::getConfig()->setNode('global/models/paypal/rewrite/api_client', ShippingCallbackTestClient::class);
    Mage::getSingleton('checkout/session')->setQuoteId((int) $quote->getId());

    $createOrder = function (array $agreementIds) use ($token): array {
        ShippingCallbackTestClient::$orderRequest = [];
        $response = dispatchPaypalCheckoutAction('createOrder', SymfonyRequest::create(
            '/paypal/checkout/createOrder',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: Mage::helper('core')->jsonEncode([
                'method' => Maho_Paypal_Model_Config::METHOD_VAULT,
                'vault_token_id' => (int) $token->getId(),
                'agreement_ids' => $agreementIds,
                'form_key' => Mage::getSingleton('core/session')->getFormKey(),
            ]),
        ));
        return Mage::helper('core')->jsonDecode($response->getBody());
    };

    try {
        // The accepted request runs first, because each request saves the current total
        $accepted = $createOrder([(int) $agreement->getId()]);
        $sent = ShippingCallbackTestClient::$orderRequest;
        $currentTotal = round((float) Mage::getModel('sales/quote')->loadByIdWithoutStore($quote->getId())->getBaseGrandTotal(), 2);

        $refused = $createOrder([]);
        $sentAfterRefusal = ShippingCallbackTestClient::$orderRequest;
    } finally {
        Mage::getConfig()->setNode('global/models/paypal/rewrite/api_client', '');
        $cache->setValue(Mage::getConfig(), []);
        $store->setConfig('checkout/options/enable_agreements', '0');
        Mage::unregister('_helper/checkout');
        Mage::register('isSecureArea', true, true);
        $quote->delete();
        $token->delete();
        $agreement->delete();
        $customer->delete();
        Mage::unregister('isSecureArea');
    }

    expect($accepted['message'] ?? '')->toBe('')
        ->and($accepted['success'])->toBeTrue()
        ->and($currentTotal)->toBeGreaterThan(0.01)
        ->and((float) $sent['body']['purchase_units'][0]['amount']['value'])->toBe($currentTotal)
        ->and($refused['success'])->toBeFalse()
        ->and($refused['message'])->toContain('Please agree to all the terms and conditions before placing the order.')
        ->and($sentAfterRefusal)->toBe([]);
});

it('answers a callback that carries the token of the quote', function () {
    $token = shippingCallbackToken(Mage::helper('paypal')->getShippingCallbackUrl($this->quote));
    $response = shippingCallbackDispatch($this->paypalOrderId, ['token' => $token]);

    expect($response->getHttpResponseCode())->toBe(200);
    $result = Mage::helper('core')->jsonDecode($response->getBody());
    expect($result['id'])->toBe($this->paypalOrderId)
        ->and($result['purchase_units'][0]['shipping_options'])->not->toBeEmpty();
    $address = Mage::getModel('sales/quote')->load($this->quote->getId())->getShippingAddress();
    expect($address->getPostcode())->toBe('90001');
});

it('refuses a callback without the token, or with a wrong one, and leaves the quote unchanged', function (array $query) {
    $response = shippingCallbackDispatch($this->paypalOrderId, $query);

    expect($response->getHttpResponseCode())->toBe(422)
        ->and($response->getBody())->toBe('');
    $address = Mage::getModel('sales/quote')->load($this->quote->getId())->getShippingAddress();
    expect($address->getPostcode())->toBe('90210');
})->with([
    'no token' => [[]],
    'empty token' => [['token' => '']],
    'wrong token' => [['token' => str_repeat('0', 64)]],
    'token as an array' => [['token' => ['x']]],
]);

it('refuses the token of another quote', function () {
    $otherQuote = Mage::getModel('sales/quote')->setId((int) $this->quote->getId() + 1);

    $token = shippingCallbackToken(Mage::helper('paypal')->getShippingCallbackUrl($otherQuote));
    $response = shippingCallbackDispatch($this->paypalOrderId, ['token' => $token]);

    expect($response->getHttpResponseCode())->toBe(422);
});

it('refuses a token after the encryption key changes', function () {
    $helper = Mage::helper('paypal');
    $token = shippingCallbackToken($helper->getShippingCallbackUrl($this->quote));
    $key = Mage::getEncryptionKeyAsHex();

    try {
        Mage::getConfig()->setNode('global/crypt/key', Mage::generateEncryptionKeyAsHex());
        expect($helper->isValidShippingCallbackToken($this->quote, $token))->toBeFalse();
    } finally {
        Mage::getConfig()->setNode('global/crypt/key', $key);
    }

    expect($helper->isValidShippingCallbackToken($this->quote, $token))->toBeTrue();
});
