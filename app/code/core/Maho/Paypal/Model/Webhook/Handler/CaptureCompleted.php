<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

class Maho_Paypal_Model_Webhook_Handler_CaptureCompleted extends Maho_Paypal_Model_Webhook_Handler_AbstractHandler
{
    #[\Override]
    public function handle(array $payload): void
    {
        $resource = $payload['resource'] ?? [];
        $captureId = $resource['id'] ?? '';
        $amount = (float) ($resource['amount']['value'] ?? 0);

        $order = $this->_findOrder($payload);
        if (!$order) {
            $this->_log("CaptureCompleted: order not found for capture {$captureId}");
            return;
        }

        $isNew = Mage::getService('sales/order')->withOrderLock(
            (int) $order->getId(),
            fn(): bool => $this->_registerCapture((int) $order->getId(), $captureId, $amount),
        );

        $this->_log($isNew
            ? "CaptureCompleted: processed for order {$order->getIncrementId()}"
            : "CaptureCompleted: capture {$captureId} already registered for order {$order->getIncrementId()}, skipping");
    }

    /**
     * Register the capture in one transaction, because an observer of the paid invoice can already save data, such as
     * a new gift card. Return false when the order already has this capture, for example from the order placement.
     */
    protected function _registerCapture(int $orderId, string $captureId, float $amount): bool
    {
        $order = Mage::getModel('sales/order');
        $resource = $order->getResource();
        $resource->beginTransaction();
        try {
            // Another request can have changed the order. In the transaction, this reads the write connection.
            $order->load($orderId);
            $payment = $order->getPayment();
            $isNew = !$payment->lookupTransaction($captureId);
            if ($isNew) {
                $payment->setAdditionalInformation('paypal_capture_id', $captureId);
                $payment->setTransactionId($captureId);
                $payment->setIsTransactionClosed(true);
                $payment->registerCaptureNotification($amount);
                $order->save();
                $payment->getCreatedInvoice()?->save();
            }
            $resource->commit();
        } catch (Throwable $e) {
            $resource->rollBack();
            throw $e;
        }

        return $isNew;
    }
}
