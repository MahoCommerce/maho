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

    /**
     * Events that place an order. A second attempt would first need a new check of the cart and of the payment, so
     * Maho handles these events only once.
     */
    protected const array NOT_RETRIED = ['CHECKOUT.ORDER.APPROVED', 'CHECKOUT.ORDER.COMPLETED'];

    /**
     * Seconds after which an event that is still in progress has lost its process, for example in a PHP fatal error.
     */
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
            $event = $this->_retryEventRecord($eventId);
        }
        if ($event === null) {
            Mage::log("Duplicate webhook event: {$eventId}", Mage::LOG_INFO, 'paypal.log');
            return;
        }

        /** @var Maho_Paypal_Model_Resource_Webhook_Event $resource */
        $resource = Mage::getResourceSingleton('paypal/webhook_event');
        try {
            $handlerClass = self::HANDLER_MAP[$eventType] ?? null;
            if (!$handlerClass) {
                Mage::log("No handler for webhook event type: {$eventType}", Mage::LOG_INFO, 'paypal.log');
                $resource->finish($event, 'skipped');
                return;
            }

            $handler = Mage::getModel($handlerClass);
            $handler->handle($payload);

            $resource->finish($event, 'processed', ['payload' => null]);
        } catch (\Throwable $e) {
            $resource->finish($event, 'error', ['error_message' => $e->getMessage()]);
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
     * Return the record of an event that PayPal sends again after a delivery that failed, or null when Maho
     * already handled the event.
     *
     * @throws RuntimeException when another delivery handles the event now. PayPal sends the event again later,
     *                          so the event is not lost if that delivery fails.
     */
    protected function _retryEventRecord(string $eventId): ?Maho_Paypal_Model_Webhook_Event
    {
        /** @var Maho_Paypal_Model_Resource_Webhook_Event $resource */
        $resource = Mage::getResourceSingleton('paypal/webhook_event');
        $start = $resource->startRetry($eventId, self::PROCESSING_TIMEOUT);

        /** @var Maho_Paypal_Model_Webhook_Event $event */
        $event = Mage::getModel('paypal/webhook_event');
        $resource->loadCurrent($event, $eventId);
        // A later attempt can have started since
        if ($start !== null && $event->getStatus() === 'processing' && $event->getProcessedAt() === $start) {
            return $event;
        }
        if (in_array($event->getStatus(), ['processed', 'skipped'], true)) {
            return null;
        }

        throw new RuntimeException("PayPal webhook event {$eventId} is already in progress");
    }
}
