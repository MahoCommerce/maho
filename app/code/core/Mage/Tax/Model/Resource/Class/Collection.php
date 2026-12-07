<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tax
 */

declare(strict_types=1);

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Mage_Tax_Model_Class>
 */
class Mage_Tax_Model_Resource_Class_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('tax/class');
    }

    /**
     * Add class type filter to result
     *
     * @param string $classTypeId
     * @return $this
     */
    public function setClassTypeFilter(?string $classTypeId): static
    {
        return $this->addFieldToFilter('main_table.class_type', $classTypeId);
    }

    #[\Override]
    public function toOptionArray(): array
    {
        return $this->_toOptionArray('class_id', 'class_name');
    }

    /**
     * Retrieve option hash
     *
     * @return array<int, ?string>
     */
    #[\Override]
    public function toOptionHash(): array
    {
        $hash = [];
        foreach ($this as $class) {
            $hash[(int) $class->getId()] = $class->getClassName();
        }
        return $hash;
    }
}
