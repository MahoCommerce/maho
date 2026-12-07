<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

class Mage_Core_Model_Resource_Design_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Core Design resource collection
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('core/design');
    }

    /**
     * Join store data to collection
     *
     * @return $this
     */
    public function joinStore(): static
    {
        return $this->join(
            ['cs' => 'core/store'],
            'cs.store_id = main_table.store_id',
            ['cs.name'],
        );
    }

    /**
     * Add date filter to collection
     *
     * @return $this
     */
    public function addDateFilter(DateTime|int|string|null $date = null): static
    {
        if (is_null($date)) {
            // date_from/date_to are admin-entered as store-local — compare in store TZ
            $date = Mage::app()->getLocale()->utcToStore()->format(Mage_Core_Model_Locale::DATETIME_FORMAT);
        } else {
            $date = Mage::app()->getLocale()->formatDateForDb($date);
        }

        $this->addFieldToFilter('date_from', ['lteq' => $date]);
        $this->addFieldToFilter('date_to', ['gteq' => $date]);
        return $this;
    }

    /**
     * Add store filter to collection
     *
     * @param array<int> $storeId
     */
    public function addStoreFilter(array $storeId): static
    {
        return $this->addFieldToFilter('store_id', ['in' => $storeId]);
    }
}
