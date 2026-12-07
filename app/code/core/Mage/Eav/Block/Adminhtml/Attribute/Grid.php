<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Eav
 */

declare(strict_types=1);

class Mage_Eav_Block_Adminhtml_Attribute_Grid extends Mage_Eav_Block_Adminhtml_Attribute_Grid_Abstract
{
    #[\Override]
    protected function _prepareCollection(): static
    {
        /** @var Mage_Eav_Model_Entity_Type $entityType */
        $entityType = Mage::registry('current_entity_type');
        $this->setCollection(Mage::helper('eav')->getManagedAttributeCollection($entityType));
        return parent::_prepareCollection();
    }

    /**
     * The grid lists only the attributes that an admin added, so the System column is always No.
     */
    #[\Override]
    protected function _prepareColumns(): static
    {
        parent::_prepareColumns();
        $this->removeColumn('is_user_defined');
        return $this;
    }
}
