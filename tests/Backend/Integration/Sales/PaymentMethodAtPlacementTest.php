<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Mage_Adminhtml_Model_Sales_Order_Create::_validate() checks the payment method of the quote again when the admin
 * places the order. The admin can save a method on the quote without the checks of a selection, so the method must
 * allow admin orders and the Minimum and Maximum Order Total of the method.
 */

/**
 * @return list<string> the errors of the admin order validation for $quote
 */
function paymentMethodAtPlacementErrors(Mage_Sales_Model_Quote $quote): array
{
    Mage::getSingleton('adminhtml/session_quote')->setCustomerId(0)->setStoreId(1);
    $create = Mage::getModel('adminhtml/sales_order_create')->setQuote($quote);

    return (function (): array {
        try {
            $this->_validate();
        } catch (Mage_Core_Exception) {
        }
        return $this->_errors;
    })->call($create);
}

beforeEach(function () {
    $this->quote = createPlaceableQuote(loadSimplePricedProduct(), 1);
});

afterEach(function () {
    $this->quote->delete();
    Mage::app()->getStore(1)->setConfig('payment/checkmo/max_order_total', null);
    Mage::getSingleton('adminhtml/session_quote')->clear();
    Mage::getSingleton('adminhtml/session_quote')->getMessages(true);
});

it('accepts an admin order with a payment method that allows admin orders', function () {
    expect(paymentMethodAtPlacementErrors($this->quote))->not->toContain('Payment method is not available.');
});

it('refuses an admin order with a payment method that does not allow admin orders', function () {
    $method = $this->createPartialMock(Mage_Payment_Model_Method_Checkmo::class, ['canUseInternal']);
    $method->method('canUseInternal')->willReturn(false);
    $method->setInfoInstance($this->quote->getPayment());
    $this->quote->getPayment()->setMethodInstance($method);

    expect(paymentMethodAtPlacementErrors($this->quote))->toContain('Payment method is not available.');
});

it('refuses an admin order above the Maximum Order Total of the payment method', function () {
    Mage::app()->getStore(1)->setConfig('payment/checkmo/max_order_total', '1');

    expect((float) $this->quote->getBaseGrandTotal())->toBeGreaterThan(1.0)
        ->and(paymentMethodAtPlacementErrors($this->quote))->toContain('Payment method is not available.');
});
