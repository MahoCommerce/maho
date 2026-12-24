<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

const SAME_AS_BILLING_ADMIN_USER = 'same-as-billing-admin';
const SAME_AS_BILLING_ADMIN_PASSWORD = 'Password123!';

beforeEach(function () {
    createBrowserAdmin(SAME_AS_BILLING_ADMIN_USER, SAME_AS_BILLING_ADMIN_PASSWORD);
});

afterEach(function () {
    deleteBrowserAdmin(SAME_AS_BILLING_ADMIN_USER);
});

it('copies a billing field to the shipping address only while "Same As Billing Address" is ticked', function () {
    $page = adminLoginAndVisit(
        SAME_AS_BILLING_ADMIN_USER,
        SAME_AS_BILLING_ADMIN_PASSWORD,
        '/admin/sales_order_create/start',
        '#order-customer-selector',
    );

    // A reload can draw the box again unticked after the script saw it ticked
    $copies = $page->script(<<<'JS'
        (() => {
            let copies = 0;
            order.copyDataFromBillingToShipping = () => { copies++; };
            order.saveData = order.resetShippingMethod = () => {};
            document.getElementById('order-shipping_as_billing')?.remove();
            document.getElementById('order-billing_address_customer_address_id')?.remove();
            document.body.insertAdjacentHTML('beforeend', '<input type="checkbox" id="order-shipping_as_billing" checked><input id="order-billing_address_customer_address_id">');
            order.disableShippingAddress(true);
            const event = { target: { name: 'order[billing_address][city]', id: 'order-billing_address_city' } };
            order.changeAddressField(event);
            document.getElementById('order-shipping_as_billing').checked = false;
            order.changeAddressField(event);
            return copies;
        })()
        JS);

    expect($copies)->toBe(1);
});
