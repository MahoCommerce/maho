<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The invoice and credit memo emails render an item of a grouped product with the grouped renderer, which passes
 * the item of the document to the renderer of the real product type.
 */
it('passes the item of an invoice or a credit memo to the renderer of the real product type', function (string $alias): void {
    $orderItem = Mage::getModel('sales/order_item')
        ->setProductType('grouped')
        ->setProductOptions(['real_product_type' => 'simple']);
    $documentItem = Mage::getModel($alias)->setOrderItem($orderItem);

    $layout = Mage::app()->getLayout();
    $items = $layout->createBlock('sales/order_email_items');
    $items->addItemRender('simple', 'core/text', '');
    $items->getItemRenderer('simple')->setText('simple item');
    $grouped = $layout->createBlock('sales/order_email_items_order_grouped')
        ->setRenderedBlock($items)
        ->setItem($documentItem);

    expect($grouped->toHtml())->toBe('simple item')
        ->and($items->getItemRenderer('simple')->getItem())->toBe($documentItem);
})->with(['sales/order_invoice_item', 'sales/order_creditmemo_item']);
