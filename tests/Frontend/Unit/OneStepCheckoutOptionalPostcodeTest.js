// SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
// SPDX-License-Identifier: AFL-3.0

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const scriptPath = new URL('../../../public/js/varien/onestepcheckout.js', import.meta.url);

function createElement({ value = '', checked = false, classes = [] } = {}) {
    const classNames = new Set(classes);
    return {
        value,
        checked,
        classList: {
            contains: (name) => classNames.has(name),
            add: (...names) => names.forEach((name) => classNames.add(name)),
            remove: (...names) => names.forEach((name) => classNames.delete(name)),
        },
        addEventListener() {},
        style: {},
        children: [],
    };
}

function loadCheckout(elements) {
    const fetchCalls = [];
    const sandbox = {
        console,
        setTimeout,
        clearTimeout,
        document: {
            addEventListener() {},
            getElementById: (id) => elements.get(id) ?? null,
            querySelector: () => null,
            querySelectorAll: () => [],
            createElement: () => createElement(),
        },
        FormData: class {
            constructor(form) {
                this.form = form;
            }
        },
        mahoFetch: (url, options) => {
            fetchCalls.push({ url, options });
            return Promise.resolve({ success: false });
        },
    };
    sandbox.window = sandbox;
    vm.runInNewContext(readFileSync(scriptPath, 'utf8'), sandbox);

    const checkout = new sandbox.OneStepCheckout({
        progress: '/progress',
        review: '/review',
        saveBilling: '/saveBilling',
        saveShipping: '/saveShipping',
        saveShippingMethod: '/saveShippingMethod',
        savePayment: '/savePayment',
        saveOrder: '/saveOrder',
        successUrl: '/success',
        failure: '/failure',
        estimateBilling: '/estimateBilling',
        applyCoupon: '/applyCoupon',
        formKey: 'form-key',
        isVirtual: false,
        isLoggedIn: false,
        messages: {},
    });
    checkout.billingForm = {};

    return { checkout, fetchCalls };
}

function addressElements({ postcode = '', postcodeClasses = [], regionSelect = null, regionText = null } = {}) {
    return new Map([
        ['billing:country_id', createElement({ value: 'VN' })],
        ['billing:postcode', createElement({ value: postcode, classes: postcodeClasses })],
        ['billing:city', createElement({ value: 'Ho Chi Minh City' })],
        ['billing:region_id', regionSelect],
        ['billing:region', regionText],
        ['billing:use_for_shipping_yes', createElement({ checked: true })],
    ]);
}

test('optional postcode with empty value satisfies minimum address and triggers estimate', async () => {
    const { checkout, fetchCalls } = loadCheckout(addressElements());

    assert.equal(checkout.hasMinimumAddressData('billing'), true);

    checkout.saveBilling();
    await checkout.requestQueue;

    assert.equal(fetchCalls.length, 1);
    assert.equal(fetchCalls[0].url, '/estimateBilling');
});

test('required postcode with empty value does not satisfy minimum address', async () => {
    const { checkout, fetchCalls } = loadCheckout(
        addressElements({ postcodeClasses: ['required-entry'] }),
    );

    assert.equal(checkout.hasMinimumAddressData('billing'), false);

    checkout.saveBilling();
    await checkout.requestQueue;

    assert.equal(fetchCalls.length, 0);
});

test('optional and required postcode with a value satisfy minimum address', () => {
    for (const postcodeClasses of [[], ['required-entry']]) {
        const { checkout } = loadCheckout(addressElements({ postcode: '700000', postcodeClasses }));
        assert.equal(checkout.hasMinimumAddressData('billing'), true);
    }
});

test('region requirement behavior is unchanged', () => {
    const requiredEmptySelect = createElement({ classes: ['required-entry'] });
    let { checkout } = loadCheckout(addressElements({ regionSelect: requiredEmptySelect }));
    assert.equal(checkout.hasMinimumAddressData('billing'), false);

    ({ checkout } = loadCheckout(addressElements({
        regionSelect: createElement({ value: '1', classes: ['required-entry'] }),
    })));
    assert.equal(checkout.hasMinimumAddressData('billing'), true);

    ({ checkout } = loadCheckout(addressElements({
        regionText: createElement({ classes: ['required-entry'] }),
    })));
    assert.equal(checkout.hasMinimumAddressData('billing'), false);

    ({ checkout } = loadCheckout(addressElements({
        regionSelect: createElement({ value: '' }),
    })));
    assert.equal(checkout.hasMinimumAddressData('billing'), true);
});
