<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogIndex
 */

declare(strict_types=1);

/**
 * CatalogIndex Index operation model
 *
 * @package    Mage_CatalogIndex
 *
 * @method Mage_CatalogIndex_Model_Resource_Indexer _getResource()
 * @method Mage_CatalogIndex_Model_Resource_Indexer getResource()
 */
class Mage_CatalogIndex_Model_Indexer extends Mage_Core_Model_Abstract
{
    public const int REINDEX_TYPE_ALL = 0;
    public const int REINDEX_TYPE_PRICE = 1;
    public const int REINDEX_TYPE_ATTRIBUTE = 2;

    public const int STEP_SIZE = 1000;

    /**
     * Set of available indexers
     * Each indexer type is responsible for index data storage
     *
     * @var array<string, Mage_CatalogIndex_Model_Indexer_Abstract>
     */
    protected array $_indexers = [];

    /**
     * Predefined set of indexer types which are related with product price
     *
     * @var list<string>
     */
    protected array $_priceIndexers = ['price', 'tier_price', 'minimal_price'];

    /**
     * Predefined sets of indexer types which are related
     * with product filterable attributes
     *
     * @var list<string>
     */
    protected array $_attributeIndexers = ['eav'];

    /**
     * Tproduct types sorted by index priority
     *
     * @var array<int|string, string>|null
     */
    protected ?array $_productTypePriority = null;

    /**
     * Initialize all indexers and resource model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_loadIndexers();
        $this->_init('catalogindex/indexer');
    }

    /**
     * Create instances of all index types
     *
     * @return $this
     */
    protected function _loadIndexers(): static
    {
        foreach ($this->_getRegisteredIndexers() as $name => $class) {
            $this->_indexers[$name] = Mage::getSingleton($class);
        }
        return $this;
    }

    /**
     * Get all registered in configuration indexers
     *
     * @return array<string, string> the model alias of each indexer, by indexer code
     */
    protected function _getRegisteredIndexers(): array
    {
        $result = [];
        $indexerRegistry = Mage::getConfig()->getNode('global/catalogindex/indexer');

        foreach ($indexerRegistry->children() as $node) {
            $result[$node->getName()] = (string) $node->class;
        }
        return $result;
    }

    /**
     * Get array of attribute codes required for indexing
     * Each indexer type provide his own set of attributes
     *
     * @return list<int>
     */
    protected function _getIndexableAttributeCodes(): array
    {
        $result = [];
        foreach ($this->_indexers as $indexer) {
            $result = array_merge($result, $indexer->getIndexableAttributeCodes());
        }
        return $result;
    }

    /**
     * Retrieve store collection
     *
     * @return array<int, Mage_Core_Model_Store>
     */
    protected function _getStores(): array
    {
        $stores = $this->getData('_stores');
        if (is_null($stores)) {
            $stores = Mage::app()->getStores();
            $this->setData('_stores', $stores);
        }
        return $stores;
    }

    /**
     * Retrieve store collection
     *
     * @return Mage_Core_Model_Resource_Website_Collection
     */
    protected function _getWebsites(): ?Mage_Core_Model_Resource_Website_Collection
    {
        $websites = $this->getData('_websites');
        if (is_null($websites)) {
            /** @var Mage_Core_Model_Resource_Website_Collection $websites */
            $websites = Mage::getModel('core/website')->getCollection()->load();

            $this->setData('_websites', $websites);
        }
        return $websites;
    }

    /**
     * Remove index data for specifuc product
     */
    public function cleanup(\Mage_Catalog_Model_Product $product): static
    {
        $store = $product->getNeedStoreForReindex() === true ? $this->_getStores() : null;
        $this->_getResource()->clear(true, true, true, true, true, $product, $store);

        return $this;
    }

