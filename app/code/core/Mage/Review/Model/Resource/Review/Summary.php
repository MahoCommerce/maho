<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

declare(strict_types=1);

class Mage_Review_Model_Resource_Review_Summary extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('review/review_aggregate', 'entity_pk_value');
    }

    #[\Override]
    protected function _getLoadSelect(string $field, int|string $value, Mage_Core_Model_Abstract $object): \Maho\Db\Select
    {
        $select = parent::_getLoadSelect($field, $value, $object);
        $select->where('store_id = ?', (int) $object->getStoreId());
        return $select;
    }

    /**
     * Reaggregate all data by rating summary
     *
     * @param array<int, array<int|string, Mage_Rating_Model_Rating>> $summary
     */
    public function reAggregate(array $summary): static
    {
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()
            ->from(
                $this->getMainTable(),
                [
                    'primary_id' => new Maho\Db\Expr('MAX(primary_id)'),
                    'store_id',
                    'entity_pk_value',
                ],
            )
            ->group(['entity_pk_value', 'store_id']);
        foreach ($adapter->fetchAll($select) as $row) {
            if (isset($summary[$row['store_id']]) && isset($summary[$row['store_id']][$row['entity_pk_value']])) {
                $summaryItem = $summary[$row['store_id']][$row['entity_pk_value']];
                if ($summaryItem->getCount()) {
                    $ratingSummary = round($summaryItem->getSum() / $summaryItem->getCount());
                } else {
                    $ratingSummary = $summaryItem->getSum();
                }
            } else {
                $ratingSummary = 0;
            }
            $adapter->update(
                $this->getMainTable(),
                ['rating_summary' => $ratingSummary],
                $adapter->quoteInto('primary_id = ?', $row['primary_id']),
            );
        }
        return $this;
    }
}
