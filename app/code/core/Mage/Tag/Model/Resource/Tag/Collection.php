<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tag
 */

/**
 * @phpstan-import-type SqlCondition from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Tag_Model_Resource_Tag_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Use getFlag('store_filter') & setFlag('store_filter', true) instead.
     *
     * @var bool
     */
    protected $_isStoreFilter  = false;

    /**
     * Mapping for fields
     *
     * @var array<string, array<string, string|\Maho\Db\Expr>>|null
     */
    #[\Override]
    public $_map               = [
        'fields' => [
            'tag_id' => 'main_table.tag_id',
        ],
    ];

    /**
     * Define resource model and model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('tag/tag');
    }

    /**
     * Loads collection
     *
     * @param bool $printQuery
     * @param bool $logQuery
     * @return $this
     */
    #[\Override]
    public function load($printQuery = false, $logQuery = false): static
    {
        if ($this->isLoaded()) {
            return $this;
        }
        parent::load($printQuery, $logQuery);
        if ($this->getFlag('add_stores_after')) {
            $this->_addStoresVisibility();
        }
        return $this;
    }

    /**
     * Sett
     *
     * @param int $limit
     * @return $this
     */
    public function limit($limit): static
    {
        $this->getSelect()->limit($limit);
        return $this;
    }

    /**
     * Replacing popularity by sum of popularity and base_popularity
     *
     * @param int $limit
     * @return $this
     */
    public function addPopularity($limit = null): static
    {
        if (!$this->getFlag('popularity')) {
            $this->getSelect()
            ->joinLeft(
                ['relation' => $this->getTable('tag/relation')],
                'main_table.tag_id = relation.tag_id',
                [],
            )
            ->joinLeft(
                ['summary' => $this->getTable('tag/summary')],
                'relation.tag_id = summary.tag_id AND relation.store_id = summary.store_id',
                ['popularity' => 'MAX(summary.popularity)'],
            )
            ->group('main_table.tag_id');

            /*
             * Allow analytic function usage
             */
            $this->_useAnalyticFunction = true;

            if (!is_null($limit)) {
                $this->getSelect()->limit($limit);
            }

            $this->setFlag('popularity');
        }
        return $this;
    }

    /**
     * Adds summary
     *
     * @param int $storeId
     * @return $this
     */
    public function addSummary($storeId): static
    {
        if (!$this->getFlag('summary')) {
            $tableAlias = 'summary';
            $joinCondition = $this->getConnection()
                    ->quoteInto(' AND ' . $tableAlias . '.store_id IN(?)', $storeId);

            // Use MAX aggregates for PostgreSQL GROUP BY compatibility
            $this->getSelect()
                ->joinLeft(
                    [$tableAlias => $this->getTable('tag/summary')],
                    'main_table.tag_id = ' . $tableAlias . '.tag_id' . $joinCondition,
                    [
                        'store_id' => 'MAX(' . $tableAlias . '.store_id)',
                        'popularity' => 'MAX(' . $tableAlias . '.popularity)',
                        'customers' => 'MAX(' . $tableAlias . '.customers)',
                        'products' => 'MAX(' . $tableAlias . '.products)',
                    ],
                )
                ->group('main_table.tag_id');

            /*
             * Allow analytic function usage
             */
            $this->_useAnalyticFunction = true;

            $this->addFilterToMap('store_id', $tableAlias . '.store_id');
            $this->addFilterToMap('popularity', $tableAlias . '.popularity');
            $this->addFilterToMap('customers', $tableAlias . '.customers');
            $this->addFilterToMap('products', $tableAlias . '.products');

            $this->setFlag('summary', true);
        }
        return $this;
    }

    /**
     * Adds store visibility
     *
     * @return $this
     */
    public function addStoresVisibility(): static
    {
        $this->setFlag('add_stores_after', true);
        return $this;
    }

    /**
     * Adds store visibility
     *
     * @return $this
     */
    protected function _addStoresVisibility(): static
    {
        $tagIds = $this->getColumnValues('tag_id');

        $tagsStores = [];
        if (count($tagIds)) {
            $select = $this->getConnection()->select()
                ->from($this->getTable('tag/summary'), ['store_id', 'tag_id'])
                ->where('tag_id IN(?)', $tagIds);
            $tagsRaw = $this->getConnection()->fetchAll($select);

            foreach ($tagsRaw as $tag) {
                $tagsStores[$tag['tag_id']] ??= [];

                $tagsStores[$tag['tag_id']][] = $tag['store_id'];
            }
        }

        foreach ($this as $item) {
            if (isset($tagsStores[$item->getId()])) {
                $item->setStores($tagsStores[$item->getId()]);
            } else {
                $item->setStores([]);
            }
        }

        return $this;
    }

    /**
     * Adds field to filter
     *
     * @param string|list<string> $field
     * @param int|string|SqlCondition|null $condition
     */
    #[\Override]
    public function addFieldToFilter($field, $condition = null): static
    {
        if ($this->getFlag('relation') && $field == 'popularity') {
            // TOFIX
            $this->getSelect()->having(
                $this->_getConditionSql('COUNT(relation.tag_relation_id)', $condition),
            );
        } elseif ($this->getFlag('summary')
            && in_array($field, ['customers', 'products', 'uses', 'historical_uses', 'popularity'])
        ) {
            $this->getSelect()->where($this->_getConditionSql('summary.' . $field, $condition));
        } else {
            parent::addFieldToFilter($field, $condition);
        }
        return $this;
    }

    /**
     * Add select order
     *
     * @param string $field
     * @param string $direction
     * @return $this
     */
    #[\Override]
    public function setOrder($field, $direction = self::SORT_ORDER_DESC)
    {
        return parent::setOrder($this->_getSummaryOrderExpression($field), $direction);
    }

    /**
     * Add select order
     *
     * @param string $field
     * @param string $direction
     * @return $this
     */
    #[\Override]
    public function addOrder($field, $direction = self::SORT_ORDER_DESC): static
    {
        return parent::addOrder($this->_getSummaryOrderExpression($field), $direction);
    }

    /**
     * Ordering by summary columns must use the aggregate expression because
     * addSummary() groups the select by main_table.tag_id
     *
     * @param string $field
     * @return string
     */
    protected function _getSummaryOrderExpression($field)
    {
        if ($this->getFlag('summary')
            && is_string($field)
            && in_array($field, ['store_id', 'popularity', 'customers', 'products'])
        ) {
            return 'MAX(summary.' . $field . ')';
        }
        return $field;
    }

    /**
     * Get sql for get record count
     */
    #[\Override]
    public function getSelectCountSql(): Maho\Db\Select
    {
        $select = parent::getSelectCountSql();

        $select->reset(Maho\Db\Select::COLUMNS);
        $select->reset(Maho\Db\Select::GROUP);
        $select->reset(Maho\Db\Select::HAVING);
        $select->columns('COUNT(DISTINCT main_table.tag_id)');
        return $select;
    }

    /**
     * Add filter by store
     */
    public function addStoreFilter(int $storeId, bool $allFilter = true): static
    {
        if (!$this->getFlag('store_filter')) {
            // Join without selecting columns to avoid GROUP BY issues
            $this->getSelect()->joinLeft(
                ['summary_store' => $this->getTable('tag/summary')],
                'main_table.tag_id = summary_store.tag_id',
                [],
            );

            $this->getSelect()->where('summary_store.store_id IN (?)', $storeId);

            $this->getSelect()->group('main_table.tag_id');

            if ($this->getFlag('relation') && $allFilter) {
                $this->getSelect()->where('relation.store_id IN (?)', $storeId);
            }
            if ($this->getFlag('prelation') && $allFilter) {
                $this->getSelect()->where('prelation.store_id IN (?)', $storeId);
            }

            /*
             * Allow Analytic functions usage
             */

            $this->_useAnalyticFunction = true;

            $this->setFlag('store_filter', true);
        }

        return $this;
    }

    /**
     * Adds filtering by active
     *
     * @return $this
     */
    public function setActiveFilter(): static
    {
        $statusActive = Mage_Tag_Model_Tag_Relation::STATUS_ACTIVE;
        $this->getSelect()->where('relation.active = ?', $statusActive);
        if ($this->getFlag('prelation')) {
            $this->getSelect()->where('prelation.active = ?', $statusActive);
        }
        return $this;
    }

    /**
     * Adds filter by status
     *
     * @param int $status
     * @return $this
     */
    public function addStatusFilter($status): static
    {
        $this->getSelect()->where('main_table.status = ?', $status);
        return $this;
    }

    /**
     * Adds filter by product id
     *
     * @param int $productId
     * @return $this
     */
    public function addProductFilter($productId): static
    {
        $this->addFieldToFilter('relation.product_id', ['eq' => $productId]);
        if ($this->getFlag('prelation')) {
            $this->addFieldToFilter('prelation.product_id', ['eq' => $productId]);
        }
        return $this;
    }

    /**
     * Adds filter by customer id
     *
     * @param int $customerId
     * @return $this
     */
    public function addCustomerFilter($customerId): static
    {
        $this->getSelect()
            ->where('relation.customer_id = ?', $customerId);
        if ($this->getFlag('prelation')) {
            $this->getSelect()
                ->where('prelation.customer_id = ?', $customerId);
        }
        return $this;
    }

    /**
     * Adds grouping by tag id
     *
     * @return $this
     */
    public function addTagGroup(): static
    {
        $this->getSelect()->group('main_table.tag_id');
        $this->_useAnalyticFunction = true;
        return $this;
    }

    /**
     * Joins tag/relation table
     *
     * @return $this
     */
    public function joinRel(): static
    {
        $this->setFlag('relation', true);
        // Join without selecting columns to avoid GROUP BY issues
        $this->getSelect()->joinLeft(
            ['relation' => $this->getTable('tag/relation')],
            'main_table.tag_id=relation.tag_id',
            [],
        );
        return $this;
    }
}