    /**
     * Reindex catalog product data which used in layered navigation and in product list
     *
     * @param Mage_Catalog_Model_Product|Mage_Catalog_Model_Product_Condition_Interface|array<int>|null $products
     * @param Mage_Eav_Model_Entity_Attribute_Abstract|int|null $attributes an attribute, or one of the REINDEX_TYPE_* constants
     * @param Mage_Core_Model_Store|array<int|string|Mage_Core_Model_Store>|null $stores
     */
    public function plainReindex(
        Mage_Catalog_Model_Product|Mage_Catalog_Model_Product_Condition_Interface|array|null $products = null,
        Mage_Eav_Model_Entity_Attribute_Abstract|int|null $attributes = null,
        Mage_Core_Model_Store|array|null $stores = null,
    ): static {
        /**
         * Check indexer flag
         */
        $flag = Mage::getModel('catalogindex/catalog_index_flag')->loadSelf();
        if ($flag->getState() == Mage_CatalogIndex_Model_Catalog_Index_Flag::STATE_RUNNING) {
            /*if ($flag->getState() == Mage_CatalogIndex_Model_Catalog_Index_Flag::STATE_QUEUED)*/
            return $this;
        }
        $flag->setState(Mage_CatalogIndex_Model_Catalog_Index_Flag::STATE_RUNNING)->save();

        try {
            /**
             * Collect initialization data
             */
            $websites = [];
            $attributeCodes = $priceAttributeCodes = [];

            /**
             * Prepare stores and websites information
             */
            if (is_null($stores)) {
                $stores     = $this->_getStores();
                $websites   = $this->_getWebsites();
            } elseif ($stores instanceof Mage_Core_Model_Store) {
                $websites[] = $stores->getWebsiteId();
                $stores     = [$stores];
            } else {
                foreach ($stores as $one) {
                    $websites[] = Mage::app()->getStore($one)->getWebsiteId();
                }
            }

            /**
             * Prepare attributes data
             */
            if (is_null($attributes)) {
                $priceAttributeCodes = $this->_indexers['price']->getIndexableAttributeCodes();
                $attributeCodes = $this->_indexers['eav']->getIndexableAttributeCodes();
            } elseif ($attributes instanceof Mage_Eav_Model_Entity_Attribute_Abstract) {
                if ($this->_indexers['eav']->isAttributeIndexable($attributes)) {
                    $attributeCodes[] = $attributes->getAttributeId();
                }
                if ($this->_indexers['price']->isAttributeIndexable($attributes)) {
                    $priceAttributeCodes[] = $attributes->getAttributeId();
                }
            } elseif ($attributes == self::REINDEX_TYPE_PRICE) {
                $priceAttributeCodes = $this->_indexers['price']->getIndexableAttributeCodes();
            } elseif ($attributes == self::REINDEX_TYPE_ATTRIBUTE) {
                $attributeCodes = $this->_indexers['eav']->getIndexableAttributeCodes();
            } else {
                Mage::throwException('Invalid attributes supplied for indexing');
            }

            /**
             * Delete index data
             */
            $this->_getResource()->clear(
                $attributeCodes,
                $priceAttributeCodes,
                count($priceAttributeCodes) > 0,
                count($priceAttributeCodes) > 0,
                count($priceAttributeCodes) > 0,
                $products,
                $stores,
            );

            /**
             * Process index price data per each website
             * (prices depends from website level)
             */
            foreach ($websites as $website) {
                $ws = Mage::app()->getWebsite($website);
                if (!$ws) {
                    continue;
                }

                $group = $ws->getDefaultGroup();
                if (!$group) {
                    continue;
                }

                $store = $group->getDefaultStore();

                /**
                 * It can happens when website with store was created but store view not yet
                 */
                if (!$store) {
                    continue;
                }

                foreach ($this->_getPriorifiedProductTypes() as $type) {
                    $collection = $this->_getProductCollection($store, $products);
                    $collection->addAttributeToFilter(
                        'status',
                        ['in' => Mage::getSingleton('catalog/product_status')->getSaleableStatusIds()],
                    );
                    $collection->addFieldToFilter('type_id', $type);
                    $this->_walkCollection($collection, $store, [], $priceAttributeCodes);
                    if (!is_null($products) && !$this->getRetreiver($type)->getTypeInstance()->isComposite()) {
                        $this->_walkCollectionRelation($collection, $ws, [], $priceAttributeCodes);
                    }
                }
            }

            /**
             * Process EAV attributes per each store view
             */
            foreach ($stores as $store) {
                foreach ($this->_getPriorifiedProductTypes() as $type) {
                    $collection = $this->_getProductCollection($store, $products);
                    $collection->setVisibility(Mage_Catalog_Model_Product_Visibility::getVisibleInSiteIds());
                    $collection->addFieldToFilter('type_id', $type);

                    $this->_walkCollection($collection, $store, $attributeCodes);
                    if (!is_null($products) && !$this->getRetreiver($type)->getTypeInstance()->isComposite()) {
                        $this->_walkCollectionRelation($collection, $store, $attributeCodes);
                    }
                }
            }

            $this->_afterPlainReindex($stores, $products);
        } catch (Exception $e) {
            $flag->delete();
            throw $e;
        }

        if ($flag->getState() == Mage_CatalogIndex_Model_Catalog_Index_Flag::STATE_RUNNING) {
            $flag->delete();
        }

        return $this;
    }

