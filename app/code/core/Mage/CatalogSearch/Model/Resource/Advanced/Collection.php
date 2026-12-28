<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

declare(strict_types=1);

/**
 * @phpstan-import-type SearchCondition from Mage_CatalogSearch_Model_Resource_Advanced
 */
class Mage_CatalogSearch_Model_Resource_Advanced_Collection extends Mage_Catalog_Model_Resource_Product_Collection
{
    /**
     * Add not indexable fields to search
     *
     * @param array<string, array<int|string, SearchCondition>> $fields the conditions by table and attribute
     */
    public function addFieldsToFilter(array $fields): static
    {
        if ($fields !== []) {
            $previousSelect = null;
            $conn = $this->getConnection();
            foreach ($fields as $table => $conditions) {
                foreach ($conditions as $attributeId => $conditionValue) {
                    $select = $conn->select();
                    $select->from(['t1' => $table], 'entity_id');
                    $conditionData = [];

                    if (!is_numeric($attributeId)) {
                        $field = $conn->quoteIdentifier(['t1', (string) $attributeId]);
                    } else {
                        $storeId = $this->getStoreId();
                        $onCondition = 't1.entity_id = t2.entity_id'
                                . ' AND t1.attribute_id = t2.attribute_id'
                                . ' AND t2.store_id=?';

                        $select->joinLeft(
                            ['t2' => $table],
                            $conn->quoteInto($onCondition, $storeId),
                            [],
                        );
                        $select->where('t1.store_id = ?', 0);
                        $select->where('t1.attribute_id = ?', $attributeId);

                        if (array_key_exists('price_index', $this->getSelect()->getPart(Maho\Db\Select::FROM))) {
                            $select->where('t1.entity_id = price_index.entity_id');
                        }

                        $field = $this->getConnection()->getIfNullSql('t2.value', 't1.value');
                    }

                    if (is_array($conditionValue)) {
                        if (isset($conditionValue['in'])) {
                            $conditionData[] = ['in' => $conditionValue['in']];
                        } elseif (isset($conditionValue['in_set'])) {
                            $conditionParts = [];
                            foreach ($conditionValue['in_set'] as $value) {
                                $conditionParts[] = ['finset' => $value];
                            }
                            $conditionData[] = $conditionParts;
                        } elseif (isset($conditionValue['like'])) {
                            $conditionData[] = ['like' => $conditionValue['like']];
                        } elseif (isset($conditionValue['from']) && isset($conditionValue['to'])) {
                            $invalidDateMessage = Mage::helper('catalogsearch')->__('Specified date is invalid.');
                            if ($conditionValue['from']) {
                                if (!Mage_Core_Model_Locale::isValidDate($conditionValue['from'])) {
                                    Mage::throwException($invalidDateMessage);
                                }
                                if (!is_numeric($conditionValue['from'])) {
                                    $conditionValue['from'] = Mage::app()->getLocale()->storeToUtc(null, $conditionValue['from'])->format(Mage_Core_Model_Locale::DATETIME_FORMAT);
                                    if (!$conditionValue['from']) {
                                        $conditionValue['from'] = Mage::app()->getLocale()->formatDateForDb('now');
                                    }
                                }
                                $conditionData[] = ['gteq' => $conditionValue['from']];
                            }
                            if ($conditionValue['to']) {
                                if (!Mage_Core_Model_Locale::isValidDate($conditionValue['to'])) {
                                    Mage::throwException($invalidDateMessage);
                                }
                                if (!is_numeric($conditionValue['to'])) {
                                    $conditionValue['to'] = Mage::app()->getLocale()->storeToUtc(null, $conditionValue['to'])->format(Mage_Core_Model_Locale::DATETIME_FORMAT);
                                    if (!$conditionValue['to']) {
                                        $conditionValue['to'] = Mage::app()->getLocale()->formatDateForDb('now');
                                    }
                                }
                                $conditionData[] = ['lteq' => $conditionValue['to']];
                            }
                        }
                    } else {
                        $conditionData[] = ['eq' => $conditionValue];
                    }

                    foreach ($conditionData as $data) {
                        $select->where($conn->prepareSqlCondition($field, $data));
                    }

                    if (!is_null($previousSelect)) {
                        $select->where('t1.entity_id IN (?)', new Maho\Db\Expr((string) $previousSelect));
                    }
                    $previousSelect = $select;
                }
            }
            if (isset($select)) {
                $this->addFieldToFilter('entity_id', ['in' => new Maho\Db\Expr((string) $select)]);
            }
        }

        return $this;
    }

}
