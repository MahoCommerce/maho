// SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
// SPDX-License-Identifier: AFL-3.0
//
// Regression tests for #2208: "Place Order" must wait for a pending or
// in-flight shipping save, and must stop with a message when a save fails.
//
// Run with: node --test tests/Frontend/Unit/OneStepCheckoutSaveRaceTest.js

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

function makeCheckout({ mahoFetch, alerts }) {
    const elements = {
        'billing:use_for_shipping_no': makeElement({ checked: true }),
        'billing:use_for_shipping_yes': makeElement({ checked: false }),
        'shipping:country_id': makeElement({ value: 'US' }),
        'shipping:postcode': makeElement({ value: '10001' }),
        'shipping:city': makeElement({ value: 'New York' }),
        'shipping:region_id': makeElement({ value: '' }),
    };

    const sandbox = {
        console,
        setTimeout,
        clearTimeout,
        Promise,
        alert: (message) => alerts.push(message),
        document: {
            addEventListener() {},
            getElementById: (id) => elements[id] ?? null,
            querySelector: (selector) => {
                if (selector === 'input[name="shipping_method"]:checked') {
                    return makeElement({ checked: true });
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
            constructor() {}
            set() {}
            get() { return null; }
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
        isVirtual: false,
        isLoggedIn: false,
        messages: {
            agreementsError: 'agreements',
            selectMethodsError: 'select methods',
            selectShippingMethodError: 'select shipping method',
            selectPaymentMethodError: 'select payment method',
            noPaymentMethodsError: 'no payment methods',
            genericError: 'generic error',
            saveBillingError: 'Failed to save billing address. Please try again.',
            saveShippingError: 'Failed to save shipping address. Please try again.',
        },
    });
    checkout.billingForm = makeElement();
    checkout.shippingForm = makeElement();
    return { checkout, sandbox };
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

describe('one-step checkout save race (#2208)', () => {
    let alerts;
    let events;

    beforeEach(() => {
        alerts = [];
        events = [];
    });

    it('waits for a pending debounced shipping save before placing the order', async () => {
        const { checkout, sandbox } = makeCheckout({
            alerts,
            mahoFetch: async (url) => {
                events.push(`${url}:start`);
                if (url === 'saveShipping') {
                    await new Promise((resolve) => setTimeout(resolve, 30));
                    events.push('saveShipping:resolved');
                }
                return {};
            },
        });

        // Edit the shipping address: the save is debounced by 500 ms.
        checkout.debouncedSaveShipping();
        // Click "Place Order" immediately, before the debounce fires.
        placeOrder(checkout, sandbox, events);

        await waitFor(() => events.includes('originalSave'));
        assert.deepEqual(events, [
            'saveShipping:start',
            'saveShipping:resolved',
            'saveBilling:start',
            'originalSave',
        ]);
        assert.deepEqual(alerts, []);
    });

    it('stops with a message and places no order when the shipping save fails', async () => {
        const { checkout, sandbox } = makeCheckout({
            alerts,
            mahoFetch: async (url) => {
                events.push(`${url}:start`);
                if (url === 'saveShipping') {
                    throw new Error('Server returned status 500');
                }
                return {};
            },
        });

        checkout.debouncedSaveShipping();
        placeOrder(checkout, sandbox, events);

        await waitFor(() => alerts.length > 0);
        assert.ok(!events.includes('originalSave'), 'order must not be placed');
        assert.ok(!events.includes('saveBilling:start'), 'billing save must not run after a failed shipping save');
        assert.equal(alerts[0], 'Server returned status 500');
    });

    it('places the order when no save is pending', async () => {
        const { checkout, sandbox } = makeCheckout({
            alerts,
            mahoFetch: async (url) => {
                events.push(`${url}:start`);
                return {};
            },
        });

        placeOrder(checkout, sandbox, events);

        await waitFor(() => events.includes('originalSave'));
        assert.deepEqual(events, ['saveBilling:start', 'originalSave']);
        assert.deepEqual(alerts, []);
    });

    it('flush returns undefined when nothing is pending and runs a pending save once', async () => {
        const { checkout } = makeCheckout({
            alerts,
            mahoFetch: async (url) => {
                events.push(`${url}:start`);
                return {};
            },
        });

        assert.equal(checkout.debouncedSaveShipping.flush(), undefined);
        checkout.debouncedSaveShipping();
        const pending = checkout.debouncedSaveShipping.flush();
        assert.ok(pending instanceof Promise);
        await pending;
        assert.deepEqual(events, ['saveShipping:start']);
        assert.equal(checkout.debouncedSaveShipping.flush(), undefined);
    });

    it('queueRequest returns a promise that rejects on failure and keeps the queue alive', async () => {
        const { checkout } = makeCheckout({ alerts, mahoFetch: async () => ({}) });

        await assert.rejects(checkout.queueRequest(async () => { throw new Error('boom'); }), /boom/);
        let ran = false;
        await checkout.queueRequest(async () => { ran = true; });
        assert.equal(ran, true);
    });

    it('retries a shipping save that failed before the first click and places the order', async () => {
        let failOnce = true;
        const { checkout, sandbox } = makeCheckout({
            alerts,
            mahoFetch: async (url) => {
                events.push(`${url}:start`);
                if (url === 'saveShipping' && failOnce) {
                    failOnce = false;
                    throw new Error('Server returned status 500');
                }
                return {};
            },
        });

        // Autosave fails before any click. The rejection is recorded in
        // lastSaveError, so the setup only needs to let the queue settle.
        checkout.debouncedSaveShipping();
        await checkout.debouncedSaveShipping.flush().catch(() => {});
        assert.ok(checkout.lastSaveError, 'failure must be recorded');

        placeOrder(checkout, sandbox, events);

        await waitFor(() => events.includes('originalSave'));
        assert.deepEqual(events, [
            'saveShipping:start',
            'saveShipping:start',
            'saveBilling:start',
            'originalSave',
        ]);
        assert.deepEqual(alerts, []);
    });

    it('stops with a message when the retry after a failed save fails again', async () => {
        const { checkout, sandbox } = makeCheckout({
            alerts,
            mahoFetch: async (url) => {
                events.push(`${url}:start`);
                if (url === 'saveShipping') {
                    throw new Error('Server returned status 500');
                }
                return {};
            },
        });

        checkout.debouncedSaveShipping();
        await checkout.debouncedSaveShipping.flush().catch(() => {});

        placeOrder(checkout, sandbox, events);

        await waitFor(() => alerts.length > 0);
        assert.ok(!events.includes('originalSave'), 'order must not be placed');
        assert.ok(!events.includes('saveBilling:start'), 'billing save must not run');
        assert.equal(alerts[0], 'Server returned status 500');
    });

    it('waits for a shipping edit made while the first click waits on the queue', async () => {
        const { checkout, sandbox } = makeCheckout({
            alerts,
            mahoFetch: async (url) => {
                events.push(`${url}:start`);
                if (url === 'saveShipping') {
                    await new Promise((resolve) => setTimeout(resolve, 30));
                    events.push('saveShipping:resolved');
                }
                return {};
            },
        });

        // First click: the shipping save is in flight.
        checkout.debouncedSaveShipping();
        checkout.debouncedSaveShipping.flush();
        placeOrder(checkout, sandbox, events);

        // Edit the shipping address while the first chain waits.
        checkout.debouncedSaveShipping();

        await waitFor(() => events.includes('originalSave'));
        assert.deepEqual(events, [
            'saveShipping:start',
            'saveShipping:resolved',
            'saveShipping:start',
            'saveShipping:resolved',
            'saveBilling:start',
            'originalSave',
        ]);
        assert.deepEqual(alerts, []);
    });
});