    /**
     * After plain reindex process
     *
     * @param array<int, Mage_Core_Model_Store|int> $store the stores, or their IDs
     * @param list<int>|null $products the product IDs
     */
    protected function _afterPlainReindex(
        Mage_Core_Model_Store|Mage_Core_Model_Website|array|int $store,
        Mage_Catalog_Model_Product|Mage_Catalog_Model_Product_Condition_Interface|array|null $products = null,
    ): static {
        Mage::dispatchEvent('catalogindex_plain_reindex_after', [
            'products' => $products,
        ]);

        return $this;
    }

    /**
     * Return collection with product and store filters
     *
     * @param Mage_Catalog_Model_Product|Mage_Catalog_Model_Product_Condition_Interface|array<int>|null $products
     */
    protected function _getProductCollection(?Mage_Core_Model_Store $store, Mage_Catalog_Model_Product|Mage_Catalog_Model_Product_Condition_Interface|array|null $products): Mage_Catalog_Model_Resource_Product_Collection
    {
        $collection = Mage::getModel('catalog/product')
            ->getCollection()
            ->setStoreId($store)
            ->addStoreFilter($store);
        if ($products instanceof Mage_Catalog_Model_Product) {
            $collection->addIdFilter($products->getId());
        } elseif (is_array($products)) {
            $collection->addIdFilter($products);
        } elseif ($products instanceof Mage_Catalog_Model_Product_Condition_Interface) {
            $products->applyToCollection($collection);
        }

        return $collection;
    }

    /**
     * Walk Product Collection for Relation Parent products
     *
     * @param list<int> $attributes
     * @param list<int> $prices
     */
    public function _walkCollectionRelation(
        Mage_Catalog_Model_Resource_Product_Collection $collection,
        Mage_Core_Model_Store|Mage_Core_Model_Website $store,
        array $attributes = [],
        array $prices = [],
    ): static {
        if ($store instanceof Mage_Core_Model_Website) {
            $storeObject = $store->getDefaultStore();
        } elseif ($store instanceof Mage_Core_Model_Store) {
            $storeObject = $store;
        }

        $statusCond = [
            'in' => Mage::getSingleton('catalog/product_status')->getSaleableStatusIds(),
        ];

        $productCount = $collection->getSize();
        $iterateCount = ($productCount / self::STEP_SIZE);
        for ($i = 0; $i < $iterateCount; $i++) {
            $stepData = $collection
                ->getAllIds(self::STEP_SIZE, $i * self::STEP_SIZE);
            foreach ($this->_getPriorifiedProductTypes() as $type) {
                $retriever = $this->getRetreiver($type);
                if (!$retriever->getTypeInstance()->isComposite()) {
                    continue;
                }

                $parentIds = array_map(\intval(...), $retriever->getTypeInstance()
                    ->getParentIdsByChild($stepData));
                if (isset($storeObject) && $parentIds) {
                    $parentCollection = $this->_getProductCollection($storeObject, $parentIds);
                    $parentCollection->addAttributeToFilter('status', $statusCond);
                    $parentCollection->addFieldToFilter('type_id', $type);
                    $this->_walkCollection($parentCollection, $storeObject, $attributes, $prices);

                    $this->_afterPlainReindex($store, $parentIds);
                }
            }
        }

        return $this;
    }

