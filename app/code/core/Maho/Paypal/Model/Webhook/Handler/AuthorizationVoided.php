<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

class Maho_Paypal_Model_Webhook_Handler_AuthorizationVoided extends Maho_Paypal_Model_Webhook_Handler_AbstractHandler
{
    #[\Override]
    public function handle(array $payload): void
    {
        $resource = $payload['resource'] ?? [];
        $authId = $resource['id'] ?? '';

        $order = $this->_findOrder($payload);
        if (!$order) {
            $this->_log("AuthorizationVoided: order not found for authorization {$authId}");
            return;
        }

        // The cancel asks PayPal to void an open authorization, and PayPal has already voided this one
        $authorization = $order->getPayment()->lookupTransaction($authId);
        if ($authorization) {
            $authorization->close();
        }

        $this->_cancelOrder($order);

        $order->addStatusHistoryComment("PayPal authorization voided: {$authId}");
        $order->save();

        $this->_log("AuthorizationVoided: processed for order {$order->getIncrementId()}");
    }
}
