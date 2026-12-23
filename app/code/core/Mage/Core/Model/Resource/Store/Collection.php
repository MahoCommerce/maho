<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Mage_Core_Model_Store>
 */
class Mage_Core_Model_Resource_Store_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /** The cache entry of the settings that initConfigCache() gives to each store view */
    public const string CONFIG_CACHE_ID = 'store_global_config_cache';

    #[\Override]
    protected function _construct(): void
    {
        $this->setFlag('load_default_store', false);
        $this->_init('core/store');
    }

    /**
     * Set flag for load default (admin) store
     */
    public function setLoadDefault(bool $loadDefault): static
    {
        $this->setFlag('load_default_store', (bool) $loadDefault);
        return $this;
    }

    /**
     * Is load default (admin) store
     */
    public function getLoadDefault(): ?bool
    {
        return $this->getFlag('load_default_store');
    }

    /**
     * Add disable default store filter to collection
     */
    public function setWithoutDefaultFilter(): static
    {
        $this->addFieldToFilter('main_table.store_id', ['gt' => 0]);
        return $this;
    }

    /**
     * Add filter by group id.
     * Group id can be passed as one single value or array of values.
     *
     * @param int|array<int> $groupId
     */
    public function addGroupFilter(int|array $groupId): static
    {
        return $this->addFieldToFilter('main_table.group_id', ['in' => $groupId]);
    }

    /**
     * Add store id(s) filter to collection
     *
     * @param int|array<int> $store
     */
    public function addIdFilter(int|array $store): static
    {
        return $this->addFieldToFilter('main_table.store_id', ['in' => $store]);
    }

    /**
     * Add filter by website to collection
     *
     * @param int|array<int> $website
     */
    public function addWebsiteFilter(int|array $website): static
    {
        return $this->addFieldToFilter('main_table.website_id', ['in' => $website]);
    }

    /**
     * Add root category id filter to store collection
     *
     * @param int|array<int> $category
     */
    public function addCategoryFilter(int|array $category): static
    {
        if (!is_array($category)) {
            $category = [$category];
        }
        return $this->loadByCategoryIds($category);
    }

    #[\Override]
    public function toOptionArray(): array
    {
        return $this->_toOptionArray('store_id', 'name');
    }

    /**
     * Convert items array to hash for select options
     *
     * @return array<int, string>
     */
    #[\Override]
    public function toOptionHash(): array
    {
        return $this->_toOptionHash('store_id', 'name');
    }

    #[\Override]
    public function load(bool $printQuery = false, bool $logQuery = false): static
    {
        if (!$this->getLoadDefault()) {
            $this->setWithoutDefaultFilter();
        }

        if (!$this->isLoaded()) {
            $this->addOrder('CASE WHEN main_table.store_id = 0 THEN 0 ELSE 1 END', Maho\Db\Select::SQL_ASC)
                ->addOrder('main_table.sort_order', Maho\Db\Select::SQL_ASC)
                ->addOrder('main_table.name', Maho\Db\Select::SQL_ASC);
        }
        return parent::load($printQuery, $logQuery);
    }

    /**
     * Add root category id filter to store collection
     *
     * @param array<int> $categories
     */
    public function loadByCategoryIds(array $categories): static
    {
        $this->addRootCategoryIdAttribute();
        $this->addFieldToFilter('group_table.root_category_id', ['in' => $categories]);

        return $this;
    }

    /**
     * Add store root category data to collection
     */
    public function addRootCategoryIdAttribute(): static
    {
        if (!$this->getFlag('core_store_group_table_joined')) {
            $this->getSelect()->join(
                ['group_table' => $this->getTable('core/store_group')],
                'main_table.group_id = group_table.group_id',
                ['root_category_id'],
            );
            $this->setFlag('core_store_group_table_joined', true);
        }

        return $this;
    }

    /**
     * Initializes the config cache for each store
     */
    public function initConfigCache(): static
    {
        if (!Mage::app()->useCache('config')) {
            return $this;
        }

        $globalConfigCache = Mage::app()->loadCache(self::CONFIG_CACHE_ID);

        $data = [];
        $needsRefresh = false;
        $lacksHost = false;

        if ($globalConfigCache !== false) {
            $data = $globalConfigCache;
        }

        /** @var Mage_Core_Model_Store $store */
        foreach ($this as $store) {
            $code = $store->getCode();
            if (!$code) {
                continue;
            }

            if (!isset($data[$code])) {
                $data[$code] = $store->getConfigCache();
                $needsRefresh = true;
                $lacksHost = $lacksHost || (!isset($_SERVER['HTTP_HOST']) && $store->hasResolvedBaseUrl());
            }

            $store->setConfigCache($data[$code]);
        }

        // A command reads {{base_url}} as http://localhost/, so a web request must build the entry
        if ($needsRefresh && !$lacksHost) {
            Mage::app()->saveCache($data, self::CONFIG_CACHE_ID, [
                Mage_Core_Model_Store::CACHE_TAG,
                Mage_Core_Model_Config::CACHE_TAG,
            ]);
        }

        return $this;
    }
}