    /**
     * Run indexing process for product collection
     *
     * @param list<int> $attributes
     * @param list<int> $prices
     */
    protected function _walkCollection(Mage_Catalog_Model_Resource_Product_Collection $collection, Mage_Core_Model_Store $store, array $attributes = [], array $prices = []): static
    {
        $productCount = $collection->getSize();
        if (!$productCount) {
            return $this;
        }

        for ($i = 0; $i < $productCount / self::STEP_SIZE; $i++) {
            $this->_getResource()->beginTransaction();
            try {
                $deleteKill = false;

                $stepData = array_map(\intval(...), $collection->getAllIds(self::STEP_SIZE, $i * self::STEP_SIZE));

                /**
                 * Reindex EAV attributes if required
                 */
                if (count($attributes)) {
                    $this->_getResource()->reindexAttributes($stepData, $attributes, $store);
                }

                /**
                 * Reindex prices if required
                 */
                if (count($prices)) {
                    $this->_getResource()->reindexPrices($stepData, $prices, $store);
                    $this->_getResource()->reindexTiers($stepData, $store);
                    $this->_getResource()->reindexMinimalPrices($stepData, $store);
                    $this->_getResource()->reindexFinalPrices($stepData, $store);
                }

                Mage::getResourceSingleton('catalog/product')->refreshEnabledIndex($store, $stepData);

                $kill = Mage::getModel('catalogindex/catalog_index_kill_flag')->loadSelf();
                if ($kill->checkIsThisProcess()) {
                    $this->_getResource()->rollBack();
                    $deleteKill = true;
                } else {
                    $this->_getResource()->commit();
                }
            } catch (Exception $e) {
                $this->_getResource()->rollBack();
                throw $e;
            }

            if ($deleteKill && isset($kill)) {
                $kill->delete();
            }
        }
        return $this;
    }

    /**
     * Retrieve Data retriever
     */
    public function getRetreiver(string $type): Mage_CatalogIndex_Model_Data_Abstract
    {
        return Mage::getSingleton('catalogindex/retreiver')->getRetreiver($type);
    }

    /**
     * Set CatalogIndex Flag as queue Indexing
     *
     * @return $this
     */
    public function queueIndexing(): static
    {
        Mage::getModel('catalogindex/catalog_index_flag')
            ->loadSelf()
            ->setState(Mage_CatalogIndex_Model_Catalog_Index_Flag::STATE_QUEUED)
            ->save();

        return $this;
    }

    /**
     * Get product types list by type priority
     * type priority is important in index process
     * example: before indexing complex (configurable, grouped etc.) products
     * we have to index all simple products
     *
     * @return array<int|string, string> the product type codes, by index priority
     */
    protected function _getPriorifiedProductTypes(): array
    {
        if (is_null($this->_productTypePriority)) {
            $this->_productTypePriority = [];
            $config = Mage::getConfig()->getNode('global/catalog/product/type');

            foreach ($config->children() as $type) {
                $typeName = $type->getName();
                $typePriority = (string) $type->index_priority;
                $this->_productTypePriority[$typePriority] = $typeName;
            }
            ksort($this->_productTypePriority);
        }
        return $this->_productTypePriority;
    }

    /**
     * Retrieve Base to Specified Currency Rate
     */
    protected function _getBaseToSpecifiedCurrencyRate(string $code): ?float
    {
        return Mage::helper('directory')->getRateOrWarn(
            Mage::app()->getStore()->getBaseCurrencyCode(),
            (string) $code,
            'catalog index price filter',
        );
    }

