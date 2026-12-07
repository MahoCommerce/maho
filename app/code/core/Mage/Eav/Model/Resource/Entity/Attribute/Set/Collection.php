<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

class Mage_Eav_Model_Resource_Entity_Attribute_Set_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('eav/entity_attribute_set');
    }

    /**
     * Add filter by entity type id to collection
     *
     * @param int $typeId
     * @return $this
     */
    public function setEntityTypeFilter(float|int|string|null $typeId): static
    {
        return $this->addFieldToFilter('entity_type_id', $typeId);
    }

    /**
     * @return list<array{value: mixed, label: mixed}>
     */
    #[\Override]
    public function toOptionArray(): array
    {
        return parent::_toOptionArray('attribute_set_id', 'attribute_set_name');
    }

    /**
     * Convert collection items to select options hash array
     *
     * @return array<int|string, string> The set names by set ID
     */
    #[\Override]
    public function toOptionHash(): array
    {
        return parent::_toOptionHash('attribute_set_id', 'attribute_set_name');
    }
}
