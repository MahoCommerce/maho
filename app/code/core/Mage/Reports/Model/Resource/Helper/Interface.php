<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Reports
 */

declare(strict_types=1);

/**
 * @phpstan-import-type InsertRow from \Maho\Db\Adapter\AdapterInterface
 */
interface Mage_Reports_Model_Resource_Helper_Interface
{
    /**
     * Insert the row $data in $mainTable, or update the row that has the same unique key
     *
     * @param InsertRow $data
     * @param list<string> $matchFields
     */
    public function mergeVisitorProductIndex(string $mainTable, array $data, array $matchFields): int;

    /**
     * Update rating position
     *
     * @param string $type day|month|year
     * @param string $column
     * @param string $mainTable
     * @param string $aggregationTable
     * @return Mage_Core_Model_Resource_Helper_Abstract
     */
    public function updateReportRatingPos($type, $column, $mainTable, $aggregationTable);
}
