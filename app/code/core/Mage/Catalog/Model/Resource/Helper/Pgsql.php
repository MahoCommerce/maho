<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

class Mage_Catalog_Model_Resource_Helper_Pgsql extends Mage_Eav_Model_Resource_Helper_Pgsql
{
    /**
     * Getting condition COALESCE(f1,f2) IS NOT Null
     */
    public function getIsNullNotNullCondition(string $field1, string $field2): string
    {
        return sprintf('%s IS NOT NULL', $this->_getReadAdapter()->getIfNullSql($field1, $field2));
    }
}
