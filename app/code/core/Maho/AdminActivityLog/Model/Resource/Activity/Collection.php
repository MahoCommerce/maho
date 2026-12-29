<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_AdminActivityLog
 */

declare(strict_types=1);

class Maho_AdminActivityLog_Model_Resource_Activity_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    protected const string PRODUCT_ENTITY_TYPE = 'catalog/product';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('adminactivitylog/activity');
    }

    /**
     * Collapse the collection to one row per action group (the latest activity of
     * each group becomes the representative row, with an activity_count column).
     *
     * The dedup subquery is built in _renderFiltersBefore() so it sees every filter
     * applied to the collection (e.g. admin grid filters): representatives and
     * counts are computed within the filtered set, matching the behaviour of the
     * previous outer GROUP BY while staying legal under strict GROUP BY.
     */
    public function addActionGroupDedup(): self
    {
        $this->setFlag('dedup_action_groups', true);

        return $this;
    }

    #[\Override]
    protected function _renderFiltersBefore(): void
    {
        if (!$this->getFlag('dedup_action_groups') || $this->getFlag('dedup_action_groups_applied')) {
            return;
        }
        $this->setFlag('dedup_action_groups_applied', true);

        // Grouping happens only inside the subquery, so the outer main_table.*
        // select stays valid under strict GROUP BY (ONLY_FULL_GROUP_BY /
        // PostgreSQL). The CASE expression keeps each row without an
        // action_group_id in its own group, avoiding a string/integer COALESCE.
        $subSelect = clone $this->getSelect();
        $subSelect->reset(Maho\Db\Select::COLUMNS)
            ->reset(Maho\Db\Select::ORDER)
            ->reset(Maho\Db\Select::LIMIT_COUNT)
            ->reset(Maho\Db\Select::LIMIT_OFFSET)
            ->columns([
                'representative_id' => new Maho\Db\Expr('MAX(main_table.activity_id)'),
                'activity_count' => new Maho\Db\Expr('COUNT(*)'),
            ])
            ->group('main_table.action_group_id')
            ->group(new Maho\Db\Expr('CASE WHEN main_table.action_group_id IS NULL THEN main_table.activity_id END'));

        $this->getSelect()->join(
            ['grp' => $subSelect],
            'main_table.activity_id = grp.representative_id',
            ['activity_count'],
        );
    }

    /**
     * Keep only the activities of the products whose SKU matches $condition.
     *
     * @param string|array<string, mixed> $condition a condition of addFieldToFilter()
     */
    public function addProductSkuFilter(string|array $condition): self
    {
        $products = $this->getConnection()->select()
            ->from($this->getTable('catalog/product'), ['entity_id'])
            ->where($this->_getConditionSql('sku', $condition));

        // No parentheses around the "?": the adapter adds them, and a second pair makes the subquery a single value
        $this->getSelect()
            ->where('main_table.entity_type = ?', self::PRODUCT_ENTITY_TYPE)
            ->where('main_table.entity_id IN ?', $products);

        return $this;
    }

    /**
     * Give each row a product_sku value: the SKU of every product that its action group changed.
     */
    public function addProductSkus(): self
    {
        $this->setFlag('add_product_skus', true);

        return $this;
    }

    #[\Override]
    protected function _afterLoad(): static
    {
        parent::_afterLoad();
        if ($this->getFlag('add_product_skus') && $this->_items !== []) {
            $this->loadProductSkus();
        }

        return $this;
    }

    protected function loadProductSkus(): void
    {
        $adapter = $this->getConnection();
        $conditions = [$adapter->quoteInto('activity.activity_id IN (?)', array_keys($this->_items))];
        $groupIds = array_values(array_unique(array_filter($this->getColumnValues('action_group_id'), is_string(...))));
        if ($groupIds !== []) {
            $conditions[] = $adapter->quoteInto('activity.action_group_id IN (?)', $groupIds);
        }

        $select = $adapter->select()
            ->from(['activity' => $this->getMainTable()], ['activity_id', 'action_group_id'])
            ->join(['product' => $this->getTable('catalog/product')], 'product.entity_id = activity.entity_id', ['sku'])
            ->where('activity.entity_type = ?', self::PRODUCT_ENTITY_TYPE)
            ->where(implode(' OR ', $conditions))
            ->order('activity.activity_id ASC');

        $skus = [];
        foreach ($adapter->fetchAll($select) as $row) {
            $skus[$row['action_group_id'] ?? 'activity-' . $row['activity_id']][$row['sku']] = $row['sku'];
        }
        foreach ($this->_items as $item) {
            $key = $item->getData('action_group_id') ?? 'activity-' . $item->getId();
            $item->setData('product_sku', implode(', ', $skus[$key] ?? []));
        }
    }
}
