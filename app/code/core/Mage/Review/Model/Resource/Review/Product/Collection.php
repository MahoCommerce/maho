<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

declare(strict_types=1);

/**
 * @phpstan-import-type SqlCondition from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Review_Model_Resource_Review_Product_Collection extends Mage_Catalog_Model_Resource_Product_Collection
{
    /**
     * Entities alias
     *
     * @var array<string, string>
     */
    protected array $_entitiesAlias = [];

    /**
     * Review store table
     */
    protected ?string $_reviewStoreTable = null;

    /**
     * Add store data flag
     */
    protected bool $_addStoreDataFlag     = false;

    /**
     * Filter by stores for the collection
     *
     * @var array<int|string, int|string>
     */
    protected array $_storesIds = [];

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product');
        $this->setRowIdFieldName('review_id');
        $this->_reviewStoreTable = Mage::getSingleton('core/resource')->getTableName('review/review_store');
        $this->_initTables();
    }

    /**
     * init select
     *
     * @return $this
     */
    #[\Override]
    protected function _initSelect(): static
    {
        parent::_initSelect();
        $this->_joinFields();
        return $this;
    }

    /**
     * Adds store filter into array
     *
     * @return $this
     */
    #[\Override]
    public function addStoreFilter(Mage_Core_Model_Store|string|int|bool|null $storeId = null): static
    {
        $storeId ??= $this->getStoreId();

        parent::addStoreFilter($storeId);

        $storeId = [$storeId];

        if (!empty($this->_storesIds)) {
            $this->_storesIds = array_intersect($this->_storesIds, $storeId);
        } else {
            $this->_storesIds = $storeId;
        }

        return $this;
    }

    /**
     * Adds specific store id into array
     *
     * @param int|string|array<int|string, int|string> $storeId
     */
    public function setStoreFilter(int|string|array $storeId): static
    {
        if (is_array($storeId) && isset($storeId['eq'])) {
            $storeId = array_shift($storeId);
        }

        if (!is_array($storeId)) {
            $storeId = [$storeId];
        }

        if (!empty($this->_storesIds)) {
            $this->_storesIds = array_intersect($this->_storesIds, $storeId);
        } else {
            $this->_storesIds = $storeId;
        }

        return $this;
    }

    /**
     * Applies all store filters in one place to prevent multiple joins in select
     *
     * @return $this
     */
    protected function _applyStoresFilterToSelect(?\Maho\Db\Select $select = null): static
    {
        $adapter = $this->getConnection();
        $storesIds = $this->_storesIds;
        $select ??= $this->getSelect();

        if (count($storesIds) == 1) {
            $storesIds = array_shift($storesIds);
        }

        if (is_array($storesIds) && !empty($storesIds)) {
            // Use a subquery instead of JOIN+GROUP BY to avoid ONLY_FULL_GROUP_BY violations.
            // The subquery filters to reviews that exist in any of the requested stores
            // without adding extra rows (no GROUP BY needed, cardinality is preserved).
            $subquery = $adapter->select()
                ->from(['rs' => $this->_reviewStoreTable], ['rs.review_id'])
                ->where($adapter->prepareSqlCondition('rs.store_id', ['in' => $storesIds]));
            $select->where('rt.review_id IN (?)', new \Maho\Db\Expr('(' . $subquery . ')'));
        } else {
            $select->join(
                ['store' => $this->_reviewStoreTable],
                $adapter->quoteInto('rt.review_id=store.review_id AND store.store_id = ?', (int) $storesIds),
                [],
            );
        }

        return $this;
    }

    /**
     * Add stores data
     *
     * @return $this
     */
    public function addStoreData(): static
    {
        $this->_addStoreDataFlag = true;
        return $this;
    }

    /**
     * Add customer filter
     *
     * @return $this
     */
    public function addCustomerFilter(int $customerId): static
    {
        $this->getSelect()
            ->where('rdt.customer_id = ?', $customerId);
        return $this;
    }

    /**
     * Add entity filter
     *
     * @return $this
     */
    public function addEntityFilter(int $entityId): static
    {
        $this->getSelect()
            ->where('rt.entity_pk_value = ?', $entityId);
        return $this;
    }

    /**
     * Add status filter
     *
     * @return $this
     */
    public function addStatusFilter(int $status): static
    {
        $this->getSelect()
            ->where('rt.status_id = ?', $status);
        return $this;
    }

    /**
     * Set date order
     *
     * @return $this
     */
    public function setDateOrder(string $dir = 'DESC'): static
    {
        $this->setOrder('rt.created_at', $dir);
        return $this;
    }

    /**
     * Add review summary
     *
     * @return $this
     */
    public function addReviewSummary(): static
    {
        if (!Mage::helper('review')->isModuleEnabled('Mage_Rating')) {
            return $this;
        }
        foreach ($this->getItems() as $item) {
            $model = Mage::getModel('rating/rating');
            $model->getReviewSummary($item->getReviewId());
            $item->addData($model->getData());
        }
        return $this;
    }

    /**
     * Add rote votes
     *
     * @return $this
     */
    public function addRateVotes(): static
    {
        if (!Mage::helper('review')->isModuleEnabled('Mage_Rating')) {
            return $this;
        }
        foreach ($this->getItems() as $item) {
            $votesCollection = Mage::getModel('rating/rating_option_vote')
                ->getResourceCollection()
                ->setEntityPkFilter((int) $item->getEntityId())
                ->setStoreFilter(Mage::app()->getStore()->getId())
                ->load();
            $item->setRatingVotes($votesCollection);
        }
        return $this;
    }

    /**
     * join fields to entity
     *
     * @return $this
     */
    protected function _joinFields(): static
    {
        $reviewTable = Mage::getSingleton('core/resource')->getTableName('review/review');
        $reviewDetailTable = Mage::getSingleton('core/resource')->getTableName('review/review_detail');

        $this->addAttributeToSelect('name')
            ->addAttributeToSelect('sku');

        $this->getSelect()
            ->join(
                ['rt' => $reviewTable],
                'rt.entity_pk_value = e.entity_id',
                ['rt.review_id', 'review_created_at' => 'rt.created_at', 'rt.entity_pk_value', 'rt.status_id'],
            )
            ->join(
                ['rdt' => $reviewDetailTable],
                'rdt.review_id = rt.review_id',
                ['rdt.title','rdt.nickname', 'rdt.detail', 'rdt.customer_id', 'rdt.store_id'],
            );
        return $this;
    }

    #[\Override]
    public function getAllIds(?int $limit = null, ?int $offset = null): array
    {
        $idsSelect = clone $this->getSelect();
        $idsSelect->reset(Maho\Db\Select::ORDER);
        $idsSelect->reset(Maho\Db\Select::LIMIT_COUNT);
        $idsSelect->reset(Maho\Db\Select::LIMIT_OFFSET);
        $idsSelect->reset(Maho\Db\Select::COLUMNS);
        $idsSelect->columns('rt.review_id');
        return $this->getConnection()->fetchIds($idsSelect);
    }

    /**
     * Render SQL for retrieve product count
     */
    #[\Override]
    public function getSelectCountSql(): Maho\Db\Select
    {
        $select = parent::getSelectCountSql();
        $select->reset(Maho\Db\Select::COLUMNS)
            ->columns('COUNT(e.entity_id)')
            ->reset(Maho\Db\Select::HAVING);

        return $select;
    }

    /**
     * Set order to attribute
     *
     * @param array<mixed>|string|null $attribute
     */
    #[\Override]
    public function setOrder(array|string|null $attribute, string $dir = 'DESC'): static
    {
        switch ($attribute) {
            case 'rt.review_id':
            case 'rt.created_at':
            case 'rt.status_id':
            case 'rdt.title':
            case 'rdt.nickname':
            case 'rdt.detail':
                $this->getSelect()->order($attribute . ' ' . $dir);
                break;
            case 'stores':
                // No way to sort
                break;
            case 'type':
                $this->getSelect()->order('rdt.customer_id ' . $dir);
                break;
            default:
                parent::setOrder($attribute, $dir);
        }
        return $this;
    }

    /**
     * Add attribute to filter
     *
     * @param Mage_Eav_Model_Entity_Attribute_Interface|int|string|list<SqlCondition>|null $attribute
     * @param array<int|string, array<int|string, array<int|string, bool|float|int|Maho\Db\Expr|string|null>|bool|DateTime|float|int|Maho\Db\Expr|Maho\Db\Select|string|null>|bool|DateTime|float|int|Maho\Db\Expr|Maho\Db\Select|string|null>|bool|float|int|string|null $condition
     */
    #[\Override]
    public function addAttributeToFilter(Mage_Eav_Model_Entity_Attribute_Interface|array|string|int|null $attribute, array|string|int|float|bool|null $condition = null, string $joinType = 'inner'): static
    {
        switch ($attribute) {
            case 'rt.review_id':
            case 'rt.created_at':
            case 'rt.status_id':
            case 'rdt.title':
            case 'rdt.nickname':
            case 'rdt.detail':
                $conditionSql = $this->_getConditionSql($attribute, $condition);
                $this->getSelect()->where($conditionSql);
                break;
            case 'stores':
                $this->setStoreFilter($condition);
                break;
            case 'type':
                if ((int) $condition === 1) {
                    $conditionParts = [
                        $this->_getConditionSql('rdt.customer_id', ['is' => new Maho\Db\Expr('NULL')]),
                        $this->_getConditionSql('rdt.store_id', ['eq' => Mage_Core_Model_App::ADMIN_STORE_ID]),
                    ];
                    $conditionSql = implode(' AND ', $conditionParts);
                } elseif ((int) $condition === 2) {
                    $conditionSql = $this->_getConditionSql('rdt.customer_id', ['gt' => 0]);
                } else {
                    $conditionParts = [
                        $this->_getConditionSql('rdt.customer_id', ['is' => new Maho\Db\Expr('NULL')]),
                        $this->_getConditionSql('rdt.store_id', ['neq' => Mage_Core_Model_App::ADMIN_STORE_ID]),
                    ];
                    $conditionSql = implode(' AND ', $conditionParts);
                }
                $this->getSelect()->where($conditionSql);
                break;

            default:
                parent::addAttributeToFilter($attribute, $condition, $joinType);
                break;
        }
        return $this;
    }

    /**
     * Retrieves column values
     *
     * @return list<mixed>
     */
    #[\Override]
    public function getColumnValues(string $colName): array
    {
        $col = [];
        foreach ($this->getItems() as $item) {
            $col[] = $item->getData($colName);
        }
        return $col;
    }

    /**
     * Action after load
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();
        if ($this->_addStoreDataFlag) {
            $this->_addStoreData();
        }
        return $this;
    }

    /**
     * Add store data
     */
    protected function _addStoreData(): void
    {
        $adapter = $this->getConnection();
        //$this->_getConditionSql('rdt.customer_id', array('null' => null));
        $reviewsIds = $this->getColumnValues('review_id');
        $storesToReviews = [];
        if (count($reviewsIds) > 0) {
            $reviewIdCondition = $this->_getConditionSql('review_id', ['in' => $reviewsIds]);
            $storeIdCondition = $this->_getConditionSql('store_id', ['gt' => 0]);
            $select = $adapter->select()
                ->from($this->_reviewStoreTable)
                ->where($reviewIdCondition)
                ->where($storeIdCondition);
            $result = $adapter->fetchAll($select);
            foreach ($result as $row) {
                $storesToReviews[$row['review_id']] ??= [];
                $storesToReviews[$row['review_id']][] = $row['store_id'];
            }
        }

        foreach ($this as $item) {
            if (isset($storesToReviews[$item->getReviewId()])) {
                $item->setData('stores', $storesToReviews[$item->getReviewId()]);
            } else {
                $item->setData('stores', []);
            }
        }
    }

    /**
     * Redeclare parent method for store filters applying
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeLoad(): static
    {
        parent::_beforeLoad();
        $this->_applyStoresFilterToSelect();

        return $this;
    }
}
