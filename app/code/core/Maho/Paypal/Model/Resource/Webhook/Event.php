<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_Paypal
 */

declare(strict_types=1);

class Maho_Paypal_Model_Resource_Webhook_Event extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('paypal/webhook_event', 'event_id');
    }

    /**
     * Set a failed event back to "processing" for a new attempt, and return true. An event that is in progress for
     * more than $timeout seconds counts as failed. Only one of two deliveries at the same time gets true.
     */
    public function startRetry(string $paypalEventId, int $timeout): bool
    {
        $adapter = $this->_getWriteAdapter();
        $locale = Mage::app()->getLocale();
        // While a retry is in progress, processed_at holds its start
        $hasFailed = $adapter->quoteInto(
            "status = 'error' OR (status = 'processing' AND COALESCE(processed_at, created_at) < ?)",
            $locale->formatDateForDb("-{$timeout} seconds"),
        );

        return $adapter->update(
            $this->getMainTable(),
            ['status' => 'processing', 'error_message' => null, 'processed_at' => $locale->formatDateForDb('now')],
            ['paypal_event_id = ?' => $paypalEventId, $hasFailed],
        ) > 0;
    }

    /**
     * Load $event from the write connection, because a replica can lack the change of startRetry()
     */
    public function loadCurrent(Maho_Paypal_Model_Webhook_Event $event, string $paypalEventId): void
    {
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()->from($this->getMainTable())->where('paypal_event_id = ?', $paypalEventId);
        $event->setData($adapter->fetchRow($select) ?: []);
    }

    /**
     * Save the result of an attempt, unless a later attempt has started since
     *
     * @param array<string, mixed> $data
     */
    public function finish(Maho_Paypal_Model_Webhook_Event $event, string $status, array $data = []): void
    {
        $adapter = $this->_getWriteAdapter();
        $start = $event->getProcessedAt();
        $adapter->update(
            $this->getMainTable(),
            ['status' => $status, 'processed_at' => Mage::app()->getLocale()->formatDateForDb('now')] + $data,
            [
                'event_id = ?' => (int) $event->getId(),
                'status = ?' => 'processing',
                $start === null ? 'processed_at IS NULL' : $adapter->quoteInto('processed_at = ?', $start),
            ],
        );
    }
}
