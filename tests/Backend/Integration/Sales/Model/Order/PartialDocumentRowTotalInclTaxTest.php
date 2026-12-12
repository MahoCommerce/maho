<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('splits the row total with tax of an item over its partial invoices and credit memos with no cent lost', function (float $rowTotal, array $shares): void {
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->beginTransaction();
    try {
        $order = Mage::getModel('sales/order')->setStoreId(1)->setIncrementId('row-incl-tax-' . uniqid())
            ->setState(Mage_Sales_Model_Order::STATE_PROCESSING)->setBaseCurrencyCode('USD')->setOrderCurrencyCode('USD')
            ->setBaseToOrderRate(1.0)->setSubtotal($rowTotal)->setBaseSubtotal($rowTotal)
            ->setSubtotalInclTax($rowTotal)->setBaseSubtotalInclTax($rowTotal)
            ->setGrandTotal($rowTotal)->setBaseGrandTotal($rowTotal);
        $order->setPayment(Mage::getModel('sales/order_payment')->setMethod('checkmo'));
        $order->addItem(Mage::getModel('sales/order_item')->setSku('row-incl-tax-' . uniqid())->setProductType('simple')
            ->setQtyOrdered(3)->setPrice($rowTotal / 3)->setBasePrice($rowTotal / 3)
            ->setPriceInclTax($rowTotal / 3)->setBasePriceInclTax($rowTotal / 3)
            ->setRowTotal($rowTotal)->setBaseRowTotal($rowTotal)
            ->setRowTotalInclTax($rowTotal)->setBaseRowTotalInclTax($rowTotal));
        $order->save();
        $orderId = (int) $order->getId();
        $itemId = (int) $order->getAllItems()[0]->getId();
        $documents = Mage::getService('sales/order_document');

        $invoiced = [];
        $refunded = [];
        for ($unit = 0; $unit < 3; $unit++) {
            $invoice = $documents->invoice(
                Mage::getModel('sales/order')->load($orderId),
                [$itemId => 1],
                captureCase: Mage_Sales_Model_Order_Invoice::CAPTURE_OFFLINE,
                sendEmail: false,
            );
            $invoiced[] = [(float) $invoice->getAllItems()[0]->getRowTotalInclTax(), (float) $invoice->getAllItems()[0]->getBaseRowTotalInclTax()];
        }
        for ($unit = 0; $unit < 3; $unit++) {
            $creditmemo = $documents->refund(
                Mage::getModel('sales/order')->load($orderId),
                ['qtys' => [$itemId => 1]],
                offlineRefund: true,
                sendEmail: false,
            );
            $refunded[] = [(float) $creditmemo->getAllItems()[0]->getRowTotalInclTax(), (float) $creditmemo->getAllItems()[0]->getBaseRowTotalInclTax()];
        }

        $expected = array_map(static fn(float $share): array => [$share, $share], $shares);
        expect($invoiced)->toBe($expected)
            ->and($refunded)->toBe($expected);
    } finally {
        $connection->rollBack();
    }
})->with([
    'three units at 10.00' => [10.0, [3.33, 3.34, 3.33]],
    'three units at 20.00' => [20.0, [6.67, 6.66, 6.67]],
]);
