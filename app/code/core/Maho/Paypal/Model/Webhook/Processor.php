<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

/**
 * @phpstan-import-type WebhookEvent from Maho_Paypal_Model_Webhook_Handler_AbstractHandler
 */
class Maho_Paypal_Model_Webhook_Processor
{
    protected const array HANDLER_MAP = [
        'CHECKOUT.ORDER.APPROVED'        => 'paypal/webhook_handler_orderApproved',
        'CHECKOUT.ORDER.COMPLETED'       => 'paypal/webhook_handler_orderCompleted',
        'PAYMENT.CAPTURE.COMPLETED'      => 'paypal/webhook_handler_captureCompleted',
        'PAYMENT.CAPTURE.PENDING'        => 'paypal/webhook_handler_capturePending',
        'PAYMENT.CAPTURE.DECLINED'       => 'paypal/webhook_handler_captureDeclined',
        'PAYMENT.CAPTURE.REFUNDED'       => 'paypal/webhook_handler_captureRefunded',
        'PAYMENT.CAPTURE.REVERSED'       => 'paypal/webhook_handler_captureReversed',
        'PAYMENT.AUTHORIZATION.CREATED'  => 'paypal/webhook_handler_authorizationCreated',
        'PAYMENT.AUTHORIZATION.VOIDED'   => 'paypal/webhook_handler_authorizationVoided',
        'CUSTOMER.DISPUTE.CREATED'       => 'paypal/webhook_handler_disputeCreated',
        'CUSTOMER.DISPUTE.UPDATED'       => 'paypal/webhook_handler_disputeUpdated',
        'CUSTOMER.DISPUTE.RESOLVED'      => 'paypal/webhook_handler_disputeResolved',
        'VAULT.PAYMENT-TOKEN.CREATED'    => 'paypal/webhook_handler_vaultTokenCreated',
        'VAULT.PAYMENT-TOKEN.DELETED'    => 'paypal/webhook_handler_vaultTokenDeleted',
    ];

    /** Events that place an order. A second attempt must first check the cart and the payment again. */
    protected const array NOT_RETRIED = ['CHECKOUT.ORDER.APPROVED', 'CHECKOUT.ORDER.COMPLETED'];

    /** Seconds after which an event that is still in progress has lost its process, for example in a PHP fatal error. */
    protected const int PROCESSING_TIMEOUT = 3600;

    /**
     * @param WebhookEvent $payload
     */
    public function process(array $payload): void
    {
        $eventId = $payload['id'] ?? '';
        $eventType = $payload['event_type'] ?? '';

        if (!$eventId || !$eventType) {
            Mage::log('Invalid webhook payload: missing id or event_type', Mage::LOG_WARNING, 'paypal.log');
            return;
        }

        $event = $this->_createEventRecord($payload);
        if ($event === null && !in_array($eventType, self::NOT_RETRIED, true)) {
            $event = $this->_retryEventRecord($payload);
        }
        if ($event === null) {
            Mage::log("Duplicate webhook event: {$eventId}", Mage::LOG_INFO, 'paypal.log');
            return;
        }

        try {
            $handlerClass = self::HANDLER_MAP[$eventType] ?? null;
            if (!$handlerClass) {
                Mage::log("No handler for webhook event type: {$eventType}", Mage::LOG_INFO, 'paypal.log');
                $event->setStatus('skipped')->save();
                return;
            }

            $handler = Mage::getModel($handlerClass);
            $handler->handle($payload);

            $event->setStatus('processed');
            $event->setPayload(null);
            $event->setProcessedAt(Mage::app()->getLocale()->formatDateForDb('now'));
            $event->save();
        } catch (\Throwable $e) {
            $event->setStatus('error');
            $event->setErrorMessage($e->getMessage());
            $event->setProcessedAt(Mage::app()->getLocale()->formatDateForDb('now'));
            $event->save();
            throw $e;
        }
    }

    /**
     * Process a webhook payload without signature verification (for CLI simulate)
     *
     * @param WebhookEvent $payload
     */
    public function processUnsafe(array $payload): void
    {
        $this->process($payload);
    }

    /**
     * Attempt to create an event record, relying on the UNIQUE constraint
     * on paypal_event_id to handle concurrent duplicate deliveries.
     *
     * @param WebhookEvent $payload
     */
    protected function _createEventRecord(array $payload): ?Maho_Paypal_Model_Webhook_Event
    {
        /** @var Maho_Paypal_Model_Webhook_Event $event */
        $event = Mage::getModel('paypal/webhook_event');
        $event->setData([
            'paypal_event_id' => $payload['id'],
            'event_type'      => $payload['event_type'],
            'resource_type'   => $payload['resource_type'] ?? null,
            'resource_id'     => $payload['resource']['id'] ?? null,
            'summary'         => $payload['summary'] ?? null,
            'status'          => 'processing',
            'payload'         => Mage::helper('core')->jsonEncode($payload),
        ]);

        try {
            $event->save();
        } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) {
            return null;
        }

        return $event;
    }

    /**
     * Return a new record for an event that failed before, or null when Maho already handled the event.
     *
     * @param WebhookEvent $payload
     * @throws RuntimeException when another delivery handles the event now, so that PayPal sends it again
     */
    protected function _retryEventRecord(array $payload): ?Maho_Paypal_Model_Webhook_Event
    {
        /** @var Maho_Paypal_Model_Webhook_Event $previous */
        $previous = Mage::getModel('paypal/webhook_event')->load($payload['id'], 'paypal_event_id');
        $status = $previous->getStatus();
        if (in_array($status, ['processed', 'skipped'], true)) {
            return null;
        }

        $deadline = Mage::app()->getLocale()->formatDateForDb('-' . self::PROCESSING_TIMEOUT . ' seconds');
        if ($status === 'error' || ($status === 'processing' && $previous->getCreatedAt() < $deadline)) {
            // Two deliveries can both delete the record, but the unique key lets only one of them create the new one
            $previous->delete();
            $event = $this->_createEventRecord($payload);
            if ($event !== null) {
                return $event;
            }
        }

        throw new RuntimeException("PayPal webhook event {$payload['id']} is already in progress");
    }
}
