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
    'carriers/freeshipping/active',
    'carriers/freeshipping/free_shipping_subtotal',
    'carriers/flatrate/price',
    'checkout/options/enable_agreements',
];

afterEach(function () {
    $config = Mage::getModel('core/config');
    foreach (ONESTEP_AUTOSAVE_CONFIG as $path) {
        $config->deleteConfig($path);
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
function openOneStepCheckoutWithBilling(): object
{
    $page = visit(MahoServer::baseUrl() . salableProductUrl())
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
 * Click "Place Order" and return the saves that the page sent, with the shipping street, and the messages that it
 * showed. The order request gets a refusal from the test, so the cart stays. A save named $failing gets a 500.
 *
 * @return array{saves: list<string>, alerts: list<string>}
 */
function placeOneStepOrder(object $page, string $failing = ''): array
{
    return $page->script(sprintf(<<<'JS'
        (async () => {
            const originalFetch = window.fetch;
            const originalAlert = window.alert;
            const saves = [];
            const alerts = [];
            window.alert = (message) => alerts.push(String(message));
            window.fetch = async (url, options) => {
                const action = String(url).match(/onepage\/(\w+)/)?.[1];
                const street = options?.body instanceof FormData ? options.body.get('shipping[street][]') : null;
                saves.push(street ? `${action}: ${street}` : action);
                if (action === %s) {
                    return new Response('', { status: 500 });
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
        JS, json_encode($failing)));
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

    expect(placeOneStepOrder($page)['saves'])->toBe(['saveBilling', 'saveShipping: 2 Old Street', 'saveOrder']);

    // A click right after an edit does not wait for the auto-save
    $page->script(<<<'JS'
        (() => {
            const street = document.getElementById('shipping:street1');
            street.value = '3 New Street';
            street.dispatchEvent(new Event('change', { bubbles: true }));
        })()
        JS);

    expect(placeOneStepOrder($page)['saves'])->toBe(['saveBilling', 'saveShipping: 3 New Street', 'saveOrder']);
});

it('stops the order when an address save fails, and places it on the next click', function (string $failing, array $saves, string $message) {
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
]);

it('locks the address forms while the order is in progress', function () {
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    $page->script("document.getElementById('billing:use_for_shipping_no').click()");
    fillOneStepShipping($page, '2 Old Street');

    $page->script(<<<'JS'
        (() => {
            const originalFetch = window.fetch;
            window.canEditAddress = () => ['billing:street1', 'shipping:street1'].map((id) => {
                const field = document.getElementById(id);
                field.focus();
                return document.activeElement === field;
            });
            window.editsDuringSaves = [];
            window.fetch = (...args) => {
                window.editsDuringSaves.push(...window.canEditAddress());
                return originalFetch(...args);
            };
        })()
        JS);

    expect(placeOneStepOrder($page)['saves'])->toContain('saveOrder')
        ->and($page->script('window.editsDuringSaves'))->toBe([false, false, false, false])
        ->and($page->script('window.canEditAddress()'))->toBe([true, true]);
});

it('asks the customer to check a total that changed since the page showed it', function () {
    $page = openOneStepCheckoutWithBilling();
    settleOneStepSaves($page);
    $shownTotal = (float) $page->script("document.getElementById('checkout-review-total').value");

    saveOneStepAutoSaveConfig(['carriers/flatrate/price' => '12']);

    // A click places the order or gives a message. The page changes when it places the order.
    $page->script(<<<'JS'
        (async () => {
            window.alerts = [];
            window.alert = (message) => window.alerts.push(String(message));
            document.querySelector('.btn-checkout').click();
        })()
        JS);
    waitForScript($page, 'window.alerts.length === 1 && window.checkout.loadWaiting === false', 15);

    $newTotal = (float) $page->script("document.getElementById('checkout-review-total').value");
    expect($newTotal)->toBeGreaterThan($shownTotal)
        ->and($page->script('window.alerts[0]'))->toContain('The total of your order is now')
        ->and($page->script('window.alerts[0]'))->toContain(number_format($newTotal, 2))
        ->and($page->script("document.getElementById('checkout-shipping-method-load').textContent"))->toContain('12.00')
        ->and($page->script('window.review._onestepWrapped === true'))->toBeTrue();

    $page->script("document.querySelector('.btn-checkout').click()");
    $page->waitForText('Your order has been received');
});

it('keeps the accepted terms ticked when the review section loads again, until their text changes', function () {
    saveOneStepAutoSaveConfig(['checkout/options/enable_agreements' => '1']);
    $agreement = Mage::getModel('checkout/agreement')->setData([
        'name' => 'Terms',
        'content' => 'First text of the terms',
        'checkbox_text' => 'I accept the terms',
        'is_active' => 1,
        'is_html' => 0,
        'show_on_checkout' => 1,
        'stores' => [0],
    ])->save();
    $isTicked = "document.querySelector('.checkout-agreements input').checked";

    try {
        $page = openOneStepCheckoutWithBilling();
        settleOneStepSaves($page);
        $page->script("document.querySelector('.checkout-agreements input').click()");

        $page->script('window.checkout.loadReview()');
        settleOneStepSaves($page);
        expect($page->script($isTicked))->toBeTrue();

        saveOneStepAutoSaveConfig(['carriers/flatrate/price' => '12']);
        $page->script(<<<'JS'
            (() => {
                window.alerts = [];
                window.alert = (message) => window.alerts.push(String(message));
                document.querySelector('.btn-checkout').click();
            })()
            JS);
        waitForScript($page, 'window.alerts.length === 1 && window.checkout.loadWaiting === false', 15);
        expect($page->script('window.alerts[0]'))->toContain('The total of your order is now')
            ->and($page->script($isTicked))->toBeTrue();

        $agreement->setData('content', 'Second text of the terms')->save();
        $page->script('window.checkout.loadReview()');
        settleOneStepSaves($page);
        expect($page->script("document.querySelector('.checkout-agreements').textContent"))->toContain('Second text')
            ->and($page->script($isTicked))->toBeFalse();
    } finally {
        $agreement->delete();
    }
});
