<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_PriceHistory
 */

declare(strict_types=1);

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Maho_PriceHistory_Model_Reference>
 */
class Maho_PriceHistory_Model_Resource_Reference_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('pricehistory/reference');
    }

    /**
     * Add the SKU, the type and the admin name of the product.
     */
    public function addProductData(): static
    {
        $nameAttribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'name');
        $this->getSelect()
            ->join(
                ['product' => $this->getTable('catalog/product')],
                'product.entity_id = main_table.product_id',
                ['sku' => 'product.sku', 'type_id' => 'product.type_id'],
            )
            ->joinLeft(
                ['product_name' => $nameAttribute->getBackendTable()],
                $this->getConnection()->quoteInto(
                    'product_name.entity_id = main_table.product_id AND product_name.store_id = 0 AND product_name.attribute_id = ?',
                    (int) $nameAttribute->getId(),
                ),
                ['name' => 'product_name.value'],
            );
        return $this;
    }

    /**
     * A grid shows each amount in the base currency of the website of its row.
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();
        foreach ($this->_items as $item) {
            $item->setData('base_currency_code', Mage::app()->getWebsite((int) $item->getData('website_id'))->getBaseCurrencyCode());
        }
        return $this;
    }
}
