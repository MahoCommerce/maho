<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\Browser\MahoServer;
use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

const ONESTEP_AUTOSAVE_CONFIG = [
    'payment/banktransfer/active',
    'payment/banktransfer/allowspecific',
    'payment/banktransfer/specificcountry',
    'payment/checkmo/active',
    'payment/checkmo/allowspecific',
    'payment/checkmo/specificcountry',
    'payment/paypal_standard_checkout/active',
    'payment/paypal_advanced_checkout/active',
    'payment/paypal_vault/active',
    'carriers/freeshipping/active',
    'carriers/freeshipping/free_shipping_subtotal',
    'carriers/flatrate/active',
    'carriers/flatrate/price',
    'sales/gift_options/allow_order',
];

beforeEach(function () {
    $resource = Mage::getSingleton('core/resource');
    $adapter = $resource->getConnection('core_read');
    $this->savedConfig = $adapter->fetchPairs($adapter->select()
        ->from($resource->getTableName('core/config_data'), ['path', 'value'])
        ->where('scope = ?', 'default')
        ->where('path IN (?)', ONESTEP_AUTOSAVE_CONFIG));

    // On a store with PayPal credentials, the page shows several payment methods and selects none
    saveOneStepAutoSaveConfig([
        'payment/paypal_standard_checkout/active' => '0',
        'payment/paypal_advanced_checkout/active' => '0',
    ]);
});

afterEach(function () {
    $config = Mage::getModel('core/config');
    foreach (ONESTEP_AUTOSAVE_CONFIG as $path) {
        if (isset($this->savedConfig[$path])) {
            $config->saveConfig($path, $this->savedConfig[$path]);
        } else {
            $config->deleteConfig($path);
        }
    }
    Mage::app()->getStore()->resetConfig();
    Mage::app()->cleanCache();
});

/** @param array<string, string> $values */
function saveOneStepAutoSaveConfig(array $values): void
{
    $config = Mage::getModel('core/config');
    foreach ($values as $path => $value) {
        $config->saveConfig($path, $value);
    }
    Mage::app()->getStore()->resetConfig();
    Mage::app()->cleanCache();
}

/** Open the one-step checkout with one product in the cart and the billing address filled. */
function openOneStepCheckoutWithBilling(?string $productUrl = null): object
{
    $page = visit(MahoServer::baseUrl() . ($productUrl ?? salableProductUrl()))
        ->click('Add to Cart')
        ->waitForText('Cart Subtotal')
        ->navigate(MahoServer::baseUrl() . '/checkout/onepage');

    return fillCheckoutBilling(waitForPageLoad($page, '#co-billing-form'), 'Test');
}

/** Wait for the radio that $selector names, click it, and return the number of requests whose URL holds $action. */
function countOneStepSaves(object $page, string $selector, string $action): int
{
    waitForScript($page, sprintf('document.querySelector(%s) !== null', json_encode($selector)), 15);

    return $page->script(sprintf(<<<'JS'
        (async () => {
            await window.checkout.requestQueue;
            const original = window.fetch;
            let saves = 0;
            window.fetch = (url, options) => {
                if (String(url).includes(%s)) saves++;
                return original(url, options);
            };
            try {
                document.querySelector(%s).click();
                await window.checkout.requestQueue;
            } finally {
                window.fetch = original;
            }
            return saves;
        })()
        JS, json_encode($action), json_encode($selector)));
}

/** Fill the separate shipping address and wait until the page saved it. */
function fillOneStepShipping(object $page, string $street): void
{
    $page->script(sprintf(<<<'JS'
        (async () => {
            const fields = { firstname: 'Test', lastname: 'Buyer', country_id: 'US', region_id: '12',
                postcode: '95014', city: 'Cupertino', street1: %s, telephone: '5551234567' };
            for (const [name, value] of Object.entries(fields)) {
                const field = document.getElementById(`shipping:${name}`);
                field.value = value;
                field.dispatchEvent(new Event('change', { bubbles: true }));
            }
        })()
        JS, json_encode($street)));
    settleOneStepSaves($page);
}

