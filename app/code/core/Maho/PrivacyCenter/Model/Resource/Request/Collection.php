<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PrivacyCenter
 */

declare(strict_types=1);

use Maho_PrivacyCenter_Model_Request as Request;

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Maho_PrivacyCenter_Model_Request>
 */
class Maho_PrivacyCenter_Model_Resource_Request_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('privacycenter/request');
    }

    /**
     * Keep the confirmed requests that the store did not answer yet.
     */
    public function addOpenFilter(): static
    {
        return $this->addFieldToFilter('main_table.status', ['in' => [Request::STATUS_CONFIRMED, Request::STATUS_PROCESSING]]);
    }

    /**
     * Keep the open requests whose answer is due before $deadline, a UTC date and time.
     */
    public function addDueBeforeFilter(DateTimeInterface $deadline): static
    {
        $confirmedBefore = DateTimeImmutable::createFromInterface($deadline)
            ->modify(sprintf('-%d days', Maho_PrivacyCenter_Helper_Data::RESPONSE_DAYS));
        return $this->addOpenFilter()
            ->addFieldToFilter('main_table.confirmed_at', ['lt' => $confirmedBefore->format(Mage_Core_Model_Locale::DATETIME_FORMAT)]);
    }

    /**
     * Keep the confirmed erasures that wait for the approval of a user, in the stores that need one.
     */
    public function addAwaitingApprovalFilter(): static
    {
        $helper = Mage::helper('privacycenter');
        $storeIds = [];
        foreach (Mage::app()->getStores(true) as $store) {
            if ($helper->isErasureApprovalRequired($store)) {
                $storeIds[] = (int) $store->getId();
            }
        }
        if ($storeIds === []) {
            $this->getSelect()->where('1 = 0');
            return $this;
        }
        return $this->addFieldToFilter('main_table.type', Request::TYPE_ERASURE)
            ->addFieldToFilter('main_table.status', Request::STATUS_CONFIRMED)
            ->addFieldToFilter('main_table.approved_at', ['null' => true])
            ->addFieldToFilter('main_table.store_id', ['in' => $storeIds]);
    }
}
