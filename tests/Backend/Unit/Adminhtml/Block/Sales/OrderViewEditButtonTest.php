<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The Edit button of the order view names the product types that the order editor does not support. An order item
 * keeps the type code that the cart stored, so the button prints the label of the type, never the stored code.
 */
afterEach(function (): void {
    Mage::unregister('sales_order');
    Mage::unregister('_singleton/admin/session');
});

it('names an unknown product type by a fixed label in the confirmation of the Edit button', function (): void {
    $payload = 'x&#39;);alert(document.domain);//"><img src=x onerror=alert(1)>';
    $resource = test()->createPartialMock(Mage_Sales_Model_Resource_Order::class, ['aggregateProductsByTypes']);
    $resource->method('aggregateProductsByTypes')->willReturn([$payload => 1]);
    $order = test()->createPartialMock(Mage_Sales_Model_Order::class, ['canEdit', 'getResource']);
    $order->method('canEdit')->willReturn(true);
    $order->method('getResource')->willReturn($resource);
    $order->setIdFieldName('entity_id')->setId(1);
    Mage::register('sales_order', $order);

    $session = test()->createPartialMock(Mage_Admin_Model_Session::class, ['isAllowed']);
    $session->method('isAllowed')->willReturnCallback(static fn(string $resource): bool => $resource === 'sales/order/actions/edit');
    Mage::register('_singleton/admin/session', $session);

    $block = new Mage_Adminhtml_Block_Sales_Order_View();
    $onclick = (fn(): string => $this->_buttons[0]['order_edit']['onclick'])->call($block);
    $html = Mage::app()->getLayout()->createBlock('adminhtml/widget_button')->setOnclick($onclick)->toHtml();
    preg_match('/ onclick="([^"]*)"/', $html, $match);
    // The browser decodes the character references of the attribute before it runs the script
    $script = html_entity_decode($match[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');

    expect($script)->toStartWith('if (!confirm("This order contains (Unknown product type) items')
        ->not->toContain('alert(')
        ->not->toContain('<img');
});