/** Wait until the auto-saves, and the saves that they start, are done. */
function settleOneStepSaves(object $page): void
{
    $page->script(<<<'JS'
        (async () => {
            for (let i = 0; i < 4; i++) {
                await new Promise((resolve) => setTimeout(resolve, 600));
                await window.checkout.requestQueue;
            }
        })()
        JS);
}

/**
 * Click "Place Order" and return the saves that the page sent before its first message, with the shipping street, and
 * the messages. The order request gets a refusal from the test, so the cart stays. A save named $failing gets $answer,
 * or a 500 without one.
 *
 * @param array<string, mixed>|null $answer
 * @return array{saves: list<string>, alerts: list<string>}
 */
function placeOneStepOrder(object $page, string $failing = '', ?array $answer = null): array
{
    return $page->script(sprintf(<<<'JS'
        (async () => {
            const originalFetch = window.fetch;
            const originalAlert = window.alert;
            const saves = [];
            const alerts = [];
            const answer = %s;
            window.alert = (message) => alerts.push(String(message));
            window.fetch = async (url, options) => {
                const action = String(url).match(/onepage\/(\w+)/)?.[1];
                const street = options?.body instanceof FormData ? options.body.get('shipping[street][]') : null;
                if (alerts.length === 0) {
                    saves.push(street ? `${action}: ${street}` : action);
                }
                if (action === %s) {
                    return answer
                        ? new Response(JSON.stringify(answer), { headers: { 'Content-Type': 'application/json' } })
                        : new Response('', { status: 500 });
                }
                if (action === 'saveOrder') {
                    return new Response(JSON.stringify({ success: false, error: true, error_messages: 'Refused by the test' }),
                        { headers: { 'Content-Type': 'application/json' } });
                }
                return originalFetch(url, options);
            };
            try {
                document.querySelector('.btn-checkout').click();
                for (let i = 0; i < 100 && alerts.length === 0; i++) {
                    await new Promise((resolve) => setTimeout(resolve, 100));
                }
            } finally {
                window.fetch = originalFetch;
                window.alert = originalAlert;
            }
            return { saves, alerts };
        })()
        JS, json_encode($answer), json_encode($failing)));
}

it('saves the payment method once per click after the payment section reloads', function () {
    saveOneStepAutoSaveConfig(['payment/banktransfer/active' => '1']);

    $page = openOneStepCheckoutWithBilling();

    expect(countOneStepSaves($page, '#checkout-payment-method-load input[name="payment[method]"]:not(:checked)', 'savePayment'))
        ->toBe(1);
});

it('saves the shipping method once per click after the shipping section reloads', function () {
    saveOneStepAutoSaveConfig([
        'carriers/freeshipping/active' => '1',
        'carriers/freeshipping/free_shipping_subtotal' => '0',
    ]);

    $page = openOneStepCheckoutWithBilling();

    expect(countOneStepSaves($page, '#checkout-shipping-method-load input[value="freeshipping_freeshipping"]', 'saveShippingMethod'))
        ->toBe(1);
});

it('places the order with the shipping address that the form shows', function () {
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    $page->script("document.getElementById('billing:use_for_shipping_no').click()");
    fillOneStepShipping($page, '2 Old Street');

    // The server copies the billing address, and the way back changes no field of the shipping form
    $page->script("document.getElementById('billing:use_for_shipping_yes').click()");
    settleOneStepSaves($page);
    $page->script("document.getElementById('billing:use_for_shipping_no').click()");
    settleOneStepSaves($page);

    expect(placeOneStepOrder($page)['saves'])->toBe(['saveBilling', 'saveShipping: 2 Old Street', 'saveShippingMethod', 'saveOrder']);

    // A click right after an edit does not wait for the auto-save
    $page->script(<<<'JS'
        (() => {
            const street = document.getElementById('shipping:street1');
            street.value = '3 New Street';
            street.dispatchEvent(new Event('change', { bubbles: true }));
        })()
        JS);

    expect(placeOneStepOrder($page)['saves'])->toBe(['saveBilling', 'saveShipping: 3 New Street', 'saveShippingMethod', 'saveOrder']);
});

