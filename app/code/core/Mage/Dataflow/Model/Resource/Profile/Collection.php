<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Dataflow
 */

declare(strict_types=1);

class Mage_Dataflow_Model_Resource_Profile_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Define resource model and model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('dataflow/profile');
    }

    /**
     * Filter collection by the store with the ID $storeId and by the admin store
     */
    public function addStoreFilter(int $storeId): static
    {
        $this->getSelect()
            ->where('main_table.store_id IN (?)', [0, $storeId]);
        return $this;
    }
}
