<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

declare(strict_types=1);

/**
 * @method Mage_Core_Model_Resource_Store_Group _getResource()
 * @method Mage_Core_Model_Resource_Store_Group getResource()
 * @method Mage_Core_Model_Resource_Store_Group_Collection getCollection()
 *
 * @method bool hasDefaultStoreId()
 * @method bool hasGroupId()
 */
class Mage_Core_Model_Store_Group extends Mage_Core_Model_Abstract
{
    public const string ENTITY         = 'store_group';
    public const string CACHE_TAG      = 'store_group';

    #[\Override]
    protected string|bool|array $_cacheTag = true;

    #[\Override]
    protected string $_eventPrefix = 'store_group';

    #[\Override]
    protected string $_eventObject = 'store_group';

    /**
     * Group Store collection array
     *
     * @var array<int, Mage_Core_Model_Store>|null
     */
    protected ?array $_stores = null;

    /**
     * Group store ids array
     *
     * @var array<int, int>
     */
    protected array $_storeIds = [];

    /**
     * Group store codes array
     *
     * @var array<int, string>
     */
    protected array $_storeCodes = [];

    /**
     * The number of stores in a group
     */
    protected int $_storesCount = 0;

    /**
     * Group default store
     */
    protected ?Mage_Core_Model_Store $_defaultStore = null;

    /**
     * Website model
     */
    protected ?Mage_Core_Model_Website $_website = null;

    private bool $_isReadOnly = false;

    /**
     * init model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('core/store_group');
    }

    /**
     * Load store collection and set internal data
     */
    protected function _loadStores(): void
    {
        $this->_stores = [];
        $this->_storesCount = 0;
        /** @var Mage_Core_Model_Store $store */
        foreach ($this->getStoreCollection() as $store) {
            $storeId = $store->getId();
            $this->_stores[$storeId] = $store;
            $this->_storeIds[$storeId] = $storeId;
            $this->_storeCodes[$storeId] = $store->getCode();
            if ($this->getDefaultStoreId() == $storeId) {
                $this->_defaultStore = $store;
            }
            $this->_storesCount++;
        }
    }

    /**
     * Set website stores
     *
     * @param array<Mage_Core_Model_Store> $stores
     */
    public function setStores(array $stores): void
    {
        $this->_stores = [];
        $this->_storesCount = 0;
        foreach ($stores as $store) {
            $storeId = $store->getId();
            $this->_stores[$storeId] = $store;
            $this->_storeIds[$storeId] = $storeId;
            $this->_storeCodes[$storeId] = $store->getCode();
            if ($this->getDefaultStoreId() == $storeId) {
                $this->_defaultStore = $store;
            }
            $this->_storesCount++;
        }
    }

    /**
     * Retrieve new (not loaded) Store collection object with group filter
     */
    public function getStoreCollection(): Mage_Core_Model_Resource_Store_Collection
    {
        return Mage::getModel('core/store')
            ->getCollection()
            ->addGroupFilter($this->getGroupId() ?? []);
    }

    /**
     * Retrieve wersite store objects
     *
     * @return Mage_Core_Model_Store[]
     */
    public function getStores(): ?array
    {
        if (is_null($this->_stores)) {
            $this->_loadStores();
        }
        return $this->_stores;
    }

    /**
     * Retrieve website store ids
     *
     * @return array<int, int>
     */
    public function getStoreIds(): array
    {
        if (is_null($this->_stores)) {
            $this->_loadStores();
        }
        return $this->_storeIds;
    }

    /**
     * Retrieve website store codes
     *
     * @return array<int, string>
     */
    public function getStoreCodes(): array
    {
        if (is_null($this->_stores)) {
            $this->_loadStores();
        }
        return $this->_storeCodes;
    }

    public function getStoresCount(): int
    {
        if (is_null($this->_stores)) {
            $this->_loadStores();
        }
        return $this->_storesCount;
    }