it('saves a gift message that the customer types after the save of the shipping method', function () {
    saveOneStepAutoSaveConfig(['sales/gift_options/allow_order' => '1']);
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);

    $page->script(<<<'JS'
        document.getElementById('allow_gift_messages').click();
        document.getElementById('allow_gift_messages_for_order').click();
        for (const [name, value] of Object.entries({ from: 'Alice', to: 'Bob', message: 'Happy birthday' })) {
            const field = document.getElementById(`gift-message-whole-${name}`);
            field.value = value;
            field.dispatchEvent(new Event('change', { bubbles: true }));
        }
        JS);
    settleOneStepSaves($page);

    // A message without a sender shows an error, and the order does not start
    expect($page->script(<<<'JS'
        (() => {
            const from = document.getElementById('gift-message-whole-from');
            from.value = '';
            document.querySelector('.btn-checkout').click();
            return [window.checkout.loadWaiting, from.classList.contains('validation-failed')];
        })()
        JS))->toBe([false, true]);

    $page->script("document.getElementById('gift-message-whole-from').value = 'Alice'");
    $order = placeOneStepOrder($page);

    $quote = Mage::getModel('sales/quote')->getCollection()->setOrder('entity_id', 'DESC')->setPageSize(1)->getFirstItem();
    $message = Mage::getModel('giftmessage/message')->load((int) $quote->getGiftMessageId());
    expect($order['alerts'])->toBe(['Refused by the test'])
        ->and([$message->getSender(), $message->getRecipient(), $message->getMessage()])->toBe(['Alice', 'Bob', 'Happy birthday']);
});

it('stops the order when a save fails, and places it on the next click', function (string $failing, array $saves, string $message) {
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    if ($failing === 'saveShipping') {
        $page->script("document.getElementById('billing:use_for_shipping_no').click()");
        fillOneStepShipping($page, '2 Old Street');
    }

    expect(placeOneStepOrder($page, $failing))->toBe(['saves' => $saves, 'alerts' => [$message]])
        ->and(placeOneStepOrder($page)['saves'])->toContain('saveOrder');
})->with([
    'billing' => ['saveBilling', ['saveBilling'], 'Failed to save billing address. Please try again.'],
    'shipping' => ['saveShipping', ['saveBilling', 'saveShipping: 2 Old Street'], 'Failed to save shipping address. Please try again.'],
    'shipping method' => ['saveShippingMethod', ['saveBilling', 'saveShippingMethod'], 'An error occurred while placing your order. Please try again.'],
]);

it('shows each reason when the server refuses an address', function () {
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);

    expect(placeOneStepOrder($page, 'saveBilling', ['error' => 1, 'message' => ['First reason.', 'Second reason.']]))
        ->toBe(['saves' => ['saveBilling'], 'alerts' => ["First reason.\nSecond reason."]]);
});

it('stops the order when the selected shipping method has no rate for the saved address', function () {
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    saveOneStepAutoSaveConfig([
        'carriers/flatrate/active' => '0',
        'carriers/freeshipping/active' => '1',
        'carriers/freeshipping/free_shipping_subtotal' => '0',
    ]);

    expect(placeOneStepOrder($page))
        ->toBe(['saves' => ['saveBilling'], 'alerts' => ['Please select a shipping method.']]);

    // The page selects the only method that is left, and saves it
    settleOneStepSaves($page);
    expect(placeOneStepOrder($page)['saves'])->toContain('saveOrder');
});

