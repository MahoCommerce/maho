<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Send a request to the admin order create.
 */
function orderCreateRequest(?string $action, array $post = []): void
{
    $request = new Mage_Core_Controller_Request_Http(Symfony\Component\HttpFoundation\Request::create('/', 'POST', $post));
    $controller = new Mage_Adminhtml_Sales_Order_CreateController($request, new Mage_Core_Controller_Response_Http());
    (fn(): Mage_Adminhtml_Sales_Order_CreateController => $this->_processActionData($action))->call($controller);
}

beforeEach(function (): void {
    $this->quote = createPlaceableQuote(loadSimplePricedProduct(), 1);
    Mage::getSingleton('adminhtml/session_quote')->setStoreId(1);
    Mage::getSingleton('adminhtml/sales_order_create')->setQuote($this->quote)->setShippingAsBilling(true);
});

afterEach(function (): void {
    Mage::unregister('_singleton/adminhtml/sales_order_create');
    Mage::getSingleton('adminhtml/session_quote')->clear();
    $this->quote->delete();
});

it('keeps "Same As Billing Address" on a reload that does not send the box, and clears it when the submitted form does not', function (): void {
    $shipping = $this->quote->getShippingAddress();
    expect($shipping->getShippingMethod())->not->toBeEmpty();

    orderCreateRequest(null);
    expect($shipping->getSameAsBilling())->toBeTrue();

    orderCreateRequest('save');
    expect($shipping->getSameAsBilling())->toBeFalse();
});

it('keeps the delivery address when a reload sends an unticked box and a new billing address', function (): void {
    $city = $this->quote->getShippingAddress()->getCity();

    orderCreateRequest(null, ['shipping_as_billing' => '0', 'order' => ['billing_address' => ['city' => 'Pasadena']]]);

    expect($this->quote->getBillingAddress()->getCity())->toBe('Pasadena')
        ->and($this->quote->getShippingAddress()->getCity())->toBe($city)->not->toBe('Pasadena');
});

it('clears the state when the request sends a country without a state, and keeps it when the request sends no country', function (): void {
    $billing = $this->quote->getBillingAddress();
    $shipping = $this->quote->getShippingAddress();

    orderCreateRequest(null, ['order' => ['billing_address' => ['city' => 'Pasadena']]]);
    expect($billing->getRegionId())->toBe(12);

    // The browser leaves out the disabled state dropdown of a country that has no states
    orderCreateRequest('save', ['shipping_as_billing' => '1', 'order' => ['billing_address' => ['country_id' => 'IE', 'region' => '']]]);
    expect($billing->getRegionId())->toBeNull()
        ->and($shipping->getRegionId())->toBeNull();
});
