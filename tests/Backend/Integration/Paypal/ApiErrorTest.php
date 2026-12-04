<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class)->group('backend', 'paypal');

function paypalApiError(string $issue): Maho_Paypal_Model_Api_Exception
{
    return new Maho_Paypal_Model_Api_Exception('captureOrder', 422, [
        'name' => 'UNPROCESSABLE_ENTITY',
        'details' => [['issue' => $issue, 'description' => "PayPal says {$issue}."]],
        'debug_id' => 'f00dcafe1234',
    ]);
}

function makeRefusingClient(Maho_Paypal_Model_Api_Exception $error): Maho_Paypal_Model_Api_Client
{
    return new class ($error) extends Maho_Paypal_Model_Api_Client {
        public function __construct(private Maho_Paypal_Model_Api_Exception $error)
        {
            parent::__construct();
        }

        #[\Override]
        public function getOrder(string $orderId, ?string $fields = null): array
        {
            return ['id' => 'PPORDER1', 'status' => 'APPROVED', 'purchase_units' => [[
                'invoice_id' => '100000123',
                'amount' => ['currency_code' => 'EUR', 'value' => '100.00'],
            ]]];
        }

        #[\Override]
        public function captureOrder(string $orderId): array
        {
            throw $this->error;
        }
    };
}

/** @return array{0: Maho_Paypal_Model_Method_StandardCheckout, 1: Mage_Sales_Model_Order_Payment} */
function makeRefusedPayment(Maho_Paypal_Model_Api_Exception $error): array
{
    $order = Mage::getModel('sales/order');
    $order->setIncrementId('100000123')->setBaseGrandTotal(100.0)->setBaseCurrencyCode('EUR');

    $payment = Mage::getModel('sales/order_payment');
    $payment->setOrder($order);
    $payment->setAdditionalInformation('paypal_order_id', 'PPORDER1');

    $method = Mage::getModel('paypal/method_standardCheckout');
    $method->setInfoInstance($payment);
    $method->setApiClient(makeRefusingClient($error));

    return [$method, $payment];
}

it('tells the shopper to choose another funding source when PayPal declines it at placement', function () {
    [$method, $payment] = makeRefusedPayment(paypalApiError('INSTRUMENT_DECLINED'));

    expect(fn() => $method->initialize('capture', new \Maho\DataObject()))
        ->toThrow(Mage_Core_Exception::class, 'PayPal declined this payment method.');
    expect($payment->getAdditionalInformation('paypal_capture_id'))->toBeNull();
});

it('keeps the error of PayPal when it refuses the capture for another reason', function () {
    [$method] = makeRefusedPayment(paypalApiError('ORDER_NOT_APPROVED'));

    expect(fn() => $method->initialize('capture', new \Maho\DataObject()))
        ->toThrow(Maho_Paypal_Model_Api_Exception::class, 'PayPal says ORDER_NOT_APPROVED.');
});
