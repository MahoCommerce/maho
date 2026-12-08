<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Core
 */

/**
 * @extends Mage_Core_Model_Resource_Db_Collection_Abstract<Mage_Core_Model_Website>
 */
class Mage_Core_Model_Resource_Website_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * Map field to alias
     *
     * @var array<string, array<string, string|\Maho\Db\Expr>>|null
     */
    #[\Override]
    protected ?array $_map = ['fields' => ['website_id' => 'main_table.website_id']];

    /**
     * Define resource model
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->setFlag('load_default_website', false);
        $this->_init('core/website');
    }

    /**
     * Set flag for load default (admin) website
     *
     * @return $this
     */
    public function setLoadDefault(bool $loadDefault): static
    {
        $this->setFlag('load_default_website', (bool) $loadDefault);
        return $this;
    }

    /**
     * Is load default (admin) website
     *
     * @return bool
     */
    public function getLoadDefault(): ?bool
    {
        return $this->getFlag('load_default_website');
    }

    #[\Override]
    public function toOptionArray(): array
    {
        return $this->_toOptionArray('website_id', 'name');
    }

    /**
     * Convert items array to hash for select options
     *
     * @return array<int, string>
     */
    #[\Override]
    public function toOptionHash(): array
    {
        return $this->_toOptionHash('website_id', 'name');
    }

    /**
     * Add website filter to collection
     *
     * @param int|array<mixed> $ids|array
     * @return $this
     */
    public function addIdFilter(array|int|null $ids): static
    {
        if (is_array($ids)) {
            if (empty($ids)) {
                $this->addFieldToFilter('website_id');
            } else {
                $this->addFieldToFilter('website_id', ['in' => $ids]);
            }
        } else {
            $this->addFieldToFilter('website_id', $ids);
        }
        return $this;
    }

    #[\Override]
    public function load(bool $printQuery = false, bool $logQuery = false): static
    {
        if (!$this->getLoadDefault()) {
            $this->getSelect()->where('main_table.website_id > ?', 0);
        }
        $this->unshiftOrder('main_table.name', Maho\Db\Select::SQL_ASC)       // website name SECOND
             ->unshiftOrder('main_table.sort_order', Maho\Db\Select::SQL_ASC); // website sort order FIRST

        return parent::load($printQuery, $logQuery);
    }

    /**
     * Join group and store info from appropriate tables.
     * Defines new _idFiledName as 'website_group_store' bc for
     * one website can be more then one row in collection.
     * Sets extra combined ordering by group's name, defined
     * sort ordering and store's name.
     *
     * @return $this
     */
    public function joinGroupAndStore(): static
    {
        if (!$this->getFlag('groups_and_stores_joined')) {
            $this->_idFieldName = 'website_group_store';
            $this->getSelect()->joinLeft(
                ['group_table' => $this->getTable('core/store_group')],
                'main_table.website_id = group_table.website_id',
                ['group_id' => 'group_id', 'group_title' => 'name'],
            )->joinLeft(
                ['store_table' => $this->getTable('core/store')],
                'group_table.group_id = store_table.group_id',
                ['store_id' => 'store_id', 'store_title' => 'name'],
            );
            $this->addOrder('group_table.name', Maho\Db\Select::SQL_ASC)       // store name
                ->addOrder('CASE WHEN store_table.store_id = 0 THEN 0 ELSE 1 END', Maho\Db\Select::SQL_ASC) // view is admin
                ->addOrder('store_table.sort_order', Maho\Db\Select::SQL_ASC) // view sort order
                ->addOrder('store_table.name', Maho\Db\Select::SQL_ASC)       // view name
            ;
            $this->setFlag('groups_and_stores_joined', true);
        }
        return $this;
    }

    /**
     * Adding filter by group id or array of ids but only if
     * tables with appropriate information were joined before.
     *
     * @param int|array<int> $groupIds
     */
    public function addFilterByGroupIds(int|array $groupIds): static
    {
        if ($this->getFlag('groups_and_stores_joined')) {
            $this->addFieldToFilter('group_table.group_id', $groupIds);
        }
        return $this;
    }
}