it('stops the order when the save of the selected shipping method failed', function () {
    saveOneStepAutoSaveConfig(['carriers/freeshipping/active' => '1', 'carriers/freeshipping/free_shipping_subtotal' => '0']);
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    $page->script("document.querySelector('input[value=\"flatrate_flatrate\"]').click()");
    settleOneStepSaves($page);

    // The page shows free shipping, and the cart keeps flat rate
    $page->script(<<<'JS'
        (async () => {
            const originalFetch = window.fetch;
            window.fetch = async () => new Response('', { status: 500 });
            document.querySelector('input[value="freeshipping_freeshipping"]').click();
            await window.checkout.requestQueue;
            window.fetch = originalFetch;
        })()
        JS);

    expect(placeOneStepOrder($page))
        ->toBe(['saves' => ['saveBilling'], 'alerts' => ['Please select a shipping method.']]);
});

it('shows the payment methods of the new address when the server refuses an order right after an edit', function () {
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    saveOneStepAutoSaveConfig(['payment/checkmo/active' => '0', 'payment/banktransfer/active' => '1']);

    $page->script(<<<'JS'
        (() => {
            window.alerts = [];
            window.alert = (message) => window.alerts.push(String(message));
            const street = document.getElementById('billing:street1');
            street.value = '3 New Street';
            street.dispatchEvent(new Event('change', { bubbles: true }));
            document.querySelector('.btn-checkout').click();
        })()
        JS);

    waitForScript($page, "document.querySelector('#checkout-payment-method-load input[value=\"banktransfer\"]') !== null", 15);
    expect($page->script('window.alerts'))->toHaveCount(1);
});

it('loads the total and the payment methods of a virtual cart again after an edit of the billing address', function () {
    saveOneStepAutoSaveConfig([
        'payment/checkmo/allowspecific' => '1',
        'payment/checkmo/specificcountry' => 'US',
        'payment/banktransfer/active' => '1',
        'payment/banktransfer/allowspecific' => '1',
        'payment/banktransfer/specificcountry' => 'GB',
    ]);
    $simple = loadSimplePricedProduct();
    $product = Mage::getModel('catalog/product')->setStoreId(0)
        ->setAttributeSetId($simple->getAttributeSetId())
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_VIRTUAL)
        ->setSku('onestep-virtual-' . uniqid())->setName('One-step virtual')->setPrice(10)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setTaxClassId(0)->setWebsiteIds([1])
        ->setStockData(['use_config_manage_stock' => 0, 'manage_stock' => 0, 'is_in_stock' => 1, 'qty' => 10])
        ->save();
    $edit = <<<'JS'
        ((fields) => {
            const originalFetch = window.originalFetch ??= window.fetch;
            window.actions = [];
            window.fetch = (url, options) => {
                window.actions.push(String(url).match(/onepage\/(\w+)/)?.[1]);
                return originalFetch(url, options);
            };
            for (const [name, value] of Object.entries(fields)) {
                const field = document.getElementById(`billing:${name}`);
                field.value = value;
                field.dispatchEvent(new Event('change', { bubbles: true }));
            }
        })(%s)
        JS;
    $methods = "[...document.querySelectorAll('input[name=\"payment[method]\"]')].map((input) => input.value)";

    try {
        $page = openOneStepCheckoutWithBilling('/catalog/product/view/id/' . (int) $product->getId() . '/');
        settleOneStepSaves($page);
        expect($page->script($methods))->toBe(['checkmo']);

        // The same methods stay on the page, with the card data that the customer typed
        $page->script("document.getElementById('p_method_checkmo').dataset.typed = '1'");
        $page->script(sprintf($edit, json_encode(['street1' => '3 New Street'])));
        settleOneStepSaves($page);
        expect($page->script('window.actions'))->toBe(['estimateBilling', 'review'])
            ->and($page->script("document.getElementById('p_method_checkmo').dataset.typed"))->toBe('1');

        $page->script(sprintf($edit, json_encode(['country_id' => 'GB', 'postcode' => 'SW1A 2AA', 'city' => 'London'])));
        settleOneStepSaves($page);
        expect($page->script($methods))->toBe(['banktransfer']);
    } finally {
        Mage::register('isSecureArea', true, true);
        $product->delete();
        Mage::unregister('isSecureArea');
    }
});

