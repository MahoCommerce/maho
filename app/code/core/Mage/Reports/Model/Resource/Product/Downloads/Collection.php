<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Reports
 */

/**
 * @phpstan-import-type SqlCondition from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_Reports_Model_Resource_Product_Downloads_Collection extends Mage_Catalog_Model_Resource_Product_Collection
{
    /**
     * Identifier field name
     */
    #[\Override]
    protected ?string $_idFieldName    = 'link_id';
    /**
     * Add downloads summary grouping by product
     *
     * @return $this
     */
    public function addSummary(): static
    {
        $adapter  = $this->getConnection();
        $linkExpr = $adapter->getIfNullSql('l_store.title', 'l.title');

        $this->getSelect()
            ->joinInner(
                ['d' =>  $this->getTable('downloadable/link_purchased_item')],
                'e.entity_id = d.product_id',
                [
                    'purchases' => new Maho\Db\Expr('SUM(d.number_of_downloads_bought)'),
                    'downloads' => new Maho\Db\Expr('SUM(d.number_of_downloads_used)'),
                ],
            )
            ->joinInner(
                ['l' => $this->getTable('downloadable/link_title')],
                'd.link_id = l.link_id',
                ['link_id' => 'd.link_id'],
            )
            ->joinLeft(
                ['l_store' => $this->getTable('downloadable/link_title')],
                $adapter->quoteInto('l.link_id = l_store.link_id AND l_store.store_id = ?', (int) $this->getStoreId()),
                ['link_title' => new Maho\Db\Expr(sprintf('MAX(%s)', $linkExpr))],
            )
            ->where(implode(' OR ', [
                $adapter->quoteInto('d.number_of_downloads_bought > ?', 0),
                $adapter->quoteInto('d.number_of_downloads_used > ?', 0),
            ]))
            ->group('d.link_id')
            ->group('e.entity_id');
        /**
         * Allow to use analytic function
         */
        $this->_useAnalyticFunction = true;

        return $this;
    }

    /**
     * Add sorting
     *
     * @param array<mixed>|string|null $attribute
     * @param string $dir
     * @return $this
     */
    #[\Override]
    public function setOrder($attribute, $dir = self::SORT_ORDER_DESC): static
    {
        if ($attribute == 'purchases' || $attribute == 'downloads' || $attribute == 'link_title') {
            $this->getSelect()->order($attribute . ' ' . $dir);
        } else {
            parent::setOrder($attribute, $dir);
        }
        return $this;
    }

    /**
     * Add filtering
     *
     * @param list<string>|string|null $field
     * @param int|string|SqlCondition|null $condition
     */
    #[\Override]
    public function addFieldToFilter($field, $condition = null): static
    {
        if ($field == 'link_title') {
            $conditionSql = $this->_getConditionSql('l.title', $condition);
            $this->getSelect()->where($conditionSql);
        } else {
            parent::addFieldToFilter($field, $condition);
        }
        return $this;
    }
}
