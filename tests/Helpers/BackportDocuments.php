<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

namespace Tests\Helpers;

use Mage;
use Mage_Core_Exception;
use Mage_Sales_Model_Order as Order;
use Mage_Sales_Model_Order_Creditmemo as Creditmemo;
use Mage_Sales_Model_Order_Invoice as Invoice;
use Mage_Sales_Model_Service_Order;

/**
 * The invoice and refund calls of the sales/order_document service of main, built on the 26.11 sales/order service
 * and the sales/service_order model that the 26.11 admin uses.
 */
final class BackportDocuments
{
    public function prepareInvoice(Order $order, array $qtys = []): Invoice
    {
        return $this->builder($order)->prepareInvoice($qtys);
    }

    public function buildInvoice(Order $order, array $qtys = []): Invoice
    {
        return $this->builder($order)->prepareInvoice($qtys);
    }

    public function invoice(
        Order $order,
        array $qtys = [],
        ?string $captureCase = null,
        ?string $comment = null,
        bool $notifyCustomer = false,
        bool $visibleOnFront = false,
        ?bool $sendEmail = null,
    ): Invoice {
        return Mage::getService('sales/order')->invoice($order, $qtys, $captureCase, $comment, $notifyCustomer);
    }

    public function buildCreditmemo(Order $order, array $data = [], ?Invoice $invoice = null): Creditmemo
    {
        $builder = $this->builder($order);
        return $invoice ? $builder->prepareInvoiceCreditmemo($invoice, $data) : $builder->prepareCreditmemo($data);
    }

    public function prepareCreditmemo(Order $order, array $data, ?array $backToStockItemIds = null, ?Invoice $invoice = null): Creditmemo
    {
        if (!$order->canCreditmemo()) {
            throw new Mage_Core_Exception('Order cannot be refunded (already fully refunded or not in a refundable state)');
        }
        $creditmemo = $this->buildCreditmemo($order, $data, $invoice);
        foreach ($creditmemo->getAllItems() as $creditmemoItem) {
            $orderItem = $creditmemoItem->getOrderItem();
            $creditmemoItem->setBackToStock($backToStockItemIds !== null
                && (isset($backToStockItemIds[(int) $orderItem->getId()]) || isset($backToStockItemIds[(int) $orderItem->getParentItemId()])));
        }
        return $creditmemo;
    }

    public function refund(
        Order $order,
        array $data,
        ?string $comment = null,
        bool $offlineRefund = true,
        ?array $backToStockItemIds = null,
        bool $notifyCustomer = false,
        bool $visibleOnFront = false,
        bool $sendEmail = false,
        ?Invoice $invoice = null,
        ?callable $beforeRegister = null,
    ): Creditmemo {
        if (isset($data['qtys'])) {
            $data['qtys'] = array_filter(array_map(floatval(...), $data['qtys']), fn(float $qty): bool => $qty !== 0.0);
            if ($data['qtys'] === []) {
                // prepareCreditmemo() refunds every item for an empty map, so give it a key that names no order item
                $data['qtys'] = [0 => 0.0];
                $data['shipping_amount'] ??= 0.0;
            }
        }
        $order->clearRefundDocumentCollections();
        $order->load((int) $order->getId());
        if ($invoice) {
            $invoice->clearItemsCollection();
            $invoice->load((int) $invoice->getId())->setOrder($order);
        }
        $creditmemo = $this->prepareCreditmemo($order, $data, $backToStockItemIds, $invoice);
        if ($beforeRegister !== null) {
            $beforeRegister($creditmemo);
        }
        if (!$offlineRefund && !$creditmemo->getInvoice()) {
            throw new Mage_Core_Exception('Cannot refund online: the credit memo has no invoice. Refund it offline.');
        }
        if ((float) $creditmemo->getBaseGrandTotal() <= 0 && !$creditmemo->getAllowZeroGrandTotal()) {
            throw new Mage_Core_Exception('Credit memo total must be greater than zero');
        }
        if ($comment) {
            $creditmemo->addComment($comment, $notifyCustomer, $visibleOnFront);
        }
        $creditmemo->setOfflineRequested($offlineRefund);
        $creditmemo->register();
        $transaction = Mage::getModel('core/resource_transaction')->addObject($creditmemo)->addObject($order);
        if ($creditmemo->getInvoice()) {
            $transaction->addObject($creditmemo->getInvoice());
        }
        $transaction->save();

        return $creditmemo;
    }

    private function builder(Order $order): Mage_Sales_Model_Service_Order
    {
        return Mage::getModel('sales/service_order', $order);
    }
}