it('saves the addresses before a PayPal card payment', function () {
    saveOneStepAutoSaveConfig(['payment/paypal_advanced_checkout/active' => '1']);
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);

    // A card form that needs no PayPal account
    $page->script(<<<'JS'
        (() => {
            const id = 'payment_form_paypal_advanced_checkout';
            const form = document.getElementById(id) ?? document.body.appendChild(Object.assign(document.createElement('div'), { id }));
            form._paypalAdvanced = { submitCard: async () => { window.alert('Card submitted'); return false; } };
            document.getElementById('p_method_checkmo').checked = true;
            payment.currentMethod = 'paypal_advanced_checkout';
        })()
        JS);

    expect(placeOneStepOrder($page))->toBe(['saves' => ['saveBilling', 'saveShippingMethod'], 'alerts' => ['Card submitted']])
        ->and($page->script('window.checkout.loadWaiting'))->toBeFalse();
});

it('saves the addresses before the payment with the PayPal button', function (array $billing, array $shipping, array $expected) {
    saveOneStepAutoSaveConfig(['payment/paypal_standard_checkout/active' => '1']);
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    // The browser reports the last typed field when it loses the focus
    $page->script("document.activeElement.blur(); document.getElementById('billing:use_for_shipping_no').click()");
    fillOneStepShipping($page, '2 Old Street');

    // A PayPal library that opens no window, and a server that refuses the PayPal order
    $sent = $page->script(sprintf(<<<'JS'
        (async () => {
            const originalFetch = window.fetch;
            const sent = [];
            window.fetch = async (url, options) => {
                const action = String(url).match(/(?:onepage|paypal\/checkout)\/(\w+)/)?.[1];
                const street = options?.body instanceof FormData ? options.body.get('shipping[street][]') : null;
                sent.push(street ? `${action}: ${street}` : action);
                return action === 'createOrder'
                    ? new Response(JSON.stringify({ success: false, message: 'Refused reason' }), { headers: { 'Content-Type': 'application/json' } })
                    : originalFetch(url, options);
            };
            document.body.insertAdjacentHTML('beforeend',
                '<div id="paypal-test"></div><div id="paypal-test-button"><paypal-button hidden></paypal-button></div>');
            const form = document.getElementById('paypal-test');
            Object.assign(form.dataset, { createOrderUrl: `${location.origin}/paypal/checkout/createOrder`, containerId: 'paypal-test-button' });
            await new MahoPaypalStandardCheckout(form)._renderButton({
                findEligibleMethods: async () => ({ isEligible: () => true }),
                createPayPalOneTimePaymentSession: () => ({ start: async (options, order) => { await order; } }),
            });
            for (const [prefix, fields] of Object.entries({ billing: %s, shipping: %s })) {
                for (const [name, value] of Object.entries(fields)) {
                    document.getElementById(`${prefix}:${name}`).value = value;
                }
            }
            document.querySelector('#paypal-test-button paypal-button').click();
            for (let i = 0; i < 40 && !form.querySelector('.paypal-standard-errors'); i++) {
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
            return sent;
        })()
        JS, json_encode((object) $billing), json_encode((object) $shipping)));

    expect($sent)->toBe($expected)
        ->and($page->script('window.checkout.loadWaiting'))->toBeFalse();
})->with([
    'a changed street' => [[], ['street1' => '3 New Street'], ['saveBilling', 'saveShipping: 3 New Street', 'saveShippingMethod', 'createOrder']],
    'a missing last name' => [[], ['lastname' => ''], []],
    // PayPal gives the name and the address
    'no billing name' => [['firstname' => ''], [], ['saveShippingMethod', 'createOrder']],
    'a billing name without an address' => [['street1' => '', 'city' => '', 'postcode' => ''], [], ['saveShippingMethod', 'createOrder']],
]);

it('asks for the terms and conditions before a PayPal card payment', function () {
    saveOneStepAutoSaveConfig(['payment/paypal_advanced_checkout/active' => '1']);
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);

    // The step-by-step checkout calls this save() with no check of its own
    $result = $page->script(<<<'JS'
        (async () => {
            const alerts = [];
            const submitted = [];
            window.alert = (message) => alerts.push(String(message));
            document.body.insertAdjacentHTML('beforeend',
                '<ol class="checkout-agreements"><li><input type="checkbox" name="agreement[7]"></li></ol>');
            const id = 'payment_form_paypal_advanced_checkout';
            const form = document.getElementById(id) ?? document.body.appendChild(Object.assign(document.createElement('div'), { id }));
            form._paypalAdvanced = { async submitCard() { submitted.push(this.agreementIds); return false; } };
            payment.currentMethod = 'paypal_advanced_checkout';

            await Review.prototype.save.call(review);
            document.querySelector('input[name="agreement[7]"]').checked = true;
            await Review.prototype.save.call(review);
            return { alerts, submitted };
        })()
        JS);

    expect($result)->toBe([
        'alerts' => ['Please agree to all the terms and conditions before placing the order.'],
        'submitted' => [[7]],
    ]);
});

