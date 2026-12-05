<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Model_Resource_Product_Website extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product_website', 'product_id');
    }

    /**
     * Get catalog product resource model
     *
     * @return Mage_Catalog_Model_Resource_Product
     */
    protected function _getProductResource()
    {
        return Mage::getResourceSingleton('catalog/product');
    }

    /**
     * Removes products from websites
     *
     * @param list<int|string> $websiteIds
     * @param list<int|string> $productIds
     * @return $this
     * @throws Exception
     */
    public function removeProducts(array $websiteIds, array $productIds): static
    {
        if (!$websiteIds || !$productIds) {
            return $this;
        }

        $adapter   = $this->_getWriteAdapter();
        $whereCond = [
            $adapter->quoteInto('website_id IN(?)', $websiteIds),
            $adapter->quoteInto('product_id IN(?)', $productIds),
        ];
        $whereCond = implode(' AND ', $whereCond);

        $adapter->beginTransaction();
        try {
            $adapter->delete($this->getMainTable(), $whereCond);
            $adapter->commit();
        } catch (Exception $e) {
            $adapter->rollBack();
            throw $e;
        }

        return $this;
    }

    /**
     * Add products to websites
     *
     * @throws Exception
     *
     * @param list<int|string> $websiteIds
     * @param list<int|string> $productIds
     */
    public function addProducts(array $websiteIds, array $productIds): static
    {
        if (!$websiteIds || !$productIds) {
            return $this;
        }

        $this->_getWriteAdapter()->beginTransaction();

        try {
            // Before adding of products we should remove it old rows with same ids
            $this->removeProducts($websiteIds, $productIds);
            $indexProductIds = array_values(array_filter(array_map(\intval(...), $productIds), boolval(...)));

            foreach ($websiteIds as $websiteId) {
                foreach ($productIds as $productId) {
                    if (!$productId) {
                        continue;
                    }
                    $this->_getWriteAdapter()->insert($this->getMainTable(), [
                        'product_id' => (int) $productId,
                        'website_id' => (int) $websiteId,
                    ]);
                }

                // Refresh product enabled index
                $storeIds = Mage::app()->getWebsite($websiteId)->getStoreIds();
                if ($indexProductIds) {
                    foreach ($storeIds as $storeId) {
                        $this->_getProductResource()->refreshEnabledIndex(Mage::app()->getStore($storeId), $indexProductIds);
                    }
                }
            }

            $this->_getWriteAdapter()->commit();
        } catch (Exception $e) {
            $this->_getWriteAdapter()->rollBack();
            throw $e;
        }
        return $this;
    }

    /**
     * Retrieve product(s) website ids.
     *
     * @param int|string|array<int|string> $productIds
     * @return array<int, list<int>>
     */
    public function getWebsites(int|string|array $productIds): array
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getMainTable(), ['product_id', 'website_id'])
            ->where('product_id IN (?)', $productIds);
        $rowset  = $this->_getReadAdapter()->fetchAll($select);

        $result = [];
        foreach ($rowset as $row) {
            $result[(int) $row['product_id']][] = (int) $row['website_id'];
        }

        return $result;
    }
}
