<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogIndex
 */

declare(strict_types=1);

/**
 * Index data aggregation model
 *
 * Allow cache some aggregated data with tag dependency
 *
 * @package    Mage_CatalogIndex
 *
 * @method Mage_CatalogIndex_Model_Resource_Aggregation _getResource()
 * @method Mage_CatalogIndex_Model_Resource_Aggregation getResource()
 *
 * @phpstan-import-type AggregatedData from Mage_CatalogIndex_Model_Resource_Aggregation
 */
class Mage_CatalogIndex_Model_Aggregation extends Mage_Core_Model_Abstract
{
    public const string CACHE_FLAG_NAME   = 'layered_navigation';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalogindex/aggregation');
    }

    protected function _isEnabled(): bool
    {
        return Mage::app()->useCache(self::CACHE_FLAG_NAME) !== false;
    }

    /**
     * Get aggregated data by data key and store
     *
     * @param int|null $store the store ID, or null for the current store
     * @return AggregatedData|null
     */
    public function getCacheData(string $key, ?int $store = null): ?array
    {
        if (!$this->_isEnabled()) {
            return null;
        }

        $key    = $this->_processKey($key);
        $store  = Mage::app()->getStore($store);
        $data = $this->_getResource()->getCacheData($key, $store->getId());
        if (empty($data)) {
            return null;
        }
        return $data;
    }

    /**
     * Save aggregation data to cache
     *
     * @param AggregatedData $data
     * @param list<string> $tags
     * @param int|null $store the store ID, or null for the current store
     */
    public function saveCacheData(array $data, string $key, array $tags, ?int $store = null): static
    {
        if (!$this->_isEnabled()) {
            return $this;
        }

        $key    = $this->_processKey($key);
        $tags   = $this->_processTags($tags);
        $store  = Mage::app()->getStore($store);

        $this->_getResource()->saveCacheData($data, $key, $tags, $store->getId());
        return $this;
    }

    /**
     * Delete cached aggregation data
     *
     * @param list<string> $tags
     * @param int|null $store the store ID, or null for all stores
     */
    public function clearCacheData(array $tags = [], ?int $store = null): static
    {
        $tags    = $this->_processTags($tags);
        $this->_getResource()->clearCacheData($tags, $store);
        return $this;
    }

    /**
     * Clear all cache data related with products
     *
     * @param list<int> $productIds
     */
    public function clearProductData(array $productIds): static
    {
        $categoryPaths = $this->_getResource()->getProductCategoryPaths($productIds);
        if (!empty($categoryPaths)) {
            $tags = [];
            foreach ($categoryPaths as $path) {
                $tags[] = Mage_Catalog_Model_Category::CACHE_TAG . ':' . $path;
            }
            $this->clearCacheData($tags);
        }
        return $this;
    }

    /**
     * Prepare data key
     *
     * @param   string $key
     * @return  string
     */
    protected function _processKey($key)
    {
        return $key;
    }

    /**
     * Process tags array
     *
     * this method split tags like "category:1,2,3" to four
     * different tags: category, category1, category2, category3
     *
     * @param list<string> $tags
     * @return list<string>
     */
    protected function _processTags(array $tags): array
    {
        $newTags = [];
        foreach ($tags as $tag) {
            $tagInfo = explode(':', $tag);
            if (count($tagInfo) == 1) {
                $newTags[] = $tagInfo[0];
            } else {
                $tagVariants = explode('/', $tagInfo[1]);
                foreach ($tagVariants as $tagVariant) {
                    $newTags[] = $tagInfo[0] . $tagVariant;
                }
            }
        }
        return $newTags;
    }

    public function getKey(): ?string
    {
        $value = $this->getData('key');
        return $value === null ? null : (string) $value;
    }

    public function setKey(?string $value): static
    {
        return $this->setData('key', $value);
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
