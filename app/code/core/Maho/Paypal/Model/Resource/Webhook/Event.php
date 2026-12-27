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
     * Read the write connection, because a replica can be late
     */
    public function hasEvent(string $eventType, string $resourceId): bool
    {
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()
            ->from($this->getMainTable(), ['event_id'])
            ->where('event_type = ?', $eventType)
            ->where('resource_id = ?', $resourceId)
            ->limit(1);
        return (bool) $adapter->fetchOne($select);
    }
}
