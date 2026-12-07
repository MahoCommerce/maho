<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tag
 */

class Mage_Tag_Model_Resource_Product_Collection extends Mage_Catalog_Model_Resource_Product_Collection
{
    /**
     * Customer Id Filter
     */
    protected ?int $_customerFilterId = null;

    /**
     * Tag Id Filter
     */
    protected ?int $_tagIdFilter = null;

    /**
     * Initialize collection select
     *
     * @return $this
     */
    #[\Override]
    protected function _initSelect(): static
    {
        parent::_initSelect();

        $this->_joinFields();
        $this->getSelect()->group('e.entity_id');

        /*
         * Allow analytic function usage
         */
        $this->_useAnalyticFunction = true;

        return $this;
    }

    /**
     * Add tag visibility on stores
     *
     * @return $this
     */
    public function addStoresVisibility(): static
    {
        $this->setFlag('add_stores_after', true);
        return $this;
    }

    /**
     * Add tag visibility on stores process
     *
     * @return $this
     */
    protected function _addStoresVisibility(): static
    {
        $tagIds = [];
        foreach ($this as $item) {
            $tagIds[] = $item->getTagId();
        }

        $tagsStores = [];
        if (count($tagIds)) {
            $select = $this->getConnection()->select()
                ->from($this->getTable('tag/relation'), ['store_id', 'tag_id'])
                ->where('tag_id IN(?)', $tagIds);
            $tagsRaw = $this->getConnection()->fetchAll($select);
            foreach ($tagsRaw as $tag) {
                $tagsStores[$tag['tag_id']] ??= [];

                $tagsStores[$tag['tag_id']][] = $tag['store_id'];
            }
        }

        foreach ($this as $item) {
            if (isset($tagsStores[$item->getTagId()])) {
                $item->setStores($tagsStores[$item->getTagId()]);
            } else {
                $item->setStores([]);
            }
        }

        return $this;
    }

    /**
     * Add group by tag
     *
     * @return $this
     */
    public function addGroupByTag(): static
    {
        $this->getSelect()->group('relation.tag_relation_id');
        return $this;
    }

    /**
     * Add Store ID filter
     *
     * @param Mage_Core_Model_Store|int|string|bool|null $store
     */
    #[\Override]
    public function addStoreFilter($store = null): static
    {
        if ($store instanceof Mage_Core_Model_Store) {
            $store = $store->getId();
        }
        if (!is_null($store)) {
            $this->getSelect()->where('relation.store_id IN (?)', $store);
        }
        return $this;
    }

    /**
     * Filter the relations by the customer with the ID $customerId.
     * When $customerId is ['null' => true], keep the relations that have no customer.
     * When $customerId is ['null' => false], keep the relations that have a customer.
     * When $customerId is null, as for a guest, keep no relation.
     *
     * @param int|array{null: bool}|null $customerId
     */
    public function addCustomerFilter(int|array|null $customerId): static
    {
        if (is_array($customerId)) {
            $condition = $customerId['null'] ? 'IS NULL' : 'IS NOT NULL';
            $this->getSelect()->where('relation.customer_id ' . $condition);
            return $this;
        }
        if ($customerId === null) {
            $this->getSelect()->where('1 = 0');
            return $this;
        }
        $this->getSelect()->where('relation.customer_id = ?', $customerId);
        $this->_customerFilterId = $customerId;
        return $this;
    }

    /**
     * Set tag filter
     *
     * @param int $tagId
     * @return $this
     */
    public function addTagFilter(int|string|null $tagId): static
    {
        $this->getSelect()->where('relation.tag_id = ?', $tagId);
        $this->setFlag('distinct', true);
        return $this;
    }

    /**
     * Add tag status filter
     *
     * @return $this
     */
    public function addStatusFilter(int $status): static
    {
        $this->getSelect()->where('t.status = ?', $status);
        return $this;
    }

    /**
     * Set DESC order to collection
     *
     * @return $this
     */
    public function setDescOrder(string $dir = 'DESC'): static
    {
        // Aggregate keeps the ORDER BY legal under strict GROUP BY (collection groups
        // by e.entity_id); MAX() orders products by their most recent tag relation
        $this->setOrder('MAX(relation.tag_relation_id)', $dir);
        return $this;
    }

    /**
     * Add Popularity
     *
     * @param int $tagId
     * @param int $storeId
     * @return $this
     */
    public function addPopularity(?int $tagId, ?int $storeId = null): static
    {
        $tagRelationTable = $this->getTable('tag/relation');

        $condition = [
            'prelation.product_id=e.entity_id',
        ];

        if (!is_null($storeId)) {
            $condition[] = $this->getConnection()->quoteInto('prelation.store_id = ?', $storeId);
        }
        $condition = implode(' AND ', $condition);
        $innerSelect = $this->getConnection()->select()
            ->from(
                ['relation' => $tagRelationTable],
                ['product_id', 'store_id', 'popularity' => 'COUNT(DISTINCT relation.tag_relation_id)'],
            )
            ->where('relation.tag_id = ?', $tagId)
            ->group(['product_id', 'store_id']);

        $this->getSelect()
            ->joinLeft(
                ['prelation' => $innerSelect],
                $condition,
                ['popularity' => new Maho\Db\Expr('MAX(prelation.popularity)')],
            );

        $this->_tagIdFilter = $tagId;
        $this->setFlag('prelation', true);
        return $this;
    }

