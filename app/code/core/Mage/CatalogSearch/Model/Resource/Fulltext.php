<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2018-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * A product that the search index reads, with the product ID, the product type code, in_stock, and the values
 * of the static searchable attributes by attribute code.
 * @phpstan-type SearchableProduct array{entity_id: int, type_id: string, ...<string, DbValue>}
 */
class Mage_CatalogSearch_Model_Resource_Fulltext extends Mage_Core_Model_Resource_Db_Abstract
{
    public const string XML_PATH_INDEX_BATCH_SIZE = 'catalog/search/index_batch_size';
    public const int DEFAULT_INDEX_BATCH_SIZE = 500;

    /**
     * Searchable attributes cache
     *
     * @var array<int, Mage_Catalog_Model_Resource_Eav_Attribute>|null
     */
    protected ?array $_searchableAttributes = null;

    /**
     * Index values separator
     *
     * @var string
     */
    protected $_separator                = '|';

    /**
     * Date formatters per store
     *
     * @var array<int, IntlDateFormatter>
     */
    protected array $_dates              = [];

    /**
     * Product Type Instances cache
     *
     * @var array<string, Mage_Catalog_Model_Product_Type_Abstract>
     */
    protected array $_productTypes       = [];

    /**
     * Store search engine instance
     *
     * @var object
     */
    protected $_engine                   = null;

