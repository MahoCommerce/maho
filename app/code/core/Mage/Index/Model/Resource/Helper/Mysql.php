<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Index
 */

declare(strict_types=1);

class Mage_Index_Model_Resource_Helper_Mysql extends Mage_Core_Model_Resource_Helper_Mysql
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
