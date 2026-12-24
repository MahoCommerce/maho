<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Send a request without the "Same As Billing Address" box to the admin order create.
 */
function orderCreateRequestWithoutBox(?string $action): void
{
    $request = new Mage_Core_Controller_Request_Http(Symfony\Component\HttpFoundation\Request::create('/', 'POST'));
    $controller = new Mage_Adminhtml_Sales_Order_CreateController($request, new Mage_Core_Controller_Response_Http());
    (fn() => $this->_processActionData($action))->call($controller);
}

afterEach(function () {
    Mage::unregister('_singleton/adminhtml/sales_order_create');
    Mage::getSingleton('adminhtml/session_quote')->clear();
    $this->quote->delete();
});

it('keeps "Same As Billing Address" on a reload that does not send the box, and clears it when the submitted form does not', function () {
    $this->quote = createPlaceableQuote(loadSimplePricedProduct(), 1);
    Mage::getSingleton('adminhtml/session_quote')->setStoreId(1);
    Mage::getSingleton('adminhtml/sales_order_create')->setQuote($this->quote)->setShippingAsBilling(true);
    $shipping = $this->quote->getShippingAddress();
    expect($shipping->getShippingMethod())->not->toBeEmpty();

    orderCreateRequestWithoutBox(null);
    expect($shipping->getSameAsBilling())->toBeTrue();

    orderCreateRequestWithoutBox('save');
    expect($shipping->getSameAsBilling())->toBeFalse();

    $shipping->setCity('Pasadena');
    orderCreateRequestWithoutBox(null);
    expect($shipping->getSameAsBilling())->toBeFalse()
        ->and($shipping->getCity())->toBe('Pasadena');
});
