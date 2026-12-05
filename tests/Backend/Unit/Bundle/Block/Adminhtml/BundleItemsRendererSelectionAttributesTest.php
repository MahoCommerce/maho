<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The admin shipment view of a bundle passes the order items of the shipment item, and the invoice and credit memo
 * pages pass their document items. The renderer reads the selection attributes of both.
 */
it('reads the selection attributes of an order item and of a document item', function (): void {
    $orderItem = Mage::getModel('sales/order_item')->setProductOptions([
        'bundle_selection_attributes' => Mage::helper('core')->jsonEncode([
            'price' => 5.0,
            'qty' => 2,
            'option_label' => 'Color',
            'option_id' => 7,
        ]),
    ]);
    $shipmentItem = Mage::getModel('sales/order_shipment_item')->setOrderItem($orderItem);
    $renderer = new Mage_Bundle_Block_Adminhtml_Sales_Order_Items_Renderer();

    expect($renderer->getSelectionAttributes($orderItem))->toMatchArray(['option_label' => 'Color', 'option_id' => 7])
        ->and($renderer->getSelectionAttributes($shipmentItem))->toMatchArray(['option_label' => 'Color', 'option_id' => 7]);
});
