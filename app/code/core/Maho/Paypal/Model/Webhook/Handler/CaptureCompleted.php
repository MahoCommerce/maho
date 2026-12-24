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

        $payment = $order->getPayment();

        // An observer of the paid invoice can already save data, such as a new gift card
        $orderResource = $order->getResource();
        $orderResource->beginTransaction();
        try {
            // Skip if this capture was already registered during order placement.
            // The lookup reads the write connection, because a replica can be late.
            if ($payment->lookupTransaction($captureId)) {
                $orderResource->commit();
                $this->_log("CaptureCompleted: capture {$captureId} already registered for order {$order->getIncrementId()}, skipping");
                return;
            }

            $payment->setAdditionalInformation('paypal_capture_id', $captureId);
            $payment->setTransactionId($captureId);
            $payment->setIsTransactionClosed(true);
            $payment->registerCaptureNotification($amount);
            $order->save();
            $payment->getCreatedInvoice()?->save();
            $orderResource->commit();
        } catch (Throwable $e) {
            $orderResource->rollBack();
            throw $e;
        }

        $this->_log("CaptureCompleted: processed for order {$order->getIncrementId()}");
    }
}
