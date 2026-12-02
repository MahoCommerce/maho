<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoBackendTestCase::class);

/**
 * The minicart shows the message of a refused update or delete, and a generic message for an unexpected failure.
 */
beforeEach(function (): void {
    $this->dispatch = function (string $action, Mage_Checkout_Model_Cart $cart, array $params): array {
        $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/checkout/cart/' . $action, 'POST', $params));
        $response = new Mage_Core_Controller_Response_Http();
        $controller = $this->getMockBuilder(Mage_Checkout_CartController::class)
            ->setConstructorArgs([$request, $response])
            ->onlyMethods(['_getCart'])
            ->getMock();
        $controller->method('_getCart')->willReturn($cart);

        $controller->{$action . 'Action'}();

        return Mage::helper('core')->jsonDecode((string) $response->getBody());
    };
});

it('shows why the minicart could not update an item', function (?Exception $quoteException, string $expected): void {
    $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['getVisibleItemById']);
    $quote->method('getVisibleItemById')->willReturn(null);
    $cart = $this->createPartialMock(Mage_Checkout_Model_Cart::class, ['getQuote']);
    if ($quoteException !== null) {
        $cart->method('getQuote')->willThrowException($quoteException);
    } else {
        $cart->method('getQuote')->willReturn($quote);
    }

    expect(($this->dispatch)('ajaxUpdate', $cart, ['id' => '5', 'qty' => '2']))
        ->toBe(['success' => 0, 'error' => Mage::helper('checkout')->__($expected)]);
})->with([
    'item not in the cart' => [null, 'Quote item is not found.'],
    'unexpected failure' => [new RuntimeException('connection lost'), 'Can not save item.'],
]);

it('does not report the removal of an item that is not a line of the cart', function (): void {
    $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['getVisibleItemById']);
    $quote->method('getVisibleItemById')->willReturn(null);
    $cart = $this->createPartialMock(Mage_Checkout_Model_Cart::class, ['getQuote', 'removeItem']);
    $cart->method('getQuote')->willReturn($quote);
    $cart->expects($this->never())->method('removeItem');

    expect(($this->dispatch)('ajaxDelete', $cart, ['id' => '5']))
        ->toBe(['success' => 0, 'error' => Mage::helper('checkout')->__('Quote item is not found.')]);
});

it('shows why the minicart could not remove an item', function (Exception $removeException, string $expected): void {
    $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['getVisibleItemById']);
    $quote->method('getVisibleItemById')->willReturn(Mage::getModel('sales/quote_item'));
    $cart = $this->createPartialMock(Mage_Checkout_Model_Cart::class, ['getQuote', 'removeItem']);
    $cart->method('getQuote')->willReturn($quote);
    $cart->method('removeItem')->willThrowException($removeException);

    expect(($this->dispatch)('ajaxDelete', $cart, ['id' => '5']))
        ->toBe(['success' => 0, 'error' => Mage::helper('checkout')->__($expected)]);
})->with([
    'refused' => [new Mage_Core_Exception('The item cannot be removed.'), 'The item cannot be removed.'],
    'unexpected failure' => [new RuntimeException('connection lost'), 'Can not remove the item.'],
]);
