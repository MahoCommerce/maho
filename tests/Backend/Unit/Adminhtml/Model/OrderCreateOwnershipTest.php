<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Admin order create changes only the session quote. A posted gift message of an order, a posted gift_message_id or
 * a posted row ID linked the new order to the rows of other orders. The grid of all customers needs the permission
 * to create orders, also when an edit or a reorder of a guest order shows the page.
 */
afterEach(function (): void {
    Mage::unregister('_singleton/admin/session');
});

it('saves only the quote messages from order create and only the order messages from the order view', function (): void {
    $save = $this->createPartialMock(Mage_Adminhtml_Model_Giftmessage_Save::class, ['_saveOne']);
    $saved = [];
    $save->method('_saveOne')->willReturnCallback(function (int|string $entityId, array $giftmessage) use (&$saved, $save) {
        $saved[] = [$giftmessage['type'], $entityId];
        return $save;
    });
    $save->setGiftmessages([
        5 => ['type' => 'main', 'message' => 'Quote'],
        7 => ['type' => 'item', 'message' => 'Quote item'],
        9 => ['type' => 'order', 'message' => 'Order of another customer'],
        11 => ['type' => 'order_item', 'message' => 'Item of another order'],
    ]);

    $save->saveAllInQuote();
    expect($saved)->toBe([['main', 5], ['item', 7]]);

    $saved = [];
    $save->saveAllInOrder();
    expect($saved)->toBe([['order', 9], ['order_item', 11]]);
});

it('copies only the note fields of the posted comment into the quote', function (): void {
    $quote = Mage::getModel('sales/quote');
    $create = $this->createPartialMock(Mage_Adminhtml_Model_Sales_Order_Create::class, ['getQuote']);
    $create->method('getQuote')->willReturn($quote);

    $create->importPostData(['comment' => [
        'customer_note' => 'Leave at the door',
        'customer_note_notify' => '1',
        'gift_message_id' => '42',
        'customer_id' => '3',
    ]]);

    expect($quote->getData('customer_note'))->toBe('Leave at the door')
        ->and($quote->getData('gift_message_id'))->toBeNull()
        ->and($quote->getData('customer_id'))->toBeNull();
});

it('drops the posted address fields that link the address to other rows', function (): void {
    $captured = null;
    $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['isVirtual', 'setShippingAddress']);
    $quote->method('isVirtual')->willReturn(true);
    $quote->method('setShippingAddress')->willReturnCallback(function (Mage_Sales_Model_Quote_Address $address) use (&$captured, $quote) {
        $captured = $address;
        return $quote;
    });
    $create = $this->createPartialMock(Mage_Adminhtml_Model_Sales_Order_Create::class, ['getQuote']);
    $create->method('getQuote')->willReturn($quote);

    $create->setShippingAddress([
        'firstname' => 'Ann',
        'gift_message_id' => '42',
        'address_id' => '7',
        'quote_id' => '9',
        'customer_id' => '3',
    ]);

    expect($captured)->toBeInstanceOf(Mage_Sales_Model_Quote_Address::class)
        ->and($captured->getData('firstname'))->toBe('Ann')
        ->and($captured->getData('gift_message_id'))->toBeNull()
        ->and($captured->getData('address_id'))->toBeNull()
        ->and($captured->getData('quote_id'))->toBeNull()
        ->and($captured->getData('customer_id'))->toBeNull();
});

it('drops the posted billing address fields that link the address to other rows', function (): void {
    $captured = null;
    $quote = $this->createPartialMock(Mage_Sales_Model_Quote::class, ['getShippingAddress', 'setBillingAddress']);
    $quote->method('getShippingAddress')->willReturn(Mage::getModel('sales/quote_address'));
    $quote->method('setBillingAddress')->willReturnCallback(function (Mage_Sales_Model_Quote_Address $address) use (&$captured, $quote) {
        $captured = $address;
        return $quote;
    });
    $create = $this->createPartialMock(Mage_Adminhtml_Model_Sales_Order_Create::class, ['getQuote', '_setQuoteAddress']);
    $create->method('getQuote')->willReturn($quote);

    $create->setBillingAddress(['firstname' => 'Ann', 'gift_message_id' => '42', 'address_id' => '7', 'quote_id' => '9', 'customer_id' => '3']);

    expect($captured)->toBeInstanceOf(Mage_Sales_Model_Quote_Address::class)
        ->and($captured->getData('firstname'))->toBe('Ann')
        ->and($captured->getData('gift_message_id'))->toBeNull()
        ->and($captured->getData('address_id'))->toBeNull()
        ->and($captured->getData('quote_id'))->toBeNull()
        ->and($captured->getData('customer_id'))->toBeNull();
});

it('shows the grid of all customers only to a role that may create orders', function (array $allowed, bool $shown): void {
    $session = $this->createPartialMock(Mage_Admin_Model_Session::class, ['isAllowed']);
    $session->method('isAllowed')->willReturnCallback(static fn(string $resource): bool => in_array($resource, $allowed, true));
    Mage::unregister('_singleton/admin/session');
    Mage::register('_singleton/admin/session', $session);

    $form = $this->createPartialMock(Mage_Adminhtml_Block_Sales_Order_Create_Form::class, ['getCustomerId']);
    $form->method('getCustomerId')->willReturn(null);

    expect($form->canSelectCustomer())->toBe($shown);
})->with([
    'edit only' => [['sales/order/actions/edit'], false],
    'reorder only' => [['sales/order/actions/reorder'], false],
    'create' => [['sales/order/actions/create'], true],
]);

it('renders the grid of all customers only for a role that may create orders', function (array $allowed, bool $shown): void {
    $session = $this->createPartialMock(Mage_Admin_Model_Session::class, ['isAllowed']);
    $session->method('isAllowed')->willReturnCallback(static fn(string $resource): bool => in_array($resource, $allowed, true));
    Mage::unregister('_singleton/admin/session');
    Mage::register('_singleton/admin/session', $session);
    Mage::getDesign()->setArea('adminhtml')->setPackageName('default')->setTheme('default');

    $layout = Mage::app()->getLayout();
    $form = $this->createPartialMock(Mage_Adminhtml_Block_Sales_Order_Create_Form::class, [
        'getCustomerId', 'getOrderDataJson', 'getLoadBlockUrl', 'getSaveUrl',
        'getCustomerSelectorDisplay', 'getStoreSelectorDisplay', 'getDataSelectorDisplay',
    ]);
    $form->method('getCustomerId')->willReturn(null);
    $form->method('getOrderDataJson')->willReturn('{}');
    $form->method('getLoadBlockUrl')->willReturn('/load');
    $form->method('getSaveUrl')->willReturn('/save');
    $form->method('getCustomerSelectorDisplay')->willReturn('block');
    $form->method('getStoreSelectorDisplay')->willReturn('none');
    $form->method('getDataSelectorDisplay')->willReturn('none');
    $form->setLayout($layout)->setArea('adminhtml')->setTemplate('sales/order/create/form.phtml');
    $form->setChild('customer', $layout->createBlock('core/text')->setText('PEST CUSTOMER GRID'));

    expect(str_contains($form->toHtml(), 'PEST CUSTOMER GRID'))->toBe($shown);
})->with([
    'edit only' => [['sales/order/actions/edit'], false],
    'create' => [['sales/order/actions/create'], true],
]);
