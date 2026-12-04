<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('cancels only an open invoice when a payment review denies the payment', function (int $state, int $cancels): void {
    $invoice = $this->createPartialMock(Mage_Sales_Model_Order_Invoice::class, ['cancel']);
    $invoice->setState($state);
    $invoice->expects($this->exactly($cancels))->method('cancel');
    $order = $this->createPartialMock(Mage_Sales_Model_Order::class, ['registerCancellation', 'addRelatedObject']);
    $order->expects($this->once())->method('registerCancellation');
    $payment = $this->createPartialMock(Mage_Sales_Model_Order_Payment::class, ['_getInvoiceForTransactionId']);
    $payment->method('_getInvoiceForTransactionId')->willReturn($invoice);
    $payment->setOrder($order)->setNotificationResult(true);

    $payment->registerPaymentReviewAction(Mage_Sales_Model_Order_Payment::REVIEW_ACTION_DENY, false);
})->with([
    'paid invoice' => [Mage_Sales_Model_Order_Invoice::STATE_PAID, 0],
    'open invoice' => [Mage_Sales_Model_Order_Invoice::STATE_OPEN, 1],
]);
