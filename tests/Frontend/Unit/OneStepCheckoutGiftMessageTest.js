// SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
// SPDX-License-Identifier: AFL-3.0
//
// Regression tests for #2207: fields in the shipping method additional block
// (such as the gift message) must be saved before the order is placed.
//
// Run with: node --test tests/Frontend/Unit/OneStepCheckoutGiftMessageTest.js

import { describe, it, beforeEach } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const SOURCE = readFileSync(new URL('../../../public/js/varien/onestepcheckout.js', import.meta.url), 'utf8');

function makeElement(overrides = {}) {
    return {
        checked: false,
        value: '',
        classList: { contains: () => false, add() {}, remove() {} },
        addEventListener() {},
        querySelector: () => null,
        querySelectorAll: () => [],
        style: {},
        ...overrides,
    };
}

function makeCheckout({ mahoFetch, isVirtual = false }) {
    const shippingMethodForm = makeElement({
        id: 'co-shipping-method-form',
        fields: {
            'shipping_method': 'flatrate_flatrate',
            'giftmessage[quote_1][type]': 'quote',
            'giftmessage[quote_1][from]': 'Alice',
            'giftmessage[quote_1][to]': 'Bob',
            'giftmessage[quote_1][message]': 'Happy birthday',
        },
    });

    const elements = {
        'co-billing-form': makeElement({ id: 'co-billing-form' }),
        'co-shipping-method-form': shippingMethodForm,
    };

    const sandbox = {
        console,
        setTimeout,
        clearTimeout,
        Promise,
        alert: (message) => sandbox.alerts.push(message),
        alerts: [],
        document: {
            addEventListener() {},
            getElementById: (id) => elements[id] ?? null,
            querySelector: (selector) => {
                if (selector === 'input[name="shipping_method"]:checked') {
                    return makeElement({ checked: true, value: 'flatrate_flatrate' });
                }
                return null;
            },
            querySelectorAll: (selector) => {
                if (selector === 'input[name="payment[method]"]') {
                    return [makeElement({ checked: true })];
                }
                return [];
            },
        },
        Validation: class {
            validate() { return true; }
        },
        FormData: class {
            constructor(form) {
                this.form = form;
            }
        },
        mahoFetch,
    };
    sandbox.window = sandbox;
    sandbox.globalThis = sandbox;
    vm.createContext(sandbox);
    vm.runInContext(SOURCE, sandbox);

    const checkout = new sandbox.window.OneStepCheckout({
        progress: 'progress',
        review: 'review',
        saveBilling: 'saveBilling',
        saveShipping: 'saveShipping',
        saveShippingMethod: 'saveShippingMethod',
        savePayment: 'savePayment',
        saveOrder: 'saveOrder',
        successUrl: 'success',
        failure: 'failure',
        estimateBilling: 'estimateBilling',
        applyCoupon: 'applyCoupon',
        formKey: 'key',
        isVirtual,
        isLoggedIn: false,
        messages: {
            agreementsError: 'agreements',
            selectMethodsError: 'select methods',
            selectShippingMethodError: 'select shipping method',
            selectPaymentMethodError: 'select payment method',
            noPaymentMethodsError: 'no payment methods',
            genericError: 'An error occurred while placing your order. Please try again.',
            saveBillingError: 'Failed to save billing address. Please try again.',
        },
    });
    checkout.billingForm = elements['co-billing-form'];
    checkout.shippingMethodForm = shippingMethodForm;
    return { checkout, sandbox, shippingMethodForm };
}

/** Simulate clicking "Place Order": wrap the global review and call its save. */
function placeOrder(checkout, sandbox, events) {
    sandbox.review = { save: () => { events.push('originalSave'); } };
    checkout.wrapReviewSave();
    sandbox.review.save();
}

async function waitFor(predicate, timeoutMs = 2000) {
    const deadline = Date.now() + timeoutMs;
    while (!predicate()) {
        if (Date.now() > deadline) {
            throw new Error('Timed out waiting for condition');
        }
        await new Promise((resolve) => setTimeout(resolve, 5));
    }
}

describe('one-step checkout gift message (#2207)', () => {
    let events;
    let posts;

    beforeEach(() => {
        events = [];
        posts = [];
    });

    it('saves the shipping method form with the gift message before placing the order', async () => {
        const { checkout, sandbox } = makeCheckout({
            mahoFetch: async (url, options) => {
                events.push(url);
                posts.push({ url, form: options?.body?.form });
                return { success: true };
            },
        });

        placeOrder(checkout, sandbox, events);

        await waitFor(() => events.includes('originalSave'));
        assert.deepEqual(events, ['saveBilling', 'saveShippingMethod', 'originalSave']);

        const shippingMethodPost = posts.find((post) => post.url === 'saveShippingMethod');
        assert.ok(shippingMethodPost, 'shipping method form must be saved');
        assert.equal(shippingMethodPost.form.id, 'co-shipping-method-form');
        assert.equal(shippingMethodPost.form.fields['giftmessage[quote_1][message]'], 'Happy birthday');
        assert.equal(shippingMethodPost.form.fields['giftmessage[quote_1][from]'], 'Alice');
        assert.equal(shippingMethodPost.form.fields['giftmessage[quote_1][to]'], 'Bob');
        assert.deepEqual(sandbox.alerts, []);
    });

    it('does not save the shipping method form for virtual orders', async () => {
        const { checkout, sandbox } = makeCheckout({
            isVirtual: true,
            mahoFetch: async (url) => {
                events.push(url);
                return { success: true };
            },
        });

        placeOrder(checkout, sandbox, events);

        await waitFor(() => events.includes('originalSave'));
        assert.deepEqual(events, ['saveBilling', 'originalSave']);
        assert.deepEqual(sandbox.alerts, []);
    });

    it('stops the order when the shipping method save fails', async () => {
        const { checkout, sandbox } = makeCheckout({
            mahoFetch: async (url) => {
                events.push(url);
                if (url === 'saveShippingMethod') {
                    return { error: true, message: 'Invalid shipping method' };
                }
                return { success: true };
            },
        });

        placeOrder(checkout, sandbox, events);

        await waitFor(() => sandbox.alerts.length > 0);
        assert.ok(!events.includes('originalSave'), 'order must not be placed');
        assert.deepEqual(events, ['saveBilling', 'saveShippingMethod']);
        assert.equal(sandbox.alerts[0], 'Invalid shipping method');
    });

    it('resolves without saving when no shipping method is selected', async () => {
        const { checkout, sandbox } = makeCheckout({
            mahoFetch: async (url) => {
                events.push(url);
                return { success: true };
            },
        });
        sandbox.document.querySelector = () => null;

        await checkout.saveShippingMethodBeforeOrder();
        assert.deepEqual(events, []);
    });
});
