<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Mage_Sales_Service_Order::validateQuote() checks the payment method of the cart again when the order is placed. The
 * admin can save a method on the cart without the checks of a selection, so the method must allow admin orders.
 * The Minimum and Maximum Order Total of the method apply to every order.
 */

/**
 * @return list<string> the fields of the errors of validateQuote() for $quote
 */
function paymentMethodAtPlacementFields(Mage_Sales_Model_Quote $quote, Mage_Checkout_Model_Actor $actor): array
{
    try {
        Mage::getService('sales/order')->validateQuote($quote, $actor);
    } catch (Mage_Core_Exception_Input $e) {
        return array_column($e->getErrors(), 'field');
    }
    return [];
}

beforeEach(function () {
    $this->quote = createPlaceableQuote(loadSimplePricedProduct(), 1);
    $this->quote->setCustomerIsGuest(true)->setCustomerEmail('pest-payment@example.test')
        ->setCustomerFirstname('Pest')->setCustomerLastname('Guest');
});

afterEach(function () {
    $this->quote->delete();
    Mage::app()->getStore(1)->setConfig('payment/checkmo/max_order_total', null);
    Mage::app()->getStore(1)->setConfig('payment/checkmo/allowspecific', null);
    Mage::app()->getStore(1)->setConfig('payment/checkmo/specificcountry', null);
});

it('refuses an admin order with a payment method that does not allow admin orders', function () {
    $method = $this->createPartialMock(Mage_Payment_Model_Method_Checkmoney::class, ['canUseInternal']);
    $method->method('canUseInternal')->willReturn(false);
    $method->setInfoInstance($this->quote->getPayment());
    $this->quote->getPayment()->setMethodInstance($method);

    expect(paymentMethodAtPlacementFields($this->quote, Mage_Checkout_Model_Actor::Staff))->toContain('payment_method')
        ->and(paymentMethodAtPlacementFields($this->quote, Mage_Checkout_Model_Actor::Customer))->not->toContain('payment_method');
});

it('refuses a customer order with a payment method that does not allow the checkout', function () {
    $method = $this->createPartialMock(Mage_Payment_Model_Method_Checkmoney::class, ['canUseCheckout']);
    $method->method('canUseCheckout')->willReturn(false);
    $method->setInfoInstance($this->quote->getPayment());
    $this->quote->getPayment()->setMethodInstance($method);

    expect(paymentMethodAtPlacementFields($this->quote, Mage_Checkout_Model_Actor::Customer))->toContain('payment_method')
        ->and(paymentMethodAtPlacementFields($this->quote, Mage_Checkout_Model_Actor::Staff))->not->toContain('payment_method');
});

it('refuses a customer order and an admin order above the Maximum Order Total of the payment method', function () {
    expect(paymentMethodAtPlacementFields($this->quote, Mage_Checkout_Model_Actor::Customer))->not->toContain('payment_method');

    Mage::app()->getStore(1)->setConfig('payment/checkmo/max_order_total', '1');

    expect((float) $this->quote->getBaseGrandTotal())->toBeGreaterThan(1.0)
        ->and(paymentMethodAtPlacementFields($this->quote, Mage_Checkout_Model_Actor::Customer))->toContain('payment_method')
        ->and(paymentMethodAtPlacementFields($this->quote, Mage_Checkout_Model_Actor::Staff))->toContain('payment_method');
});

it('refuses an order with a payment method that does not allow the billing country, for a customer and for staff', function () {
    Mage::app()->getStore(1)->setConfig('payment/checkmo/allowspecific', '1');
    Mage::app()->getStore(1)->setConfig('payment/checkmo/specificcountry', 'ZZ');

    expect(paymentMethodAtPlacementFields($this->quote, Mage_Checkout_Model_Actor::Customer))->toContain('payment_method')
        ->and(paymentMethodAtPlacementFields($this->quote, Mage_Checkout_Model_Actor::Staff))->toContain('payment_method');
});
