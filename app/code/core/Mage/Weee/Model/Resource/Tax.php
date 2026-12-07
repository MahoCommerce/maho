<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Weee
 */

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Weee_Model_Resource_Tax extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('weee/tax', 'value_id');
    }

    /**
     * Fetch one
     *
     * @return string
     */
    public function fetchOne(Maho\Db\Select|string $select): ?string
    {
        return $this->_getReadAdapter()->fetchOne($select);
    }

    /**
     * Fetch column
     *
     * @return list<DbValue>
     */
    public function fetchCol(Maho\Db\Select|string $select): array
    {
        return $this->_getReadAdapter()->fetchCol($select);
    }

    /**
     * Update discount percents
     *
     * @return $this
     */
    public function updateDiscountPercents(): static
    {
        return $this->_updateDiscountPercents();
    }

    /**
     * Update products discount persent
     *
     * @return $this
     */
    public function updateProductsDiscountPercent(Mage_Catalog_Model_Product|Mage_Catalog_Model_Product_Condition_Interface|int $condition): static
    {
        return $this->_updateDiscountPercents($condition);
    }

    /**
     * Update tax percents for WEEE based on products condition
     *
     * @return $this
     */
    protected function _updateDiscountPercents(Mage_Catalog_Model_Product|Mage_Catalog_Model_Product_Condition_Interface|int|null $productCondition = null): static
    {
        $now     = strtotime(Mage::app()->getLocale()->nowUtc());
        $adapter = $this->_getWriteAdapter();

        $select  = $this->_getReadAdapter()->select();
        $select->from(['data' => $this->getTable('catalogrule/rule_product')]);

        $deleteCondition = '';
        if ($productCondition) {
            if ($productCondition instanceof Mage_Catalog_Model_Product) {
                $select->where('product_id = ?', (int) $productCondition->getId());
                $deleteCondition = $adapter->quoteInto('entity_id=?', (int) $productCondition->getId());
            } elseif ($productCondition instanceof Mage_Catalog_Model_Product_Condition_Interface) {
                $productCondition = $productCondition->getIdsSelect($adapter)->__toString();
                $select->where("product_id IN ({$productCondition})");
                $deleteCondition = "entity_id IN ({$productCondition})";
            } else {
                $select->where('product_id = ?', (int) $productCondition);
                $deleteCondition = $adapter->quoteInto('entity_id = ?', (int) $productCondition);
            }
        }
        $select->where('(from_time <= ? OR from_time = 0)', $now)
               ->where('(to_time >= ? OR to_time = 0)', $now);
        $adapter->beginTransaction();
        try {
            $adapter->delete($this->getTable('weee/discount'), $deleteCondition);

            $select->order(['data.website_id', 'data.customer_group_id', 'data.product_id', 'data.sort_order']);

            $data = $this->_getReadAdapter()->query($select);

            $productData = [];
            $stops       = [];
            $prevKey     = false;
            while ($row = $data->fetch()) {
                $key = "{$row['product_id']}-{$row['website_id']}-{$row['customer_group_id']}";
                if (isset($stops[$key])) {
                    continue;
                }

                if ($prevKey && ($prevKey != $key)) {
                    foreach ($productData as $product) {
                        $adapter->insert($this->getTable('weee/discount'), $product);
                    }
                    $productData = [];
                }
                if ($row['action_operator'] == 'by_percent') {
                    if (isset($productData[$key])) {
                        $productData[$key]['value'] -= $productData[$key]['value'] / 100 * $row['action_amount'];
                    } else {
                        $productData[$key] = [
                            'entity_id'         => $row['product_id'],
                            'customer_group_id' => $row['customer_group_id'],
                            'website_id'        => $row['website_id'],
                            'value'             => 100 - max(0, min(100, $row['action_amount'])),
                        ];
                    }
                }

                if ($row['action_stop']) {
                    $stops[$key] = true;
                }
                $prevKey = $key;
            }
            foreach ($productData as $product) {
                $adapter->insert($this->getTable('weee/discount'), $product);
            }
            $adapter->commit();
        } catch (Throwable $e) {
            $adapter->rollBack();
            throw $e;
        }

        return $this;
    }

    /**
     * Retrieve product discount percent
     *
     * @return string
     */
    public function getProductDiscountPercent(int $productId, int $websiteId, int $customerGroupId): ?string
    {
        $select = $this->_getReadAdapter()->select();
        $select->from($this->getTable('weee/discount'), 'value')
            ->where('website_id = ?', (int) $websiteId)
            ->where('entity_id = ?', (int) $productId)
            ->where('customer_group_id = ?', (int) $customerGroupId);

        return $this->_getReadAdapter()->fetchOne($select);
    }
}