it('sends the shown total with a PayPal payment, and shows the reason of a refusal', function (string $method, string $property, string $class) {
    saveOneStepAutoSaveConfig(["payment/{$method}/active" => '1']);
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    $shownTotal = $page->script("document.getElementById('checkout-review-total').value");

    // A payment form that needs no PayPal account, and a server that refuses its order
    $page->script(sprintf(<<<'JS'
        (() => {
            const id = 'payment_form_%1$s';
            const form = document.getElementById(id) ?? document.body.appendChild(Object.assign(document.createElement('div'), { id }));
            Object.assign(form.dataset, { createOrderUrl: `${location.origin}/paypal/checkout/createOrder`, methodCode: '%1$s' });
            form.insertAdjacentHTML('beforeend', '<select id="paypal_vault_token"><option value="1">Card</option></select>');
            form.%2$s = new %3$s(form);
            // The card form sends nothing without a card session
            form.%2$s._cardSession = {};

            const originalFetch = window.fetch;
            window.sentTotal = null;
            window.fetch = async (url, options) => {
                if (!String(url).includes('/paypal/checkout/createOrder')) return originalFetch(url, options);
                window.sentTotal = JSON.parse(options.body).shown_total ?? null;
                return new Response(JSON.stringify({ success: false, message: 'Refused reason' }),
                    { headers: { 'Content-Type': 'application/json' } });
            };
            document.getElementById('p_method_checkmo').checked = true;
            payment.currentMethod = '%1$s';
        })()
        JS, $method, $property, $class));

    expect(placeOneStepOrder($page)['alerts'])->toBe(['Refused reason'])
        ->and($page->script('window.sentTotal'))->toBe($shownTotal)
        ->and($page->script('window.checkout.loadWaiting'))->toBeFalse();
})->with([
    'card' => ['paypal_advanced_checkout', '_paypalAdvanced', 'MahoPaypalAdvancedCheckout'],
    'saved payment' => ['paypal_vault', '_paypalVault', 'MahoPaypalVaultCheckout'],
]);

