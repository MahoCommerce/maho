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

        $isNew = $this->_changeOrder($order, function () use ($order, $captureId, $amount): bool {
            $payment = $order->getPayment();
            // The order placement can already have this capture
            if ($payment->lookupTransaction($captureId)) {
                return false;
            }
            $payment->setAdditionalInformation('paypal_capture_id', $captureId);
            $payment->setTransactionId($captureId);
            $payment->setIsTransactionClosed(true);
            $payment->registerCaptureNotification($amount);
            $order->save();
            return true;
        });

        $this->_log($isNew
            ? "CaptureCompleted: processed for order {$order->getIncrementId()}"
            : "CaptureCompleted: capture {$captureId} already registered for order {$order->getIncrementId()}, skipping");
    }
}
