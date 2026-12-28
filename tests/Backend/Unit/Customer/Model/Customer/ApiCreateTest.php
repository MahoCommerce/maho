<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function customerCreateApiFault(callable $call): Mage_Api_Exception
{
    try {
        $call();
    } catch (Mage_Api_Exception $e) {
        return $e;
    }
    throw new RuntimeException('Expected a Mage_Api_Exception');
}

function customerCreateApiPrepare(object $subject, mixed ...$args): mixed
{
    return (new ReflectionMethod($subject, '_prepareDataForCreate'))->invoke($subject, ...$args);
}

describe('Mage_Customer_Model_Customer_Api::create()', function (): void {
    $customerIds = [
        'customer_id as int' => [['customer_id' => 5, 'email' => 'victim@example.com', 'password' => 'attacker-chosen']],
        'customer_id as string' => [['customer_id' => '5', 'email' => 'victim@example.com', 'password' => 'attacker-chosen']],
        'entity_id' => [['entity_id' => 5, 'email' => 'victim@example.com', 'password' => 'attacker-chosen']],
        'empty customer_id that hides entity_id' => [['customer_id' => 0, 'entity_id' => 5, 'email' => 'victim@example.com']],
        'customer_id as array' => [['customer_id' => [5], 'email' => 'victim@example.com']],
    ];

    it('refuses a customer ID', function (array $customerData): void {
        $subject = $this->createPartialMock(Mage_Customer_Model_Customer_Api::class, ['getAllowedAttributes']);
        $subject->expects($this->never())->method('getAllowedAttributes');

        $e = customerCreateApiFault(fn() => $subject->create($customerData));

        expect($e->getMessage())->toBe('data_invalid')
            ->and($e->getCustomMessage())->toBe(Mage::helper('customer')->__('A customer ID cannot be set when creating a customer. Update the existing customer instead.'));
    })->with($customerIds);

    it('refuses a customer ID in SOAP v2', function (array $customerData): void {
        $subject = $this->createPartialMock(Mage_Customer_Model_Customer_Api_V2::class, ['getAllowedAttributes']);
        $subject->expects($this->never())->method('getAllowedAttributes');

        $e = customerCreateApiFault(fn() => $subject->create((object) $customerData));

        expect($e->getMessage())->toBe('data_invalid')
            ->and($e->getCustomMessage())->toBe(Mage::helper('customer')->__('A customer ID cannot be set when creating a customer. Update the existing customer instead.'));
    })->with($customerIds);

    it('copies only the allowed attributes and the password', function (): void {
        $customer = $this->createPartialMock(Mage_Customer_Model_Customer::class, ['getRandomConfirmationKey']);
        $customer->method('getRandomConfirmationKey')->willReturn('new-random-key');

        $subject = $this->createPartialMock(Mage_Customer_Model_Customer_Api::class, ['getAllowedAttributes']);
        $subject->expects($this->once())
            ->method('getAllowedAttributes')
            ->with($customer)
            ->willReturn(array_fill_keys(['email', 'firstname', 'website_id', 'group_id', 'confirmation'], true));

        $result = customerCreateApiPrepare($subject, $customer, [
            'email' => 'john@example.com',
            'firstname' => 'John',
            'website_id' => 1,
            'group_id' => null,
            'password' => 'secret123',
            'confirmation' => true,
            'entity_type_id' => 99,
            'is_subscribed' => 1,
            'not_a_field' => 'x',
        ]);

        expect($result)->toBe([
            'email' => 'john@example.com',
            'firstname' => 'John',
            'website_id' => 1,
            'group_id' => null,
            'confirmation' => 'new-random-key',
            'password' => 'secret123',
        ]);
    });

    it('drops the ID even when the allowed attributes list it', function (): void {
        $subject = $this->createPartialMock(Mage_Customer_Model_Customer_Api::class, ['getAllowedAttributes']);
        $subject->method('getAllowedAttributes')->willReturn(array_fill_keys(['email', 'entity_id', 'customer_id'], true));

        $result = customerCreateApiPrepare($subject, Mage::getModel('customer/customer'), ['email' => 'a@example.com', 'entity_id' => 0, 'customer_id' => null]);

        expect($result)->toBe(['email' => 'a@example.com']);
    });

    it('copies only the allowed attributes and the password in SOAP v2', function (): void {
        $subject = $this->createPartialMock(Mage_Customer_Model_Customer_Api_V2::class, ['getAllowedAttributes']);
        $subject->method('getAllowedAttributes')->willReturn(['email' => true, 'firstname' => true]);

        $result = customerCreateApiPrepare($subject, Mage::getModel('customer/customer'), (object) [
            'customer_id' => null,
            'email' => 'john@example.com',
            'firstname' => 'John',
            'password' => 'secret123',
            'entity_type_id' => 99,
        ]);

        expect($result)->toBe(['email' => 'john@example.com', 'firstname' => 'John', 'password' => 'secret123']);
    });

    it('accepts an empty customer ID', function (mixed $customerId): void {
        $subject = $this->createPartialMock(Mage_Customer_Model_Customer_Api::class, ['getAllowedAttributes']);
        $subject->method('getAllowedAttributes')->willReturn(['email' => true]);

        $result = customerCreateApiPrepare($subject, Mage::getModel('customer/customer'), ['customer_id' => $customerId, 'email' => 'a@example.com']);

        expect($result)->toBe(['email' => 'a@example.com']);
    })->with(['null' => [null], 'zero' => [0], 'zero string' => ['0'], 'empty string' => ['']]);

    it('refuses input that is not an array', function (): void {
        $subject = new Mage_Customer_Model_Customer_Api();

        $e = customerCreateApiFault(fn() => customerCreateApiPrepare($subject, Mage::getModel('customer/customer'), 'email'));

        expect($e->getMessage())->toBe('data_invalid');
    });
});
