<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function cartCustomerApiFault(callable $call): Mage_Api_Exception
{
    try {
        $call();
    } catch (Mage_Api_Exception $e) {
        return $e;
    }
    throw new RuntimeException('Expected a Mage_Api_Exception');
}

describe('Mage_Checkout_Model_Cart_Customer_Api::set()', function (): void {
    beforeEach(function (): void {
        $this->subject = function (string $class) {
            $quote = $this->createMock(Mage_Sales_Model_Quote::class);
            $quote->expects($this->never())->method('setCustomer');

            $subject = $this->getMockBuilder($class)->onlyMethods(['_getQuote'])->getMock();
            $subject->method('_getQuote')->willReturn($quote);
            return $subject;
        };
    });

    $customerData = [];
    foreach (['register', 'guest'] as $mode) {
        $data = ['mode' => $mode, 'firstname' => 'Eve', 'lastname' => 'Doe', 'email' => 'eve@example.com', 'password' => 'attacker-chosen'];
        $customerData["$mode with customer_id"] = [['customer_id' => 5] + $data];
        $customerData["$mode with customer_id as string"] = [['customer_id' => '5'] + $data];
        $customerData["$mode with entity_id"] = [['entity_id' => 5] + $data];
        $customerData["$mode with empty customer_id that hides entity_id"] = [['customer_id' => 0, 'entity_id' => 5] + $data];
    }

    it('refuses a customer ID for a new customer', function (array $data): void {
        $e = cartCustomerApiFault(fn() => ($this->subject)(Mage_Checkout_Model_Cart_Customer_Api::class)->set(1, $data));

        expect($e->getMessage())->toBe('customer_data_invalid')
            ->and($e->getCustomMessage())->toBe(Mage::helper('checkout')->__('A customer ID cannot be set in register or guest mode. Use customer mode to assign an existing customer.'));
    })->with($customerData);

    it('refuses a customer ID for a new customer in SOAP v2', function (array $data): void {
        $e = cartCustomerApiFault(fn() => ($this->subject)(Mage_Checkout_Model_Cart_Customer_Api_V2::class)->set(1, (object) $data));

        expect($e->getMessage())->toBe('customer_data_invalid')
            ->and($e->getCustomMessage())->toBe(Mage::helper('checkout')->__('A customer ID cannot be set in register or guest mode. Use customer mode to assign an existing customer.'));
    })->with($customerData);

    it('finds a customer ID only when it is not empty', function (bool $expected, mixed $data): void {
        $subject = new Mage_Checkout_Model_Cart_Customer_Api();
        expect((new ReflectionMethod($subject, '_hasCustomerId'))->invoke($subject, $data))->toBe($expected);
    })->with([
        'no ID' => [false, ['email' => 'a@example.com']],
        'null customer_id' => [false, ['customer_id' => null]],
        'zero customer_id' => [false, ['customer_id' => 0]],
        'zero string customer_id' => [false, ['customer_id' => '0']],
        'empty customer_id' => [false, ['customer_id' => '']],
        'customer_id' => [true, ['customer_id' => 5]],
        'entity_id' => [true, ['entity_id' => '5']],
        'object with customer_id' => [true, (object) ['customer_id' => 5]],
        'object without ID' => [false, (object) ['email' => 'a@example.com']],
        'not an array' => [false, 'customer'],
    ]);
});

describe('Mage_Checkout_Model_Api_Resource_Customer::prepareCustomerForQuote()', function (): void {
    it('refuses to register a customer that already exists', function (): void {
        $customer = $this->createPartialMock(Mage_Customer_Model_Customer::class, ['getId', 'addAddress']);
        $customer->method('getId')->willReturn(5);
        $customer->expects($this->never())->method('addAddress');

        $billing = $this->createMock(Mage_Sales_Model_Quote_Address::class);
        $billing->method('exportCustomerAddress')->willReturn($this->createMock(Mage_Customer_Model_Address::class));

        $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['getCustomer', 'getBillingAddress', 'isVirtual', 'getCheckoutMethod']);
        $quote->method('getCustomer')->willReturn($customer);
        $quote->method('getBillingAddress')->willReturn($billing);
        $quote->method('isVirtual')->willReturn(true);
        $quote->method('getCheckoutMethod')->willReturn(Mage_Checkout_Model_Api_Resource_Customer::MODE_REGISTER);
        $quote->setCustomerEmail('eve@example.com');

        $e = cartCustomerApiFault(fn(): bool => (new Mage_Checkout_Model_Api_Resource_Customer())->prepareCustomerForQuote($quote));

        expect($e->getMessage())->toBe('create_order_fault')
            ->and($e->getCustomMessage())->toBe(Mage::helper('checkout')->__('The quote is set to register a new customer but is assigned to an existing customer.'))
            ->and($customer->getEmail())->not->toBe('eve@example.com');
    });
});
