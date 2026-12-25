// SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
// SPDX-License-Identifier: AFL-3.0

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const formJsPath = new URL('../../public/js/mage/adminhtml/form.js', import.meta.url);
const formJsSource = readFileSync(formJsPath, 'utf8');

class FakeClassList {
    constructor(classes = []) {
        this.classes = new Set(classes);
    }

    add(...names) {
        names.forEach(name => this.classes.add(name));
    }

    remove(...names) {
        names.forEach(name => this.classes.delete(name));
    }

    contains(name) {
        return this.classes.has(name);
    }

    toggle(name, force) {
        if (force === undefined) {
            force = !this.classes.has(name);
        }
        force ? this.classes.add(name) : this.classes.delete(name);
        return force;
    }
}

/**
 * Build a zip input and its label the way the admin Edit order address form renders them:
 * the label sits in a sibling td.label, not inside the input's parent td.value.
 */
function createTableField(id, { withStar = true } = {}) {
    const star = withStar ? { style: { display: '' } } : null;
    const label = {
        querySelector(selector) {
            return selector === 'span.required' ? star : null;
        },
    };
    const input = {
        id,
        classList: new FakeClassList(['input-text', 'required-entry']),
        parentElement: {
            querySelector() {
                return null;
            },
        },
    };
    return { input, label, star };
}

function loadFormJs({ optionalZipCountries, elements = {}, labels = {} }) {
    const validation = {
        resetCalls: [],
        reset(element) {
            this.resetCalls.push(element);
        },
    };
    const postcodeFormats = [];
    const document = {
        addEventListener() {},
        getElementById(id) {
            return elements[id] ?? null;
        },
        querySelector(selector) {
            const labelOnly = selector.match(/^label\[for="(.+)"\]$/);
            if (labelOnly) {
                return labels[labelOnly[1]]?.label ?? null;
            }
            const labelStar = selector.match(/^label\[for="(.+)"\] > span\.required$/);
            if (labelStar) {
                return labels[labelStar[1]]?.star ?? null;
            }
            return null;
        },
    };
    const window = {
        addEventListener() {},
        varienGlobalEvents: {
            handlers: {},
            attachEventHandler(name, handler) {
                this.handlers[name] = handler;
            },
        },
    };
    const context = {
        document,
        window,
        Validation: validation,
        setPostcodeFormat(input) {
            postcodeFormats.push(input);
        },
        HTMLInputElement: class {},
        Event: class {},
        CSS: { escape: (value) => String(value) },
        optionalZipCountries,
    };
    vm.createContext(context);
    vm.runInContext(formJsSource, context, { filename: 'form.js' });
    return { context, validation, postcodeFormats };
}

test('optional postcode country removes required-entry and asterisk in a table layout form', () => {
    const { input, label, star } = createTableField('postcode');
    const { context, validation } = loadFormJs({
        optionalZipCountries: ['IE', 'VN'],
        elements: { postcode: input },
        labels: { postcode: { label, star } },
    });

    context.setPostcodeOptional(input, 'VN');

    assert.equal(input.classList.contains('required-entry'), false);
    assert.equal(star.style.display, 'none');
    assert.deepEqual(validation.resetCalls, [input]);
});

test('non-optional postcode country adds required-entry and shows the asterisk again', () => {
    const { input, label, star } = createTableField('postcode');
    const { context } = loadFormJs({
        optionalZipCountries: ['IE', 'VN'],
        elements: { postcode: input },
        labels: { postcode: { label, star } },
    });

    context.setPostcodeOptional(input, 'VN');
    context.setPostcodeOptional(input, 'US');

    assert.equal(input.classList.contains('required-entry'), true);
    assert.equal(star.style.display, '');
});

test('switching the country dynamically via address_country_changed updates the postcode requirement', () => {
    const { input, label, star } = createTableField('billing_postcode');
    const country = { id: 'billing_country_id', value: 'VN' };
    const { context } = loadFormJs({
        optionalZipCountries: ['IE', 'VN'],
        elements: { billing_postcode: input },
        labels: { billing_postcode: { label, star } },
    });

    const handler = context.window.varienGlobalEvents.handlers.address_country_changed;
    assert.equal(typeof handler, 'function');

    handler(country);
    assert.equal(input.classList.contains('required-entry'), false);
    assert.equal(star.style.display, 'none');

    country.value = 'US';
    handler(country);
    assert.equal(input.classList.contains('required-entry'), true);
    assert.equal(star.style.display, '');
});

test('the field is relaxed even when the label has no asterisk element', () => {
    const { input, label } = createTableField('postcode', { withStar: false });
    const { context } = loadFormJs({
        optionalZipCountries: ['IE', 'VN'],
        elements: { postcode: input },
        labels: { postcode: { label, star: null } },
    });

    context.setPostcodeOptional(input, 'VN');
    assert.equal(input.classList.contains('required-entry'), false);

    context.setPostcodeOptional(input, 'US');
    assert.equal(input.classList.contains('required-entry'), true);
});