    /**
     * Formatted at the rate column's scale: PHP's float-to-string renders a small rate in
     * exponent notation. No rate multiplies by one, filtering on base amounts.
     */
    protected function _rateForSql(?float $rate): string
    {
        return sprintf('%.' . Mage_Directory_Model_Resource_Currency::RATE_SCALE . 'F', $rate ?? 1.0);
    }

    /**
     * Build Entity price filter
     *
     * @param iterable<Mage_Eav_Model_Entity_Attribute_Abstract> $attributes
     * @param array<string, string|array<int|string, string>> $values
     * @param list<string|null> $filteredAttributes the codes of the attributes that the filter uses
     * @return array<string, Maho\Db\Select>
     */
    public function buildEntityPriceFilter(
        iterable $attributes,
        array $values,
        array &$filteredAttributes,
        Mage_Catalog_Model_Resource_Product_Collection $productCollection,
    ): array {
        $filter = [];
        $website = Mage::app()->getStore()->getWebsiteId();

        $currentStoreCurrency = Mage::app()->getStore()->getCurrentCurrencyCode();

        foreach ($attributes as $attribute) {
            $code = $attribute->getAttributeCode();
            if (isset($values[$code])) {
                foreach ($this->_priceIndexers as $indexerName) {
                    $indexer = $this->_indexers[$indexerName];
                    /** @var Mage_CatalogIndex_Model_Indexer_Abstract $indexer */
                    if ($indexer->isAttributeIndexable($attribute)) {
                        if ($values[$code]) {
                            if (isset($values[$code]['from']) && isset($values[$code]['to'])
                                && (strlen($values[$code]['from']) == 0 && strlen($values[$code]['to']) == 0)
                            ) {
                                continue;
                            }
                            $table = $indexer->getResource()->getMainTable();
                            if (!isset($filter[$code])) {
                                $filter[$code] = $this->_getSelect();
                                $filter[$code]->from($table, ['entity_id']);
                                $filter[$code]->distinct(true);

                                if ($indexer->isAttributeIdUsed()) {
                                    //$filter[$code]->where("$table.attribute_id = ?", $attribute->getId());
                                }
                            }
                            if (is_array($values[$code])) {
                                $filter[$code]->distinct(true);

                                if (isset($values[$code]['from']) && isset($values[$code]['to'])) {
                                    $rateConversion = $this->_rateForSql(
                                        $this->_getBaseToSpecifiedCurrencyRate($values[$code]['currency'] ?? $currentStoreCurrency),
                                    );

                                    if ((string) $values[$code]['from'] !== '') {
                                        $filter[$code]->where(
                                            "($table.min_price)*{$rateConversion} >= ?",
                                            $values[$code]['from'],
                                        );
                                    }

                                    if ((string) $values[$code]['to'] !== '') {
                                        $filter[$code]->where(
                                            "($table.min_price)*{$rateConversion} <= ?",
                                            $values[$code]['to'],
                                        );
                                    }
                                }
                            }
                            $filter[$code]->where("$table.website_id = ?", $website);

                            if ($code == 'price') {
                                $filter[$code]->where(
                                    $table . '.customer_group_id = ?',
                                    Mage::helper('customer')->getCurrentGroupId(),
                                );
                            }

                            $filteredAttributes[] = $code;
                        }
                    }
                }
            }
        }
        return $filter;
    }