it('sends the accepted terms and conditions with a PayPal payment', function (string $method, string $property, string $class, array $expected) {
    saveOneStepAutoSaveConfig(["payment/{$method}/active" => '1']);
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);

    // The server creates the PayPal order and refuses the approval, so the page stays
    $sent = $page->script(sprintf(<<<'JS'
        (async () => {
            window.alert = () => {};
            document.body.insertAdjacentHTML('beforeend',
                '<ol class="checkout-agreements"><li><input type="checkbox" name="agreement[7]" checked></li></ol>');
            const id = 'payment_form_%1$s';
            const form = document.getElementById(id) ?? document.body.appendChild(Object.assign(document.createElement('div'), { id }));
            Object.assign(form.dataset, {
                createOrderUrl: `${location.origin}/paypal/checkout/createOrder`,
                approveOrderUrl: `${location.origin}/paypal/checkout/approveOrder`,
                methodCode: '%1$s',
            });
            form.insertAdjacentHTML('beforeend', '<select id="paypal_vault_token"><option value="1">Card</option></select>');
            form.%2$s = new %3$s(form);
            form.%2$s._cardSession = { submit: async () => ({ state: 'succeeded' }) };

            const originalFetch = window.fetch;
            const sent = [];
            window.fetch = async (url, options) => {
                const action = String(url).match(/paypal\/checkout\/(createOrder|approveOrder)/)?.[1];
                if (!action) return originalFetch(url, options);
                sent.push([action, JSON.parse(options.body).agreement_ids ?? null]);
                return new Response(JSON.stringify(action === 'createOrder'
                    ? { success: true, paypal_order_id: 'PEST1' }
                    : { success: false, message: 'Refused reason' }), { headers: { 'Content-Type': 'application/json' } });
            };
            payment.currentMethod = '%1$s';
            await Review.prototype.save.call(review);
            return sent;
        })()
        JS, $method, $property, $class));

    expect($sent)->toBe($expected);
})->with([
    'card' => ['paypal_advanced_checkout', '_paypalAdvanced', 'MahoPaypalAdvancedCheckout', [['createOrder', null], ['approveOrder', [7]]]],
    // PayPal takes the money of a saved payment in createOrder
    'saved payment' => ['paypal_vault', '_paypalVault', 'MahoPaypalVaultCheckout', [['createOrder', [7]], ['approveOrder', [7]]]],
]);

it('locks the addresses and the shipping method while the order is in progress', function () {
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    $page->script("document.getElementById('billing:use_for_shipping_no').click()");
    fillOneStepShipping($page, '2 Old Street');

    $page->script(<<<'JS'
        (() => {
            const originalFetch = window.fetch;
            window.canEdit = () => [...['billing:street1', 'shipping:street1'].map((id) => {
                const field = document.getElementById(id);
                field.focus();
                return document.activeElement === field;
            }), !document.getElementById('co-shipping-method-form').inert];
            window.editsDuringSaves = [];
            window.fetch = (...args) => {
                window.editsDuringSaves.push(...window.canEdit());
                return originalFetch(...args);
            };
        })()
        JS);

    expect(placeOneStepOrder($page)['saves'])->toContain('saveOrder');

    // No auto-save follows the order
    settleOneStepSaves($page);
    expect($page->script('window.editsDuringSaves'))->toBe(array_fill(0, 9, false))
        ->and($page->script('window.canEdit()'))->toBe([true, true, true]);
});

it('asks the customer to check a total that changed since the page showed it', function (string $beforeClick) {
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    $shownTotal = (float) $page->script("document.getElementById('checkout-review-total').value");

    saveOneStepAutoSaveConfig(['carriers/flatrate/price' => '12']);

    // A click places the order or gives a message. The page changes when it places the order.
    $page->script(sprintf(<<<'JS'
        (async () => {
            window.alerts = [];
            window.alert = (message) => window.alerts.push(String(message));
            %s
            document.querySelector('.btn-checkout').click();
        })()
        JS, $beforeClick));
    waitForScript($page, 'window.alerts.length === 1 && window.checkout.loadWaiting === false', 15);

    $newTotal = (float) $page->script("document.getElementById('checkout-review-total').value");
    expect($newTotal)->toBeGreaterThan($shownTotal)
        ->and($page->script('window.alerts[0]'))->toContain('The total of your order is now')
        ->and($page->script('window.alerts[0]'))->toContain(number_format($newTotal, 2))
        ->and($page->script("document.getElementById('checkout-shipping-method-load').textContent"))->toContain('12.00')
        ->and($page->script('window.review._onestepWrapped === true'))->toBeTrue();

    $page->script("document.querySelector('.btn-checkout').click()");
    $page->waitForText('Your order has been received');
})->with([
    'no review loads after the click' => [''],
    'a review with the new total loads after the click' => ['window.checkout.saveBilling(); window.checkout.loadReview();'],
]);
