<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Customer
 */

declare(strict_types=1);

/**
 * @extends Mage_Eav_Model_Resource_Form_Attribute_Collection<Mage_Customer_Model_Attribute>
 */
class Mage_Customer_Model_Resource_Form_Attribute_Collection extends Mage_Eav_Model_Resource_Form_Attribute_Collection
{
    /**
     * Current module pathname
     */
    #[\Override]
    protected string $_moduleName = 'customer';

    /**
     * Current EAV entity type code
     */
    #[\Override]
    protected string $_entityTypeCode = 'customer';

    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->_init('eav/attribute', 'customer/form_attribute');
    }

    /**
     * Get EAV website table
     *
     * Get table, where website-dependent attribute parameters are stored.
     * If realization doesn't demand this functionality, let this function just return null
     */
    #[\Override]
    protected function _getEavWebsiteTable(): ?string
    {
        return $this->getTable('customer/eav_attribute_website');
    }
}