    /**
     * Retrieve default store model
     *
     * @return Mage_Core_Model_Store|false
     */
    public function getDefaultStore(): false|Mage_Core_Model_Store|null
    {
        if (!$this->hasDefaultStoreId()) {
            return false;
        }
        if (is_null($this->_stores)) {
            $this->_loadStores();
        }
        return $this->_defaultStore;
    }

    /**
     * Get most suitable store by locale
     * If no store with given locale is found - default store is returned
     * If group has no stores - null is returned
     *
     * @param string $locale
     */
    public function getDefaultStoreByLocale(?string $locale): ?Mage_Core_Model_Store
    {
        if ($this->getDefaultStore() && $this->getDefaultStore()->getLocaleCode() == $locale) {
            return $this->getDefaultStore();
        }
        $stores = $this->getStoresByLocale($locale);
        if (count($stores)) {
            return $stores[0];
        }
        return $this->getDefaultStore() ?: null;
    }

    /**
     * Retrieve list of stores with given locale
     *
     * @return list<Mage_Core_Model_Store>
     */
    public function getStoresByLocale(string $locale): array
    {
        $stores = [];
        foreach ($this->getStores() as $store) {
            if ($store->getLocaleCode() == $locale) {
                $stores[] = $store;
            }
        }
        return $stores;
    }

    /**
     * Set website model
     */
    public function setWebsite(Mage_Core_Model_Website $website): void
    {
        $this->_website = $website;
    }

    /**
     * Retrieve website model
     *
     * @return Mage_Core_Model_Website|false
     */
    public function getWebsite(): Mage_Core_Model_Website|false
    {
        if (is_null($this->getWebsiteId())) {
            return false;
        }
        $this->_website ??= Mage::app()->getWebsite($this->getWebsiteId());
        return $this->_website;
    }

    /**
     * Is can delete group
     */
    public function isCanDelete(): bool
    {
        if (!$this->getId()) {
            return false;
        }

        return $this->getWebsite()->getDefaultGroupId() != $this->getId();
    }

    /**
     * @return int
     */
    public function getDefaultStoreId(): ?int
    {
        $value = $this->getData('default_store_id');
        return $value === null ? null : (int) $value;
    }

    public function getRootCategoryId(): int
    {
        return (int) $this->_getData('root_category_id');
    }

    public function getWebsiteId(): ?int
    {
        $value = $this->getData('website_id');
        return $value === null ? null : (int) $value;
    }

    #[\Override]
    protected function _beforeDelete(): static
    {
        $this->_protectFromNonAdmin();
        return parent::_beforeDelete();
    }

    /**
     * Get/Set isReadOnly flag
     *
     * @param bool $value
     */
    public function isReadOnly(?bool $value = null): bool
    {
        if ($value !== null) {
            $this->_isReadOnly = (bool) $value;
        }
        return $this->_isReadOnly;
    }

    public function setDefaultStoreId(?int $value): static
    {
        return $this->setData('default_store_id', $value);
    }

    public function getGroupId(): ?int
    {
        $value = $this->getData('group_id');
        return $value === null ? null : (int) $value;
    }

    public function setHomeUrl(?string $value): static
    {
        return $this->setData('home_url', $value);
    }

    public function getName(): ?string
    {
        $value = $this->getData('name');
        return $value === null ? null : (string) $value;
    }

    public function setName(?string $value): static
    {
        return $this->setData('name', $value);
    }

    public function getOriginalGroupId(): ?int
    {
        $value = $this->getData('original_group_id');
        return $value === null ? null : (int) $value;
    }

    public function getOriginalWebsiteId(): ?int
    {
        $value = $this->getData('original_website_id');
        return $value === null ? null : (int) $value;
    }

    public function setRootCategoryId(?int $value): static
    {
        return $this->setData('root_category_id', $value);
    }

    public function setWebsiteId(?int $value): static
    {
        return $this->setData('website_id', $value);
    }

}