    /**
     * Build Entity filter
     *
     * @param iterable<Mage_Eav_Model_Entity_Attribute_Abstract> $attributes
     * @param array<string, string|array<int|string, string>> $values
     * @param list<string|null> $filteredAttributes the codes of the attributes that the filter uses
     * @return array<string, Maho\Db\Select>
     */
    public function buildEntityFilter(
        iterable $attributes,
        array $values,
        array &$filteredAttributes,
        Mage_Catalog_Model_Resource_Product_Collection $productCollection,
    ): array {
        $filter = [];
        $store = Mage::app()->getStore()->getId();

        foreach ($attributes as $attribute) {
            $code = $attribute->getAttributeCode();
            if (isset($values[$code])) {
                foreach ($this->_attributeIndexers as $indexerName) {
                    $indexer = $this->_indexers[$indexerName];
                    /** @var Mage_CatalogIndex_Model_Indexer_Abstract $indexer */
                    if ($indexer->isAttributeIndexable($attribute)) {
                        if ($values[$code]) {
                            if (isset($values[$code]['from']) && isset($values[$code]['to'])
                                && (!$values[$code]['from'] && !$values[$code]['to'])
                            ) {
                                continue;
                            }

                            $table = $indexer->getResource()->getMainTable();
                            if (!isset($filter[$code])) {
                                $filter[$code] = $this->_getSelect();
                                $filter[$code]->from($table, ['entity_id']);
                            }
                            if ($indexer->isAttributeIdUsed()) {
                                $filter[$code]->where('attribute_id = ?', $attribute->getId());
                            }
                            if (is_array($values[$code])) {
                                if (isset($values[$code]['from']) && isset($values[$code]['to'])) {
                                    if ($values[$code]['from']) {
                                        if (!is_numeric($values[$code]['from'])) {
                                            $_date = date(Maho\Db\Adapter\Pdo\Mysql::TIMESTAMP_FORMAT, strtotime($values[$code]['from']));
                                            $values[$code]['from'] = $_date;
                                        }

                                        $filter[$code]->where('value >= ?', $values[$code]['from']);
                                    }

                                    if ($values[$code]['to']) {
                                        if (!is_numeric($values[$code]['to'])) {
                                            $values[$code]['to'] = date(Maho\Db\Adapter\Pdo\Mysql::TIMESTAMP_FORMAT, strtotime($values[$code]['to']));
                                        }
                                        $filter[$code]->where('value <= ?', $values[$code]['to']);
                                    }
                                } else {
                                    $filter[$code]->where('value in (?)', $values[$code]);
                                }
                            } else {
                                $filter[$code]->where('value = ?', $values[$code]);
                            }
                            $filter[$code]->where('store_id = ?', $store);
                            $filteredAttributes[] = $code;
                        }
                    }
                }
            }
        }
        return $filter;
    }

    /**
     * Retrieve SELECT object
     */
    protected function _getSelect(): \Maho\Db\Select
    {
        return $this->_getResource()->getReadConnection()->select();
    }

    public function getAttributeSetId(): ?int
    {
        $value = $this->getData('attribute_set_id');
        return $value === null ? null : (int) $value;
    }

    public function setAttributeSetId(?int $value): static
    {
        return $this->setData('attribute_set_id', $value);
    }

    public function getEntityTypeId(): ?int
    {
        $value = $this->getData('entity_type_id');
        return $value === null ? null : (int) $value;
    }

    public function setEntityTypeId(?int $value): static
    {
        return $this->setData('entity_type_id', $value);
    }

    public function getHasOptions(): ?bool
    {
        $value = $this->getData('has_options');
        return $value === null ? null : (bool) $value;
    }

    public function setHasOptions(?bool $value = true): static
    {
        return $this->setData('has_options', $value);
    }

    public function getRequiredOptions(): ?bool
    {
        $value = $this->getData('required_options');
        return $value === null ? null : (bool) $value;
    }

    public function setRequiredOptions(?bool $value = true): static
    {
        return $this->setData('required_options', $value);
    }

    public function getSku(): ?string
    {
        $value = $this->getData('sku');
        return $value === null ? null : (string) $value;
    }

    public function setSku(?string $value): static
    {
        return $this->setData('sku', $value);
    }

    public function getTypeId(): ?string
    {
        $value = $this->getData('type_id');
        return $value === null ? null : (string) $value;
    }

    public function setTypeId(?string $value): static
    {
        return $this->setData('type_id', $value);
    }

    public function getUpdatedAt(): ?string
    {
        $value = $this->getData('updated_at');
        return $value === null ? null : (string) $value;
    }

}
