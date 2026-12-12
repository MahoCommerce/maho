<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('splits the row total with tax of an item over its partial invoices and credit memos with no cent lost', function (float $rowTotalInclTax, float $rowTotal): void {
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $connection->beginTransaction();
    try {
        $order = Mage::getModel('sales/order')->setStoreId(1)->setIncrementId('row-incl-tax-' . uniqid())
            ->setState(Mage_Sales_Model_Order::STATE_PROCESSING)->setBaseCurrencyCode('USD')->setOrderCurrencyCode('USD')
            ->setBaseToOrderRate(1.0)->setSubtotal($rowTotal)->setBaseSubtotal($rowTotal)
            ->setSubtotalInclTax($rowTotalInclTax)->setBaseSubtotalInclTax($rowTotalInclTax)
            ->setGrandTotal($rowTotalInclTax)->setBaseGrandTotal($rowTotalInclTax);
        $order->setPayment(Mage::getModel('sales/order_payment')->setMethod('checkmo'));
        $order->addItem(Mage::getModel('sales/order_item')->setSku('row-incl-tax-' . uniqid())->setProductType('simple')
            ->setQtyOrdered(3)->setPrice($rowTotal / 3)->setBasePrice($rowTotal / 3)
            ->setPriceInclTax($rowTotalInclTax / 3)->setBasePriceInclTax($rowTotalInclTax / 3)
            ->setRowTotal($rowTotal)->setBaseRowTotal($rowTotal)
            ->setRowTotalInclTax($rowTotalInclTax)->setBaseRowTotalInclTax($rowTotalInclTax));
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
            $item = $invoice->getAllItems()[0];
            $invoiced[] = [(float) $item->getRowTotal(), (float) $item->getRowTotalInclTax(), (float) $item->getBaseRowTotalInclTax()];
        }
        for ($unit = 0; $unit < 3; $unit++) {
            $creditmemo = $documents->refund(
                Mage::getModel('sales/order')->load($orderId),
                ['qtys' => [$itemId => 1]],
                offlineRefund: true,
                sendEmail: false,
            );
            $item = $creditmemo->getAllItems()[0];
            $refunded[] = [(float) $item->getRowTotal(), (float) $item->getRowTotalInclTax(), (float) $item->getBaseRowTotalInclTax()];
        }

        foreach ([$invoiced, $refunded] as $documents) {
            expect(round(array_sum(array_column($documents, 0)), 2))->toBe($rowTotal)
                ->and(round(array_sum(array_column($documents, 1)), 2))->toBe($rowTotalInclTax)
                ->and(round(array_sum(array_column($documents, 2)), 2))->toBe($rowTotalInclTax);
            if ($rowTotal === $rowTotalInclTax) {
                expect(array_column($documents, 1))->toBe(array_column($documents, 0));
            }
        }
    } finally {
        $connection->rollBack();
    }
})->with([
    'three units at 10.00 with no tax' => [10.0, 10.0],
    'three units at 20.00 with no tax' => [20.0, 20.0],
    'three units at 10.00 with 20% tax' => [10.0, 8.33],
]);
