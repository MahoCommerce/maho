<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Model_Resource_Product_Indexer_Price extends Mage_Index_Model_Resource_Abstract
{
    /**
     * Default Product Type Price indexer resource model
     *
     * @var string
     */
    protected $_defaultPriceIndexer    = 'catalog/product_indexer_price_default';

    /**
     * Product Type Price indexer resource models
     *
     * @var array<string, Mage_Catalog_Model_Resource_Product_Indexer_Price_Interface>|null
     */
    protected ?array $_indexers = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product_index_price', 'entity_id');
    }

    /**
     * Retrieve parent ids and types by child id
     * Return array with key product_id and value as product type id
     *
     * @return array<int, string> the type ID of each parent product, by parent product ID
     */
    public function getProductParentsByChild(int $childId): array
    {
        $write = $this->_getWriteAdapter();
        $select = $write->select()
            ->from(['l' => $this->getTable('catalog/product_relation')], ['parent_id'])
            ->join(
                ['e' => $this->getTable('catalog/product')],
                'l.parent_id = e.entity_id',
                ['e.type_id'],
            )
            ->where('l.child_id = ?', $childId);

        return $write->fetchPairs($select);
    }

    /**
     * Process produce delete
     * If the deleted product was found in a composite product(s) update it
     *
     * @return $this
     */
    public function catalogProductDelete(Mage_Index_Model_Event $event): static
    {
        $data = $event->getNewData();
        if (empty($data['reindex_price_parent_ids'])) {
            return $this;
        }

        self::runWithTmpTableLock(function () use ($data): void {
            $this->clearTemporaryIndexTable();

            $processIds = array_keys($data['reindex_price_parent_ids']);
            $parentIds  = [];
            foreach ($data['reindex_price_parent_ids'] as $parentId => $parentType) {
                $parentIds[$parentType][$parentId] = $parentId;
            }

            $this->_copyRelationIndexData($processIds);
            foreach ($parentIds as $parentType => $entityIds) {
                $this->_getIndexer($parentType)->reindexEntity($entityIds);
            }

            $this->_copyIndexDataToMainTable($processIds);
        });

        return $this;
    }

    /**
     * Copy data from temporary index table to main table by defined ids
     *
     * @param array<int> $processIds the product IDs
     * @throws Exception
     */
    protected function _copyIndexDataToMainTable(array $processIds): static
    {
        $write = $this->_getWriteAdapter();
        $this->beginTransaction();
        try {
            // remove old index
            $where = $write->quoteInto('entity_id IN(?)', $processIds);
            $write->delete($this->getMainTable(), $where);

            // remove additional data from index
            $where = $write->quoteInto('entity_id NOT IN(?)', $processIds);
            $write->delete($this->getIdxTable(), $where);

            // insert new index
            $this->insertFromTable($this->getIdxTable(), $this->getMainTable());

            $this->commit();
        } catch (Exception $e) {
            $this->rollBack();
            throw $e;
        }

        return $this;
    }

    /**
     * Process product save.
     * Method is responsible for index support
     * when product was saved and changed attribute(s) has an effect on price.
     *
     * @return $this
     */
    public function catalogProductSave(Mage_Index_Model_Event $event): static
    {
        $productId = (int) $event->getEntityPk();
        $data = $event->getNewData();

        /**
         * Check if price attribute values were updated
         */
        if (!isset($data['reindex_price'])) {
            return $this;
        }

        self::runWithTmpTableLock(function () use ($productId, $data): void {
            $this->clearTemporaryIndexTable();
            $this->_prepareWebsiteDateTable();

            $indexer = $this->_getIndexer($data['product_type_id']);
            $processIds = [$productId];
            if ($indexer->getIsComposite()) {
                $this->_copyRelationIndexData($processIds);
                $this->_prepareTierPriceIndex($processIds);
                $this->_prepareGroupPriceIndex($processIds);
                $indexer->reindexEntity($processIds);
            } else {
                $parentIds = $this->getProductParentsByChild($productId);

                if ($parentIds) {
                    $processIds = array_merge($processIds, array_keys($parentIds));
                    $this->_copyRelationIndexData(array_keys($parentIds), [$productId]);
                    $this->_prepareTierPriceIndex($processIds);
                    $this->_prepareGroupPriceIndex($processIds);
                    $indexer->reindexEntity([$productId]);

                    $parentByType = [];
                    foreach ($parentIds as $parentId => $parentType) {
                        $parentByType[$parentType][$parentId] = $parentId;
                    }

                    foreach ($parentByType as $parentType => $entityIds) {
                        $this->_getIndexer($parentType)->reindexEntity($entityIds);
                    }
                } else {
                    $this->_prepareTierPriceIndex($processIds);
                    $this->_prepareGroupPriceIndex($processIds);
                    $indexer->reindexEntity($processIds);
                }
            }

            $this->_copyIndexDataToMainTable($processIds);
        });

        return $this;
    }

    /**
     * Process product mass update action
     *
     * @return $this
     */
    public function catalogProductMassAction(Mage_Index_Model_Event $event): static
    {
        $data = $event->getNewData();
        if (empty($data['reindex_price_product_ids'])) {
            return $this;
        }

        $processIds = array_map(intval(...), $data['reindex_price_product_ids']);

        $write  = $this->_getWriteAdapter();
        $select = $write->select()
            ->from($this->getTable('catalog/product'), 'COUNT(*)');
        $pCount = (int) $write->fetchOne($select);

        // if affected more 30% of all products - run reindex all products
        if ($pCount * 0.3 < count($processIds)) {
            return $this->reindexAll();
        }

        // calculate relations
        $select = $write->select()
            ->from($this->getTable('catalog/product_relation'), 'COUNT(DISTINCT parent_id)')
            ->where('child_id IN(?)', $processIds);
        $aCount = (int) $write->fetchOne($select);
        $select = $write->select()
            ->from($this->getTable('catalog/product_relation'), 'COUNT(DISTINCT child_id)')
            ->where('parent_id IN(?)', $processIds);
        $bCount = (int) $write->fetchOne($select);

        // if affected with relations more 30% of all products - run reindex all products
        if ($pCount * 0.3 < count($processIds) + $aCount + $bCount) {
            return $this->reindexAll();
        }
        $this->reindexProductIds($processIds);
        return $this;
    }

    /**
     * Reindex product prices for specified product ids
     *
     * @param array<int> $ids the product IDs
     */
    public function reindexProductIds(array $ids): static
    {
        if (empty($ids)) {
            return $this;
        }
        self::runWithTmpTableLock(function () use ($ids): void {
            $this->clearTemporaryIndexTable();
            $write  = $this->_getWriteAdapter();
            // retrieve products types
            $select = $write->select()
                ->from($this->getTable('catalog/product'), ['entity_id', 'type_id'])
                ->where('entity_id IN(?)', $ids);
            $pairs  = $write->fetchPairs($select);
            $byType = [];
            foreach ($pairs as $productId => $productType) {
                $byType[$productType][$productId] = $productId;
            }

            $compositeIds    = [];
            $notCompositeIds = [];

            foreach ($byType as $productType => $entityIds) {
                $indexer = $this->_getIndexer($productType);
                if ($indexer->getIsComposite()) {
                    $compositeIds += $entityIds;
                } else {
                    $notCompositeIds += $entityIds;
                }
            }

            if (!empty($notCompositeIds)) {
                $select = $write->select()
                    ->from(
                        ['l' => $this->getTable('catalog/product_relation')],
                        'parent_id',
                    )
                    ->join(
                        ['e' => $this->getTable('catalog/product')],
                        'e.entity_id = l.parent_id',
                        ['type_id'],
                    )
                    ->where('l.child_id IN(?)', $notCompositeIds);
                $pairs  = $write->fetchPairs($select);
                $known = array_flip($ids);
                foreach ($pairs as $productId => $productType) {
                    if (!isset($known[$productId])) {
                        $known[$productId] = true;
                        $ids[] = $productId;
                        $byType[$productType][$productId] = $productId;
                        $compositeIds[$productId] = $productId;
                    }
                }
            }

            if (!empty($compositeIds)) {
                $this->_copyRelationIndexData($compositeIds, $notCompositeIds);
            }

            $this->_prepareWebsiteDateTable();
            $this->_prepareTierPriceIndex($ids);
            $this->_prepareGroupPriceIndex($ids);

            $indexers = $this->getTypeIndexers();
            foreach ($indexers as $indexer) {
                if (!empty($byType[$indexer->getTypeId()])) {
                    $indexer->reindexEntity($byType[$indexer->getTypeId()]);
                }
            }

            $this->_copyIndexDataToMainTable($ids);
        });
        return $this;
    }

    /**
     * Retrieve Price indexer by Product Type
     *
     * @param string|array<int<0, max>|string, bool|int|list<int|string>|string|null>|bool|int|null $productTypeId
     * @throws Mage_Core_Exception
     */
    protected function _getIndexer(string|array|bool|int|null $productTypeId): Mage_Catalog_Model_Resource_Product_Indexer_Price_Interface
    {
        $types = $this->getTypeIndexers();
        if (!isset($types[$productTypeId])) {
            Mage::throwException(Mage::helper('catalog')->__('Unsupported product type "%s".', $productTypeId));
        }
        return $types[$productTypeId];
    }

    /**
     * Retrieve price indexers per product type
     *
     * @return array<string, Mage_Catalog_Model_Resource_Product_Indexer_Price_Interface>
     * @throws \RuntimeException
     */
    public function getTypeIndexers(): array
    {
        if (is_null($this->_indexers)) {
            $this->_indexers = [];
            $types = Mage::getSingleton('catalog/product_type')->getTypesByPriority();
            foreach ($types as $typeId => $typeInfo) {
                $modelName = $typeInfo['price_indexer'] ?? $this->_defaultPriceIndexer;
                $isComposite = !empty($typeInfo['composite']);
                $indexer = Mage::getResourceModel($modelName);
                if (!$indexer instanceof Mage_Catalog_Model_Resource_Product_Indexer_Price_Interface) {
                    throw new \RuntimeException("Resource model {$modelName} is not a price indexer.");
                }
                $indexer->setTypeId($typeId)
                    ->setIsComposite($isComposite);

                $this->_indexers[$typeId] = $indexer;
            }
        }

        return $this->_indexers;
    }

    /**
     * Rebuild all index data
     *
     * @return $this
     */
    #[\Override]
    public function reindexAll(): static
    {
        $this->useIdxTable(true);
        // A partial reindex rebuilds the same website date, tier price and group price tables
        self::runWithTmpTableLock(function (): void {
            $this->clearTemporaryIndexTable();
            $this->_prepareWebsiteDateTable();
            $this->_prepareTierPriceIndex();
            $this->_prepareGroupPriceIndex();

            $indexers = $this->getTypeIndexers();
            foreach ($indexers as $indexer) {
                /** @var Mage_Catalog_Model_Resource_Product_Indexer_Price_Interface $indexer */
                $indexer->reindexAll();
            }

            $this->syncData();
        });
        return $this;
    }

    /**
     * Retrieve table name for product tier price index
     *
     * @return string
     */
    protected function _getTierPriceIndexTable()
    {
        return $this->getTable('catalog/product_index_tier_price');
    }

    /**
     * Retrieve table name for product group price index
     *
     * @return string
     */
    protected function _getGroupPriceIndexTable()
    {
        return $this->getTable('catalog/product_index_group_price');
    }

    /**
     * Prepare tier price index table
     *
     * @param array<int>|null $entityIds the product IDs, or null for all products
     */
    protected function _prepareTierPriceIndex(?array $entityIds = null): static
    {
        $write = $this->_getWriteAdapter();
        $table = $this->_getTierPriceIndexTable();
        $write->delete($table, empty($entityIds) ? '' : $write->quoteInto('entity_id IN(?)', $entityIds));

        $websiteExpression = $write->getCheckSql('tp.website_id = 0', $write->getRoundSql('tp.value * cwd.rate', 4), 'tp.value');
        $select = $write->select()
            ->from(
                ['tp' => $this->getValueTable('catalog/product', 'tier_price')],
                ['entity_id'],
            )
            ->join(
                ['cg' => $this->getTable('customer/customer_group')],
                'tp.all_groups = 1 OR (tp.all_groups = 0 AND tp.customer_group_id = cg.customer_group_id)',
                ['customer_group_id'],
            )
            ->join(
                ['cw' => $this->getTable('core/website')],
                'tp.website_id = 0 OR tp.website_id = cw.website_id',
                ['website_id'],
            )
            ->join(
                ['cwd' => $this->_getWebsiteDateTable()],
                'cw.website_id = cwd.website_id',
                [],
            )
            ->where('cw.website_id != 0')
            ->columns(new Maho\Db\Expr("MIN({$websiteExpression})"))
            ->group(['tp.entity_id', 'cg.customer_group_id', 'cw.website_id']);

        if (!empty($entityIds)) {
            $select->where('tp.entity_id IN(?)', $entityIds);
        }

        $query = $select->insertFromSelect($table, [], false);
        $write->query($query);

        return $this;
    }

    /**
     * Prepare group price index table
     *
     * @param array<int>|null $entityIds the product IDs, or null for all products
     */
    protected function _prepareGroupPriceIndex(?array $entityIds = null): static
    {
        $write = $this->_getWriteAdapter();
        $table = $this->_getGroupPriceIndexTable();
        $write->delete($table, empty($entityIds) ? '' : $write->quoteInto('entity_id IN(?)', $entityIds));

        $websiteExpression = $write->getCheckSql('gp.website_id = 0', $write->getRoundSql('gp.value * cwd.rate', 4), 'gp.value');
        $select = $write->select()
            ->from(
                ['gp' => $this->getValueTable('catalog/product', 'group_price')],
                ['entity_id'],
            )
            ->join(
                ['cg' => $this->getTable('customer/customer_group')],
                'gp.all_groups = 1 OR (gp.all_groups = 0 AND gp.customer_group_id = cg.customer_group_id)',
                ['customer_group_id'],
            )
            ->join(
                ['cw' => $this->getTable('core/website')],
                'gp.website_id = 0 OR gp.website_id = cw.website_id',
                ['website_id'],
            )
            ->join(
                ['cwd' => $this->_getWebsiteDateTable()],
                'cw.website_id = cwd.website_id',
                [],
            )
            ->where('cw.website_id != 0')
            ->columns(new Maho\Db\Expr("MIN({$websiteExpression})"))
            ->group(['gp.entity_id', 'cg.customer_group_id', 'cw.website_id']);

        if (!empty($entityIds)) {
            $select->where('gp.entity_id IN(?)', $entityIds);
        }

        $query = $select->insertFromSelect($table, [], false);
        $write->query($query);

        return $this;
    }

    /**
     * Copy relations product index from primary index to temporary index table by parent entity
     *
     * @param array<int> $parentIds the parent product IDs
     * @param array<int>|null $excludeIds the child product IDs to skip
     */
    protected function _copyRelationIndexData(array $parentIds, ?array $excludeIds = null): static
    {
        $write    = $this->_getWriteAdapter();
        $children = $write->select()
            ->distinct()
            ->from($this->getTable('catalog/product_relation'), ['child_id'])
            ->where('parent_id IN(?)', $parentIds);
        if (!empty($excludeIds)) {
            $children->where('child_id NOT IN(?)', $excludeIds);
        }

        $select = $write->select()
            ->from($this->getMainTable())
            ->where('entity_id IN (' . $children . ')');
        $write->query($select->insertFromSelect($this->getIdxTable(), [], false));

        return $this;
    }

    /**
     * Retrieve website current dates table name
     *
     * @return string
     */
    protected function _getWebsiteDateTable()
    {
        return $this->getTable('catalog/product_index_website');
    }

    /**
     * Prepare website current dates table
     *
     * @return $this
     */
    protected function _prepareWebsiteDateTable(): static
    {
        $write = $this->_getWriteAdapter();

        $select = $write->select()
            ->from(
                ['cw' => $this->getTable('core/website')],
                ['website_id'],
            )
            ->join(
                ['csg' => $this->getTable('core/store_group')],
                'cw.default_group_id = csg.group_id',
                ['store_id' => 'default_store_id'],
            )
            ->where('cw.website_id != 0');

        $data = [];
        foreach ($write->fetchAll($select) as $item) {
            $store = Mage::app()->getStore($item['store_id']);
            if (!$store) {
                continue;
            }

            // Every price indexer inner joins this table: a website with no rate sells nothing,
            // so leaving its row out drops its catalog from the index in one place
            $rate = Mage::helper('catalog')->getWebsitePriceRate($store);
            if ($rate === null) {
                continue;
            }

            $storeNow = Mage::app()->getLocale()->utcToStore($store);
            $data[] = [
                'website_id'   => (int) $item['website_id'],
                'website_date' => Mage::app()->getLocale()->formatDateForDb($storeNow, withTime: false),
                'rate'         => $rate,
            ];
        }

        $write->beginTransaction();
        try {
            $table = $this->_getWebsiteDateTable();
            $write->delete($table);

            if ($data) {
                $write->insertMultiple($table, $data);
            }
            $write->commit();
        } catch (Exception $e) {
            $write->rollBack();
            throw $e;
        }

        return $this;
    }

    /**
     * Retrieve temporary index table name
     *
     * @return string
     */
    #[\Override]
    public function getIdxTable(?string $table = null)
    {
        if ($this->useIdxTable()) {
            return $this->getTable('catalog/product_price_indexer_idx');
        }
        return $this->getTable('catalog/product_price_indexer_tmp');
    }
}
