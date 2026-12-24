<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

/**
 * @phpstan-import-type PaypalOrder from Maho_Paypal_Model_Api_Client
 *
 * Failsafe handler for CHECKOUT.ORDER.APPROVED webhook.
 *
 * If the buyer approved payment in the PayPal popup but the browser died
 * before the JS onApprove callback could call approveOrderAction, this
 * handler captures/authorizes the PayPal order and places the Mage order.
 */
class Maho_Paypal_Model_Webhook_Handler_OrderApproved extends Maho_Paypal_Model_Webhook_Handler_AbstractHandler
{
    #[\Override]
    public function handle(array $payload): void
    {
        $resource = $payload['resource'] ?? [];
        $paypalOrderId = $resource['id'] ?? '';

        if (!$paypalOrderId) {
            $this->_log('OrderApproved: missing order ID in payload');
            return;
        }

        if (!$this->_acquireLock($paypalOrderId)) {
            $this->_log("OrderApproved: could not acquire lock for {$paypalOrderId}, another process is handling it");
            return;
        }

        try {
            // If a Mage order already exists, the JS flow succeeded
            $existingOrder = $this->_loadOrderByPaypalOrderId($paypalOrderId);
            if ($existingOrder) {
                $this->_log("OrderApproved: Mage order {$existingOrder->getIncrementId()} already exists, skipping");
                return;
            }

            $quote = $this->_findQuoteByPaypalOrderId($paypalOrderId);
            if (!$quote) {
                $this->_log("OrderApproved: no active quote found for PayPal order {$paypalOrderId}");
                return;
            }

            $methodCode = $quote->getPayment()->getMethod()
                ?: Maho_Paypal_Model_Config::METHOD_STANDARD_CHECKOUT;

            /** @var Maho_Paypal_Model_Config $config */
            $config = Mage::getModel('paypal/config');
            $intent = $config->getNewPaymentAction($methodCode, (int) $quote->getStoreId());

            /** @var Maho_Paypal_Model_Api_Client $client */
            $client = Mage::getModel('paypal/api_client', ['store_id' => (int) $quote->getStoreId()]);

            /** @var Maho_Paypal_Helper_Data $helper */
            $helper = Mage::helper('paypal');

            // Prepare and validate the quote BEFORE capturing, so an unplaceable
            // quote (e.g. missing shipping method) fails before money moves.
            $paypalResult = $client->getOrder($paypalOrderId);
            $helper->prepareQuoteForPaypalOrder($quote, $paypalResult, $methodCode);

            try {
                if (($paypalResult['status'] ?? '') === 'COMPLETED') {
                    // The buyer has already paid: an earlier delivery failed after the payment
                    $helper->assertPaypalOrderMatchesQuoteOrOrder($paypalResult, $quote);
                    $this->_assertPaymentSucceeded($paypalResult, $intent);
                } else {
                    $paypalResult = $intent === Maho_Paypal_Model_Config::PAYMENT_ACTION_CAPTURE
                        ? $client->captureOrder($paypalOrderId)
                        : $client->authorizeOrder($paypalOrderId);
                }
            } catch (Maho_Paypal_Model_Api_Exception $e) {
                if (!$e->isInstrumentDeclined()) {
                    throw $e;
                }
                // A retry of the webhook declines again: only the buyer can choose another funding source
                $this->_log("OrderApproved: PayPal declined the funding source of {$paypalOrderId}");
                return;
            }

            $status = $paypalResult['status'] ?? '';
            if (!in_array($status, ['COMPLETED', 'APPROVED'])) {
                $this->_log("OrderApproved: unexpected status '{$status}' after capture/authorize for {$paypalOrderId}");
                return;
            }

            $this->_placeOrderFromPaypalResult($quote, $paypalResult, $methodCode, $intent);
            $this->_log("OrderApproved: placed order from webhook for PayPal order {$paypalOrderId}");
        } finally {
            $this->_releaseLock($paypalOrderId);
        }
    }

    /**
     * A completed PayPal order can hold a declined payment
     *
     * @param PaypalOrder $paypalResult
     */
    protected function _assertPaymentSucceeded(array $paypalResult, string $intent): void
    {
        $payments = $paypalResult['purchase_units'][0]['payments'] ?? [];
        $isPaid = $intent === Maho_Paypal_Model_Config::PAYMENT_ACTION_CAPTURE
            ? ($payments['captures'][0]['status'] ?? '') === 'COMPLETED'
            : in_array($payments['authorizations'][0]['status'] ?? '', ['CREATED', 'CAPTURED'], true);
        if (!$isPaid) {
            Mage::throwException("The PayPal order has no successful payment for the payment action '{$intent}'.");
        }
    }
}
