<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

declare(strict_types=1);

/**
 * @method Mage_CatalogSearch_Model_Resource_Fulltext _getResource()
 * @method Mage_CatalogSearch_Model_Resource_Fulltext getResource()
 * @method Mage_CatalogSearch_Model_Resource_Fulltext_Collection getCollection()
 */
class Mage_CatalogSearch_Model_Fulltext extends Mage_Core_Model_Abstract
{
    public const int SEARCH_TYPE_LIKE              = 1;
    public const int SEARCH_TYPE_FULLTEXT          = 2;
    public const int SEARCH_TYPE_COMBINE           = 3;
    public const string XML_PATH_CATALOG_SEARCH_TYPE  = 'catalog/search/search_type';
    public const string XML_PATH_CATALOG_SEARCH_SEPARATOR  = 'catalog/search/search_separator';
    public const string XML_PATH_CATALOG_SEARCH_BOOST_SKU  = 'catalog/search/boost_sku_matches';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalogsearch/fulltext');
    }

    /**
     * Regenerate all Stores index
     *
     * Examples:
     * (null, null) => Regenerate index for all stores
     * (1, null)    => Regenerate index for store Id=1
     * (1, [2])     => Regenerate index for product Id=2 and its store view Id=1
     * (null, [2])  => Regenerate index for all store views of product Id=2
     *
     * @param int|null $storeId Store View Id
     * @param list<int>|null $productIds the product IDs, or null for all products
     */
    public function rebuildIndex(?int $storeId = null, ?array $productIds = null): static
    {
        Mage::dispatchEvent('catalogsearch_index_process_start', [
            'store_id'      => $storeId,
            'product_ids'   => $productIds,
        ]);

        $this->getResource()->rebuildIndex($storeId, $productIds);

        Mage::dispatchEvent('catalogsearch_index_process_complete', []);

        return $this;
    }

    /**
     * Delete index data
     *
     * Examples:
     * (null, null) => Clean index of all stores
     * (1, null)    => Clean index of store Id=1
     * (1, [2])     => Clean index of product Id=2 and its store view Id=1
     * (null, [2])  => Clean index of all store views of product Id=2
     *
     * @param int|null $storeId Store View Id
     * @param list<int>|null $productId the product IDs, or null for all products
     * @return $this
     */
    public function cleanIndex(?int $storeId = null, ?array $productId = null): static
    {
        $this->getResource()->cleanIndex($storeId, $productId);
        return $this;
    }

    /**
     * Reset search results cache
     *
     * @return $this
     */
    public function resetSearchResults(): static
    {
        $this->getResource()->resetSearchResults();
        return $this;
    }

    /**
     * Prepare results for query
     *
     * @param Mage_CatalogSearch_Model_Query $query
     * @return $this
     */
    public function prepareResult(?Mage_CatalogSearch_Model_Query $query = null): static
    {
        if (!$query instanceof Mage_CatalogSearch_Model_Query) {
            $query = Mage::helper('catalogsearch')->getQuery();
        }
        $queryText = Mage::helper('catalogsearch')->getQueryText();
        if ($query->getSynonymFor()) {
            $queryText = $query->getSynonymFor();
        }
        $this->getResource()->prepareResult($this, $queryText, $query);
        return $this;
    }

    /**
     * Retrieve search type
     *
     * @param int $storeId
     * @return int
     */
    public function getSearchType($storeId = null)
    {
        return Mage::getStoreConfig(self::XML_PATH_CATALOG_SEARCH_TYPE, $storeId);
    }

    public function getDataIndex(): ?string
    {
        $value = $this->getData('data_index');
        return $value === null ? null : (string) $value;
    }

    public function setDataIndex(?string $value): static
    {
        return $this->setData('data_index', $value);
    }

    public function getProductId(): ?int
    {
        $value = $this->getData('product_id');
        return $value === null ? null : (int) $value;
    }

    public function setProductId(?int $value): static
    {
        return $this->setData('product_id', $value);
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

}
