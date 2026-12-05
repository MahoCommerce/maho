<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The invoice and credit memo emails render a downloadable product with this block, and give it the item of the
 * invoice or of the credit memo.
 */
it('gives the invoice item and the credit memo item to the email template', function (string $alias): void {
    $item = Mage::getModel($alias);
    $block = Mage::app()->getLayout()->createBlock('downloadable/sales_order_email_items_downloadable');
    $block->setItem($item);

    expect($block->getItem())->toBe($item);
})->with(['sales/order_invoice_item', 'sales/order_creditmemo_item']);
