<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBrowserTestCase;

uses(MahoBrowserTestCase::class)->group('browser');

/**
 * The admin address forms put the label and the field in two table cells. The script that makes
 * the postcode optional must find the label there, and the server must accept the empty value.
 */

const ORDER_ADDRESS_ADMIN_USERNAME = 'pest_order_address';
const ORDER_ADDRESS_ADMIN_PASSWORD = 'PestOrderAddress2026!';

beforeEach(function (): void {
    createBrowserAdmin(ORDER_ADDRESS_ADMIN_USERNAME, ORDER_ADDRESS_ADMIN_PASSWORD);

    $address = Mage::getModel('sales/order_address')
        ->setAddressType('billing')
        ->setFirstname('Test')
        ->setLastname('Customer')
        ->setStreet('123 Test St')
        ->setCity('Beverly Hills')
        ->setCountryId('US')
        ->setRegionId(12)
        ->setPostcode('90210')
        ->setTelephone('555-1234');
    $this->order = Mage::getModel('sales/order')
        ->setIncrementId('PESTADDRESS1')
        ->setStoreId((int) Mage::app()->getDefaultStoreView()->getId())
        ->setState(Mage_Sales_Model_Order::STATE_NEW)
        ->setStatus('pending')
        ->setCustomerEmail('order-address@example.test')
        ->setBaseCurrencyCode('USD')
        ->setOrderCurrencyCode('USD')
        ->setBillingAddress($address)
        ->addPayment(Mage::getModel('sales/order_payment')->setMethod('checkmo'))
        ->save();
});

afterEach(function (): void {
    Mage::register('isSecureArea', true, true);
    try {
        $this->order->delete();
    } finally {
        Mage::unregister('isSecureArea');
    }
    deleteBrowserAdmin(ORDER_ADDRESS_ADMIN_USERNAME);
});

it('saves an order address without a postcode only for a country where it is optional', function (): void {
    $addressId = (int) $this->order->getBillingAddress()->getId();
    $page = adminLoginAndVisit(
        ORDER_ADDRESS_ADMIN_USERNAME,
        ORDER_ADDRESS_ADMIN_PASSWORD,
        '/admin/sales_order/address/address_id/' . $addressId,
        '#postcode',
    );

    $page->fill('#postcode', '')->click('button[title="Save"]');
    expect($page->text('#advice-required-entry-postcode:visible'))->toBe('This is a required field.');

    // Ireland is in the default value of general/country/optional_zip_countries
    $page->select('#country_id', 'IE')->click('button[title="Save"]');
    $page->assertSee('The order address has been updated.');

    $saved = Mage::getModel('sales/order_address')->load($addressId);
    expect($saved->getCountryId())->toBe('IE')
        ->and((string) $saved->getPostcode())->toBe('');
});