    /**
     * Add Popularity Filter
     *
     * @param array<string, int>|array<int|string, array<int|string, array<int|string, bool|float|int|Maho\Db\Expr|string|null>|bool|DateTime|float|int|Maho\Db\Expr|Maho\Db\Select|string|null>|bool|DateTime|float|int|Maho\Db\Expr|Maho\Db\Select|string|null>|int|null $condition
     * @return $this
     */
    public function addPopularityFilter(array|int|null $condition): static
    {
        $tagRelationTable = Mage::getSingleton('core/resource')
            ->getTableName('tag/relation');

        $select = $this->getConnection()->select()
            ->from($tagRelationTable, ['product_id', 'popularity' => 'COUNT(DISTINCT tag_relation_id)'])
            ->where('tag_id = :tag_id')
            ->group('product_id')
            ->having($this->_getConditionSql('popularity', $condition));

        $prodIds = [];
        foreach ($this->getConnection()->fetchAll($select, ['tag_id' => $this->_tagIdFilter]) as $item) {
            $prodIds[] = $item['product_id'];
        }

        if (count($prodIds)) {
            $this->getSelect()->where('e.entity_id IN(?)', $prodIds);
        } else {
            $this->getSelect()->where('e.entity_id IN(0)');
        }

        return $this;
    }

    /**
     * Set tag active filter to collection
     *
     * @return $this
     */
    public function setActiveFilter(): static
    {
        $active = Mage_Tag_Model_Tag_Relation::STATUS_ACTIVE;
        $this->getSelect()->where('relation.active = ?', $active);
        if ($this->getFlag('prelation')) {
            $this->getSelect()->where('prelation.active = ?', $active);
        }
        return $this;
    }

    /**
     * Add Product Tags
     *
     * @return $this
     */
    public function addProductTags(?int $storeId = null): static
    {
        foreach ($this->getItems() as $item) {
            $tagsCollection = Mage::getModel('tag/tag')->getResourceCollection();

            if (!is_null($storeId)) {
                $tagsCollection->addStoreFilter($storeId);
            }

            $tagsCollection->addPopularity()
                ->addProductFilter($item->getEntityId())
                ->addCustomerFilter((int) $this->_customerFilterId)
                ->setActiveFilter();

            $tagsCollection->load();
            $item->setProductTags($tagsCollection);
        }

        return $this;
    }

    /**
     * Join fields process
     *
     * @return $this
     */
    protected function _joinFields(): static
    {
        $tagTable           = $this->getTable('tag/tag');
        $tagRelationTable   = $this->getTable('tag/relation');

        $this->addAttributeToSelect('name')
            ->addAttributeToSelect('price')
            ->addAttributeToSelect('image');

        $this->getSelect()
            ->join(['relation' => $tagRelationTable], 'relation.product_id = e.entity_id', [
                'product_id'    => new Maho\Db\Expr('MIN(relation.product_id)'),
                'item_store_id' => new Maho\Db\Expr('MIN(relation.store_id)'),
            ])
            ->join(
                ['t' => $tagTable],
                't.tag_id = relation.tag_id',
                [
                    'tag_id'     => new Maho\Db\Expr('MIN(t.tag_id)'),
                    'tag_status' => new Maho\Db\Expr('MIN(t.status)'),
                    'tag_name'   => new Maho\Db\Expr('MIN(t.name)'),
                    'store_id'   => new Maho\Db\Expr(
                        'MIN(' . $this->getConnection()->getCheckSql(
                            't.first_store_id = 0',
                            'relation.store_id',
                            't.first_store_id',
                        ) . ')',
                    ),
                ],
            );

        return $this;
    }

    /**
     * After load adding data
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();

        if ($this->getFlag('add_stores_after')) {
            $this->_addStoresVisibility();
        }

        if (count($this) > 0) {
            Mage::dispatchEvent('tag_tag_product_collection_load_after', [
                'collection' => $this,
            ]);
        }

        return $this;
    }

    /**
     * Render SQL for retrieve product count
     */
    #[\Override]
    public function getSelectCountSql(): Maho\Db\Select
    {
        $countSelect = clone $this->getSelect();

        $countSelect->reset(Maho\Db\Select::COLUMNS);
        $countSelect->reset(Maho\Db\Select::ORDER);
        $countSelect->reset(Maho\Db\Select::LIMIT_COUNT);
        $countSelect->reset(Maho\Db\Select::LIMIT_OFFSET);
        $countSelect->reset(Maho\Db\Select::GROUP);

        if ($this->getFlag('group_tag')) {
            $field = 'relation.tag_id';
        } else {
            $field = 'e.entity_id';
        }
        $expr = new Maho\Db\Expr('COUNT('
            . ($this->getFlag('distinct') ? 'DISTINCT ' : '')
            . $field . ')');

        $countSelect->columns($expr);

        return $countSelect;
    }

    /**
     * Treat "order by" items as attributes to sort
     *
     * @return $this
     */
    #[\Override]
    protected function _renderOrders(): static
    {
        if (!$this->_isOrdersRendered) {
            parent::_renderOrders();

            $orders = $this->getSelect()
                ->getPart(Maho\Db\Select::ORDER);

            $appliedOrders = [];
            foreach ($orders as $order) {
                $appliedOrders[(string) $order[0]] = true;
            }

            foreach ($this->_orders as $field => $direction) {
                if (empty($appliedOrders[$field])) {
                    $this->_select->order(new Maho\Db\Expr($field . ' ' . $direction));
                }
            }
        }
        return $this;
    }

    /**
     * Set Id Fieldname as Tag Relation Id
     *
     * @return $this
     */
    public function setRelationId(): static
    {
        $this->_setIdFieldName('tag_relation_id');
        return $this;
    }
}
