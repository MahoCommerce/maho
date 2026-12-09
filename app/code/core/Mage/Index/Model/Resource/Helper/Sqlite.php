<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

class Mage_Index_Model_Resource_Helper_Sqlite extends Mage_Core_Model_Resource_Helper_Sqlite
{
    /**
     * Insert data from select statement
     *
     * @param list<string> $columns
     */
    public function insertData(Mage_Index_Model_Resource_Abstract $object, Maho\Db\Select $select, string $destTable, array $columns, bool $readToIndex): Mage_Index_Model_Resource_Abstract
    {
        return $object->insertFromSelect($select, $destTable, $columns, $readToIndex);
    }
}
