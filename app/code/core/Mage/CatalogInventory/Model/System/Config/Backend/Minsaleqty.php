<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogInventory
 */

class Mage_CatalogInventory_Model_System_Config_Backend_Minsaleqty extends Mage_Core_Model_Config_Data
{
    /**
     * Process data after load
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        // Without a saved value, the admin form gives the config.xml node or false.
        $value = $this->getValue();
        $value = is_scalar($value) || $value instanceof \Stringable ? (string) $value : '';
        $this->setValue(Mage::helper('cataloginventory/minsaleqty')->makeArrayFieldValue($value));
        return $this;
    }

    /**
     * Prepare data before save
     * @return $this
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        $value = $this->getValue();
        $value = Mage::helper('cataloginventory/minsaleqty')->makeStorableArrayFieldValue($value);
        $this->setValue($value);
        return $this;
    }
}
