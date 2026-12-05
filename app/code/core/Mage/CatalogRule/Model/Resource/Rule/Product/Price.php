<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogRule
 */

class Mage_CatalogRule_Model_Resource_Rule_Product_Price extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalogrule/rule_product_price', 'rule_product_price_id');
    }

    /**
     * Apply price rule price to price index table
     *
     * @param array<string, string> $indexTable the index table, as [alias => table name]
     * @param list<string> $updateFields the array of fields for compare with rule price and update
     */
    public function applyPriceRuleToIndexTable(
        Maho\Db\Select $select,
        array $indexTable,
        string $entityId,
        string $customerGroupId,
        string $websiteId,
        array $updateFields,
        string $websiteDate,
    ): static {
        if (empty($updateFields)) {
            return $this;
        }

        $indexAlias = array_key_first($indexTable);

        // Note: $websiteDate, $entityId, $websiteId, $customerGroupId are trusted SQL column
        // references passed from callers (e.g. "ip.website_id"), not user-supplied values
        $select->join(['rp' => $this->getMainTable()], "rp.rule_date = {$websiteDate}", [])
               ->where("rp.product_id = {$entityId}")
               ->where("rp.website_id = {$websiteId}")
               ->where("rp.customer_group_id = {$customerGroupId}");

        if ($indexAlias !== null) {
            foreach ($updateFields as $priceField) {
                $priceCond = $this->_getWriteAdapter()->quoteIdentifier([$indexAlias, $priceField]);
                $priceExpr = $this->_getWriteAdapter()->getCheckSql("rp.rule_price < {$priceCond}", 'rp.rule_price', $priceCond);
                $select->columns([$priceField => $priceExpr]);
            }
        }

        $query = $select->crossUpdateFromSelect($indexTable);
        $this->_getWriteAdapter()->query($query);

        return $this;
    }
}