    /**
     * Relevance of each found product, by product ID
     *
     * @var array<int|string, DbValue|float>
     */
    protected array $_foundData = [];

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalogsearch/fulltext', 'product_id');
        $this->_engine = Mage::helper('catalogsearch')->getEngine();
    }

    /**
     * Return options separator
     *
     * @return string
     */
    public function getSeparator()
    {
        return $this->_separator;
    }

    /**
     * Regenerate search index for store(s)
     *
     * @param list<int>|null $productIds the product IDs, or null for all products
     */
    public function rebuildIndex(?int $storeId = null, ?array $productIds = null): static
    {
        if (!is_null($storeId)) {
            $this->_rebuildStoreIndex($storeId, $productIds);
            return $this;
        }

        $storeIds = array_keys(Mage::app()->getStores());
        if (is_null($productIds) && $this->_canStageRebuild()) {
            return $this->_rebuildViaShadowTable($storeIds);
        }

        // In place, so a transaction is what keeps a failure halfway from leaving
        // the index half-rewritten. The staged path needs none.
        $this->beginTransaction();
        try {
            foreach ($storeIds as $storeId) {
                $this->_rebuildStoreIndex($storeId, $productIds);
            }
            $this->commit();
        } catch (Exception $e) {
            $this->rollBack();
            throw $e;
        }

        return $this;
    }

    /**
     * Whether a whole-catalog rebuild can be staged in a shadow table.
     *
     * MySQL only: it is the backend that needs this (InnoDB reclaims a deleted
     * row's FULLTEXT entries on OPTIMIZE TABLE and never otherwise), and only
     * its CREATE TABLE ... LIKE reproduces index names verbatim, which keeps the
     * swapped-in table matching the declarative schema.
     *
     * Declines inside an open transaction, which the swap's DDL would commit.
     */
    protected function _canStageRebuild(): bool
    {
        return $this->_getWriteAdapter() instanceof Maho\Db\Adapter\Pdo\Mysql
            && $this->_getWriteAdapter()->getTransactionLevel() === 0
            && $this->_engine instanceof Mage_CatalogSearch_Model_Resource_Fulltext_Engine
            && $this->_engine->allowShadowRebuild();
    }

    /**
     * Rebuild into an empty copy of the table, then swap it in with one atomic
     * RENAME and drop the old. Shoppers search the live index throughout, and
     * dropping the old table discards its accumulated FULLTEXT garbage wholesale
     * rather than leaving OPTIMIZE TABLE for someone to remember.
     *
     * @param list<int> $storeIds
     * @return $this
     */
    protected function _rebuildViaShadowTable(array $storeIds): static
    {
        $adapter  = $this->_getWriteAdapter();
        $liveName = $this->getMainTable();
        $shadow   = $liveName . '_shadow';
        $retired  = $liveName . '_retired';

        // Left behind by a crash between the CREATE and the RENAME.
        foreach ([$shadow, $retired] as $leftover) {
            if ($adapter->isTableExists($leftover)) {
                $adapter->dropTable($leftover);
            }
        }

        $adapter->query(sprintf(
            'CREATE TABLE %s LIKE %s',
            $adapter->quoteIdentifier($shadow),
            $adapter->quoteIdentifier($liveName),
        ));

        try {
            $this->_engine->setIndexTable($shadow);
            foreach ($storeIds as $storeId) {
                $this->_rebuildStoreIndex($storeId);
            }
        } catch (Exception $e) {
            $this->_engine->setIndexTable(null);
            $adapter->dropTable($shadow);
            throw $e;
        }
        $this->_engine->setIndexTable(null);

        $adapter->renameTablesBatch([
            ['oldName' => $liveName, 'newName' => $retired],
            ['oldName' => $shadow,   'newName' => $liveName],
        ]);
        $adapter->dropTable($retired);

        return $this;
    }

    /**
     * Regenerate search index for specific store
     *
     * @param list<int>|null $productIds the product IDs, or null for all products
     */
    protected function _rebuildStoreIndex(int $storeId, ?array $productIds = null): static
    {
        $this->cleanIndex($storeId, $productIds);

        // prepare searchable attributes
        $staticFields = [];
        foreach ($this->_getSearchableAttributes('static') as $attribute) {
            $staticFields[] = $attribute->getAttributeCode();
        }
        $dynamicFields = [
            'int'       => array_keys($this->_getSearchableAttributes('int')),
            'varchar'   => array_keys($this->_getSearchableAttributes('varchar')),
            'text'      => array_keys($this->_getSearchableAttributes('text')),
            'decimal'   => array_keys($this->_getSearchableAttributes('decimal')),
            'datetime'  => array_keys($this->_getSearchableAttributes('datetime')),
        ];

        // status and visibility filter
        $visibility     = $this->_getSearchableAttribute('visibility');
        $status         = $this->_getSearchableAttribute('status');
        $statusVals     = Mage::getSingleton('catalog/product_status')->getVisibleStatusIds();
        $allowedVisibilityValues = $this->_engine->getAllowedVisibility();

        $websiteId = Mage::app()->getStore($storeId)->getWebsite()->getId();
        $batchSize = $this->getIndexBatchSize();
        $lastProductId = 0;
        while (true) {
            $products = $this->_getSearchableProducts($storeId, $staticFields, $productIds, $lastProductId, $batchSize);
            if (!$products) {
                break;
            }

            $productAttributes = [];
            $productRelations  = $this->_getProductChildrenIdsBatch($products, (int) $websiteId);
            foreach ($products as $productData) {
                $lastProductId = $productData['entity_id'];
                $productAttributes[$productData['entity_id']] = $productData['entity_id'];
                $productChildren = $productRelations[$productData['entity_id']];
                if ($productChildren) {
                    foreach ($productChildren as $productChildId) {
                        $productAttributes[$productChildId] = $productChildId;
                    }
                }
            }

            $productIndexes    = [];
            $productAttributes = $this->_getProductAttributes($storeId, $productAttributes, $dynamicFields);
            foreach ($products as $productData) {
                if (!isset($productAttributes[$productData['entity_id']])) {
                    continue;
                }

                $productAttr = $productAttributes[$productData['entity_id']];
                if (!isset($productAttr[$visibility->getId()])
                    || !in_array($productAttr[$visibility->getId()], $allowedVisibilityValues)
                ) {
                    continue;
                }
                if (!isset($productAttr[$status->getId()]) || !in_array($productAttr[$status->getId()], $statusVals)) {
                    continue;
                }

                $productIndex = [
                    $productData['entity_id'] => $productAttr,
                ];

                $hasChildren = false;
                if ($productChildren = $productRelations[$productData['entity_id']]) {
                    foreach ($productChildren as $productChildId) {
                        if (isset($productAttributes[$productChildId])) {
                            $productChildAttr = $productAttributes[$productChildId];
                            if (!isset($productChildAttr[$status->getId()])
                                || !in_array($productChildAttr[$status->getId()], $statusVals)
                            ) {
                                continue;
                            }

                            $hasChildren = true;
                            $productIndex[$productChildId] = $productChildAttr;
                        }
                    }
                }
                if (!is_null($productChildren) && !$hasChildren) {
                    continue;
                }

                $index = $this->_prepareProductIndex($productIndex, $productData, $storeId);

                $productIndexes[$productData['entity_id']] = $index;
            }

            $this->_saveProductIndexes($storeId, $productIndexes);
        }

        $this->resetSearchResults();

        return $this;
    }

    /**
     * Retrieve searchable products per store
     *
     * @param list<string> $staticFields
     * @param list<int>|null $productIds the product IDs, or null for all products
     * @return list<SearchableProduct>
     */
    protected function _getSearchableProducts(
        int $storeId,
        array $staticFields,
        ?array $productIds = null,
        int $lastProductId = 0,
        int $limit = 100,
    ): array {
        $websiteId      = Mage::app()->getStore($storeId)->getWebsiteId();
        $writeAdapter   = $this->_getWriteAdapter();

        $select = $writeAdapter->select()
            ->useStraightJoin(true)
            ->from(
                ['e' => $this->getTable('catalog/product')],
                array_merge(['entity_id', 'type_id'], $staticFields),
            )
            ->join(
                ['website' => $this->getTable('catalog/product_website')],
                $writeAdapter->quoteInto(
                    'website.product_id=e.entity_id AND website.website_id=?',
                    $websiteId,
                ),
                [],
            )
            ->join(
                ['stock_status' => $this->getTable('cataloginventory/stock_status')],
                $writeAdapter->quoteInto(
                    'stock_status.product_id=e.entity_id AND stock_status.website_id=?',
                    $websiteId,
                ),
                ['in_stock' => 'stock_status'],
            );

        if (!is_null($productIds)) {
            $select->where('e.entity_id IN(?)', $productIds);
        }

        $select->where('e.entity_id>?', $lastProductId)
            ->limit($limit)
            ->order('e.entity_id');

        /**
         * Add additional external limitation
         */
        Mage::dispatchEvent('prepare_catalog_product_index_select', [
            'select'        => $select,
            'entity_field'  => new Maho\Db\Expr('e.entity_id'),
            'website_field' => new Maho\Db\Expr('website.website_id'),
            'store_field'   => $storeId,
        ]);

        $products = [];
        foreach ($writeAdapter->fetchAll($select) as $row) {
            $row['entity_id'] = (int) $row['entity_id'];
            $row['type_id'] = (string) $row['type_id'];
            $products[] = $row;
        }
        return $products;
    }

    /**
     * Reset search results
     *
     * @return $this
     */
    public function resetSearchResults(): static
    {
        Mage::dispatchEvent('catalogsearch_reset_search_result');
        return $this;
    }

    /**
     * Delete search index data for store
     *
     * @param int|null $storeId Store View Id
     * @param list<int>|null $productId the product IDs, or null for all products
     * @return $this
     */
    public function cleanIndex($storeId = null, $productId = null): static
    {
        if ($this->_engine) {
            $this->_engine->cleanIndex($storeId, $productId);
        }

        return $this;
    }

    /**
     * Prepare results for query
     *
     * @param Mage_CatalogSearch_Model_Fulltext $object
     * @param string $queryText
     * @param Mage_CatalogSearch_Model_Query $query
     * @return $this
     */
    public function prepareResult($object, $queryText, $query): static
    {
        $searchHelper = Mage::getResourceHelper('catalogsearch');

        $adapter = $this->_getWriteAdapter();
        $searchType = $object->getSearchType($query->getStoreId());

        $minWordLength = (int) $query->getMinQueryLength();
        $preparedTerms = $searchHelper->prepareTerms($queryText, (int) $query->getMaxQueryWords(), $minWordLength);

        $bind = [];
        $like = [];
        $likeCond = '';
        if ($searchType == Mage_CatalogSearch_Model_Fulltext::SEARCH_TYPE_LIKE
            || $searchType == Mage_CatalogSearch_Model_Fulltext::SEARCH_TYPE_COMBINE
        ) {
            $helper = Mage::getResourceHelper('core');
            $words = array_filter(
                Mage::helper('core/string')->splitWords($queryText, true),
                fn($word) => mb_strlen($word) >= $minWordLength,
            );
            foreach (array_slice($words, 0, (int) $query->getMaxQueryWords() ?: null) as $word) {
                $like[] = $helper->getCILike('s.data_index', $word, ['position' => 'any']);
            }

            if ($like) {
                $separator = Mage::getStoreConfig(Mage_CatalogSearch_Model_Fulltext::XML_PATH_CATALOG_SEARCH_SEPARATOR);
                $likeCond = '(' . implode(' ' . $separator . ' ', $like) . ')';
            } elseif ($searchType == Mage_CatalogSearch_Model_Fulltext::SEARCH_TYPE_LIKE) {
                $this->_foundData = [];
                return $this;
            }
        }

        $mainTableAlias = 's';
        $fields = ['product_id'];

        $select = $adapter->select()
            ->from([$mainTableAlias => $this->getMainTable()], $fields)
            ->joinInner(
                ['e' => $this->getTable('catalog/product')],
                'e.entity_id = s.product_id',
                [],
            )
            ->where($mainTableAlias . '.store_id = ?', (int) $query->getStoreId());

        $where = '';
        if ($searchType == Mage_CatalogSearch_Model_Fulltext::SEARCH_TYPE_FULLTEXT
            || $searchType == Mage_CatalogSearch_Model_Fulltext::SEARCH_TYPE_COMBINE
        ) {
            $bind[':query'] = implode(' ', $preparedTerms[0]);
            $where = $searchHelper->chooseFulltext($this->getMainTable(), $mainTableAlias, $select);
        }
        if ($likeCond != '' && $searchType == Mage_CatalogSearch_Model_Fulltext::SEARCH_TYPE_COMBINE) {
            $where .= ($where ? ' OR ' : '') . $likeCond;
        } elseif ($likeCond != '' && $searchType == Mage_CatalogSearch_Model_Fulltext::SEARCH_TYPE_LIKE) {
            $select->columns(['relevance' => new Maho\Db\Expr('0')]);
            $where = $likeCond;
        }

        $boostSku = Mage::getStoreConfigFlag(Mage_CatalogSearch_Model_Fulltext::XML_PATH_CATALOG_SEARCH_BOOST_SKU, $query->getStoreId())
            && $this->_getSearchableAttribute('sku');

        if ($boostSku) {
            $select->columns(['sku' => 'e.sku']);
        }

        if ($where != '') {
            $select->where($where);
        }

        if ($boostSku) {
            $rows = $adapter->fetchAll($select, $bind);
            $this->_foundData = [];
            $queryLower = mb_strtolower($queryText);
            foreach ($rows as $row) {
                $relevance = (float) $row['relevance'];
                $skuLower = mb_strtolower($row['sku']);
                if ($skuLower === $queryLower) {
                    $relevance += 10000;
                } elseif (str_starts_with($skuLower, $queryLower)) {
                    $relevance += 1000;
                } elseif (str_contains($skuLower, $queryLower)) {
                    $relevance += 100;
                }
                $this->_foundData[$row['product_id']] = $relevance;
            }
        } else {
            $this->_foundData = $adapter->fetchPairs($select, $bind);
        }

        return $this;
    }

    /**
     * Retrieve found data
     *
     * @return array<int|string, DbValue|float>
     */
    public function getFoundData(): array
    {
        return $this->_foundData;
    }

    /**
     * Retrieve EAV Config Singleton
     *
     * @return Mage_Eav_Model_Config
     */
    public function getEavConfig()
    {
        return Mage::getSingleton('eav/config');
    }

    /**
     * Retrieve searchable attributes
     *
     * @return array<int, Mage_Catalog_Model_Resource_Eav_Attribute> the attributes by attribute ID
     */
    protected function _getSearchableAttributes(?string $backendType = null): array
    {
        if (is_null($this->_searchableAttributes)) {
            $this->_searchableAttributes = [];

            $productAttributeCollection = Mage::getResourceModel('catalog/product_attribute_collection');

            if ($this->_engine && $this->_engine->allowAdvancedIndex()) {
                $productAttributeCollection->addToIndexFilter(true);
            } else {
                $productAttributeCollection->addSearchableAttributeFilter();
            }
            $attributes = $productAttributeCollection->getItems();

            Mage::dispatchEvent('catalogsearch_searchable_attributes_load_after', [
                'engine' => $this->_engine,
                'attributes' => $attributes,
            ]);

            $entity = $this->getEavConfig()
                ->getEntityType(Mage_Catalog_Model_Product::ENTITY)
                ->getEntity();

            foreach ($attributes as $attribute) {
                $attribute->setEntity($entity);
            }

            $this->_searchableAttributes = $attributes;
        }

        if (!is_null($backendType)) {
            $attributes = [];
            foreach ($this->_searchableAttributes as $attributeId => $attribute) {
                if ($attribute->getBackendType() == $backendType) {
                    $attributes[$attributeId] = $attribute;
                }
            }

            return $attributes;
        }

        return $this->_searchableAttributes;
    }

    /**
     * Retrieve searchable attribute by Id or code
     *
     * @param int|string $attribute
     * @return Mage_Eav_Model_Entity_Attribute_Abstract
     */
    protected function _getSearchableAttribute($attribute)
    {
        $attributes = $this->_getSearchableAttributes();
        if (is_numeric($attribute)) {
            if (isset($attributes[$attribute])) {
                return $attributes[$attribute];
            }
        } elseif (is_string($attribute)) {
            foreach ($attributes as $attributeModel) {
                if ($attributeModel->getAttributeCode() == $attribute) {
                    return $attributeModel;
                }
            }
        }

        return $this->getEavConfig()->getAttribute(Mage_Catalog_Model_Product::ENTITY, $attribute);
    }

    /**
     * Returns expression for field unification
     *
     * @param string $field
     * @param string $backendType
     * @return string
     */
    protected function _unifyField($field, $backendType = 'varchar')
    {
        $helper = Mage::getResourceHelper('catalogsearch');

        if ($backendType === 'datetime') {
            $fieldExpr = $this->_getReadAdapter()->getDateFormatSql($field, '%Y-%m-%d %H:%i:%s');
            $expr = $helper ? $helper->castField($fieldExpr) : $fieldExpr;
        } else {
            $expr = $helper ? $helper->castField($field) : $field;
        }
        return $expr;
    }

    /**
     * Load product(s) attributes
     *
     * @param array<int, int> $productIds the product IDs, by product ID
     * @param array<string, list<int>> $attributeTypes the attribute IDs, by backend type
     * @return array<int, array<int, DbValue>> the attribute values by attribute ID, by product ID
     */
    protected function _getProductAttributes(int $storeId, array $productIds, array $attributeTypes): array
    {
        $result  = [];
        $selects = [];
        $websiteId = Mage::app()->getStore($storeId)->getWebsiteId();
        $adapter = $this->_getWriteAdapter();
        $ifStoreValue = $adapter->getCheckSql('t_store.value_id > 0', 't_store.value', 't_default.value');
        foreach ($attributeTypes as $backendType => $attributeIds) {
            if ($attributeIds) {
                $tableName = $this->getTable(['catalog/product', $backendType]);
                $select = $adapter->select()
                    ->from(
                        ['t_default' => $tableName],
                        ['entity_id', 'attribute_id'],
                    )
                    ->joinLeft(
                        ['t_store' => $tableName],
                        $adapter->quoteInto(
                            't_default.entity_id=t_store.entity_id'
                                . ' AND t_default.attribute_id=t_store.attribute_id'
                                . ' AND t_store.store_id=?',
                            $storeId,
                        ),
                        ['value' => $this->_unifyField($ifStoreValue, $backendType)],
                    )
                    ->where('t_default.store_id=?', 0)
                    ->where('t_default.attribute_id IN (?)', $attributeIds)
                    ->where('t_default.entity_id IN (?)', $productIds);

                /**
                 * Add additional external limitation
                 */
                Mage::dispatchEvent('prepare_catalog_product_index_select', [
                    'select'        => $select,
                    'entity_field'  => new Maho\Db\Expr('t_default.entity_id'),
                    'website_field' => $websiteId,
                    'store_field'   => new Maho\Db\Expr('t_store.store_id'),
                ]);

                $selects[] = $select;
            }
        }

        if ($selects) {
            $select = $adapter->select()->union($selects, Maho\Db\Select::SQL_UNION_ALL);
            $query = $adapter->query($select);
            while ($row = $query->fetch()) {
                $result[(int) $row['entity_id']][(int) $row['attribute_id']] = $row['value'];
            }
        }

        return $result;
    }

    /**
     * Retrieve Product Type Instance
     *
     * @param string $typeId
     * @return Mage_Catalog_Model_Product_Type_Abstract
     */
    protected function _getProductTypeInstance($typeId)
    {
        if (!isset($this->_productTypes[$typeId])) {
            $productEmulator = $this->_getProductEmulator();
            $productEmulator->setTypeId($typeId);

            $this->_productTypes[$typeId] = Mage::getSingleton('catalog/product_type')
                ->factory($productEmulator);
        }
        return $this->_productTypes[$typeId];
    }

    /**
     * Return the IDs of the children of $productId, or null when the product type has no children
     *
     * @return list<int>|null
     */
    protected function _getProductChildrenIds(int $productId, string $typeId, ?int $websiteId = null): ?array
    {
        $typeInstance = $this->_getProductTypeInstance($typeId);
        $relation = $typeInstance->isComposite()
            ? $typeInstance->getRelationInfo()
            : false;

        if ($relation && $relation->getTable() && $relation->getParentFieldName() && $relation->getChildFieldName()) {
            $select = $this->_getReadAdapter()->select()
                ->from(
                    ['main' => $this->getTable($relation->getTable())],
                    [$relation->getChildFieldName()],
                )
                ->where("main.{$relation->getParentFieldName()} = ?", $productId);
            if (!is_null($relation->getWhere())) {
                $select->where($relation->getWhere());
            }

            Mage::dispatchEvent('prepare_product_children_id_list_select', [
                'select'        => $select,
                'entity_field'  => 'main.product_id',
                'website_field' => $websiteId,
            ]);

            return array_map(intval(...), $this->_getReadAdapter()->fetchCol($select));
        }

        return null;
    }

    /**
     * Return the children ids of each product in $products, with one query for each product type.
     * A product that is not composite gets null. A composite product without children gets an empty array.
     *
     * @param list<SearchableProduct> $products
     * @return array<int, list<int>|null> the child product IDs, by product ID
     */
    protected function _getProductChildrenIdsBatch(array $products, ?int $websiteId = null): array
    {
        $result = [];
        $productIdsByType = [];
        foreach ($products as $productData) {
            $result[$productData['entity_id']] = null;
            $productIdsByType[$productData['type_id']][] = $productData['entity_id'];
        }

        $adapter = $this->_getReadAdapter();
        foreach ($productIdsByType as $typeId => $productIds) {
            $typeInstance = $this->_getProductTypeInstance($typeId);
            $relation = $typeInstance->isComposite()
                ? $typeInstance->getRelationInfo()
                : false;
            if (!$relation || !$relation->getTable() || !$relation->getParentFieldName() || !$relation->getChildFieldName()) {
                continue;
            }

            foreach ($productIds as $productId) {
                $result[$productId] = [];
            }

            $parentField = $relation->getParentFieldName();
            $childField = $relation->getChildFieldName();
            $select = $adapter->select()
                ->from(
                    ['main' => $this->getTable($relation->getTable())],
                    ['parent_id' => $parentField, 'child_id' => $childField],
                )
                ->where("main.{$parentField} IN (?)", $productIds)
                ->order("main.{$childField}");
            if (!is_null($relation->getWhere())) {
                $select->where($relation->getWhere());
            }

            Mage::dispatchEvent('prepare_product_children_id_list_select', [
                'select'        => $select,
                'entity_field'  => 'main.product_id',
                'website_field' => $websiteId,
            ]);

            foreach ($adapter->fetchAll($select) as $row) {
                $result[(int) $row['parent_id']][] = (int) $row['child_id'];
            }
        }

        return $result;
    }

    /**
     * Return the number of products that the indexer reads in each step.
     */
    public function getIndexBatchSize(): int
    {
        $batchSize = Mage::getStoreConfigAsInt(self::XML_PATH_INDEX_BATCH_SIZE);
        return $batchSize > 0 ? $batchSize : self::DEFAULT_INDEX_BATCH_SIZE;
    }

    /**
     * Return the IDs of the children of $productId, or null when the product type has no children
     *
     * @return list<int>|null
     */
    protected function _getProductChildIds(int $productId, string $typeId): ?array
    {
        return $this->_getProductChildrenIds($productId, $typeId);
    }

    /**
     * Return an empty product, which the indexer fills with the few fields that the product type reads.
     */
    protected function _getProductEmulator(): Mage_Catalog_Model_Product
    {
        return Mage::getModel('catalog/product');
    }

    /**
     * Prepare Fulltext index value for product
     *
     * @param array<int, array<int, DbValue>> $indexData the attribute values by attribute ID, by product ID
     * @param SearchableProduct $productData
     */
    protected function _prepareProductIndex(array $indexData, array $productData, int $storeId): string
    {
        $index = [];

        foreach ($this->_getSearchableAttributes('static') as $attribute) {
            $attributeCode = $attribute->getAttributeCode();

            if (isset($productData[$attributeCode])) {
                $value = $this->_getAttributeValue($attribute->getId(), $productData[$attributeCode], $storeId);
                if ($value) {
                    //For grouped products
                    if (isset($index[$attributeCode])) {
                        if (!is_array($index[$attributeCode])) {
                            $index[$attributeCode] = [$index[$attributeCode]];
                        }
                        $index[$attributeCode][] = $value;
                    } else { //For other types of products
                        $index[$attributeCode] = $value;
                    }
                }
            }
        }

        foreach ($indexData as $entityId => $attributeData) {
            foreach ($attributeData as $attributeId => $attributeValue) {
                $value = $this->_getAttributeValue($attributeId, $attributeValue, $storeId);
                if (!is_null($value) && $value !== false) {
                    $attributeCode = $this->_getSearchableAttribute($attributeId)->getAttributeCode();

                    if (isset($index[$attributeCode])) {
                        $index[$attributeCode][$entityId] = $value;
                    } else {
                        $index[$attributeCode] = [$entityId => $value];
                    }
                }
            }
        }

        if (!$this->_engine->allowAdvancedIndex()) {
            $product = $this->_getProductEmulator()
                ->setId($productData['entity_id'])
                ->setTypeId($productData['type_id'])
                ->setStoreId($storeId);
            $typeInstance = $this->_getProductTypeInstance($productData['type_id']);
            if ($data = $typeInstance->getSearchableData($product)) {
                $index['options'] = $data;
            }
        }

        if (isset($productData['in_stock'])) {
            $index['in_stock'] = $productData['in_stock'];
        }

        if ($this->_engine) {
            return $this->_engine->prepareEntityIndex($index, $this->_separator);
        }

        return Mage::helper('catalogsearch')->prepareIndexdata($index, $this->_separator);
    }

    /**
     * Retrieve attribute source value for search
     *
     * @param int $attributeId
     * @param mixed $value
     * @param int $storeId
     * @return mixed
     */
    protected function _getAttributeValue($attributeId, $value, $storeId)
    {
        $attribute = $this->_getSearchableAttribute($attributeId);
        if (!$attribute->getIsSearchable()) {
            if ($this->_engine->allowAdvancedIndex()) {
                if ($attribute->getAttributeCode() === 'visibility') {
                    return $value;
                }
                if (!($attribute->getIsVisibleInAdvancedSearch()
                    || $attribute->getIsFilterable()
                    || $attribute->getIsFilterableInSearch()
                    || $attribute->getUsedForSortBy())) {
                    return null;
                }
            } else {
                return null;
            }
        }

        if ($attribute->usesSource()) {
            if ($this->_engine->allowAdvancedIndex()) {
                return $value;
            }

            $attribute->setStoreId($storeId);
            $value = $attribute->getSource()->getIndexOptionText($value);

            if (is_array($value)) {
                $value = implode($this->_separator, $value);
            } elseif (empty($value)) {
                $inputType = $attribute->getFrontend()->getInputType();
                if ($inputType === 'select' || $inputType === 'multiselect') {
                    return null;
                }
            }
        } elseif ($attribute->getBackendType() === 'datetime') {
            $value = $this->_getStoreDate($storeId, $value);
        } else {
            $inputType = $attribute->getFrontend()->getInputType();
            if ($inputType === 'price') {
                $value = Mage::app()->getStore($storeId)->roundPrice($value);
            }
        }

        $value = $value === null ? '' : preg_replace("#\s+#siu", ' ', trim(strip_tags($value)));

        return $value;
    }

    /**
     * Save Product index
     *
     * @param int $productId
     * @param int $storeId
     * @param string $index
     * @return $this
     */
    protected function _saveProductIndex($productId, $storeId, $index): static
    {
        if ($this->_engine) {
            $this->_engine->saveEntityIndex($productId, $storeId, $index);
        }

        return $this;
    }

    /**
     * Save Multiply Product indexes
     *
     * @param array<int, string> $productIndexes the index text, by product ID
     */
    protected function _saveProductIndexes(int $storeId, array $productIndexes): static
    {
        if ($this->_engine) {
            $this->_engine->saveEntityIndexes($storeId, $productIndexes);
        }

        return $this;
    }

    /**
     * Retrieve Date value for store
     *
     * @param int $storeId
     * @param string $date
     * @return string|null
     */
    protected function _getStoreDate($storeId, $date = null)
    {
        if (is_empty_date($date)) {
            return null;
        }

        // The value is a date of the catalog, so it keeps its day: the formatter does not convert the time zone
        $this->_dates[$storeId] ??= new IntlDateFormatter(
            Mage::getStoreConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_LOCALE, $storeId),
            IntlDateFormatter::SHORT,
            IntlDateFormatter::NONE,
            'UTC',
        );
        $formatted = $this->_dates[$storeId]->format(new DateTimeImmutable($date, new DateTimeZone('UTC')));

        return $formatted === false ? null : $formatted;
    }
}
