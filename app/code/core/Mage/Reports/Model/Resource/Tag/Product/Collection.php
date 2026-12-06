<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Reports
 */

class Mage_Reports_Model_Resource_Tag_Product_Collection extends Mage_Tag_Model_Resource_Product_Collection
{
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        /**
         * Allow to use analytic function
         */
        $this->_useAnalyticFunction = true;
    }
    /**
     * Add unique target count to result
     *
     * @return $this
     */
    public function addUniqueTagedCount(): static
    {
        $select = clone $this->getSelect();

        $select->reset()
            ->from(['rel' => $this->getTable('tag/relation')], 'COUNT(DISTINCT rel.tag_id)')
            ->where('rel.product_id = e.entity_id');

        $this->getSelect()
            ->columns(['utaged' => new Maho\Db\Expr(sprintf('(%s)', $select))]);
        return $this;
    }

    /**
     * Add all target count to result
     *
     * @return $this
     */
    public function addAllTagedCount(): static
    {
        $this->getSelect()
            ->columns(['taged' => 'COUNT(relation.tag_id)']);
        return $this;
    }

    /**
     * Add target count to result
     *
     * @return $this
     */
    public function addTagedCount(): static
    {
        $this->getSelect()
            ->columns(['taged' => 'COUNT(relation.tag_relation_id)']);

        return $this;
    }

    /**
     * Add group by product to result
     *
     * @return $this
     */
    public function addGroupByProduct(): static
    {
        $this->getSelect()
            ->group('relation.product_id');
        $this->setFlag('distinct', true);
        return $this;
    }

    /**
     * Add group by tag to result
     *
     * @return $this
     */
    #[\Override]
    public function addGroupByTag(): static
    {
        $this->getSelect()
            ->group('relation.tag_id');
        $this->setFlag('distinct', true);
        $this->setFlag('group_tag', true);
        return $this;
    }

    /**
     * Add product filter
     *
     * @param int $customerId
     * @return $this
     */
    public function addProductFilter($customerId): static
    {
        $this->getSelect()
             ->where('relation.product_id = ?', (int) $customerId);
        $this->_customerFilterId = (int) $customerId;
        return $this;
    }

    /**
     * Set order
     *
     * @param string $attribute
     * @param string $dir
     * @return $this
     */
    #[\Override]
    public function setOrder($attribute, $dir = self::SORT_ORDER_DESC): static
    {
        if ($attribute == 'utaged' || $attribute == 'taged' || $attribute == 'tag_name') {
            $this->getSelect()->order($attribute . ' ' . $dir);
        } else {
            parent::setOrder($attribute, $dir);
        }

        return $this;
    }

    /**
     * Join fields
     *
     * @return $this
     */
    #[\Override]
    protected function _joinFields(): static
    {
        $this->addAttributeToSelect('name');
        $this->getSelect()
            ->join(
                ['relation' => $this->getTable('tag/relation')],
                'relation.product_id = e.entity_id',
                [],
            )
            ->join(
                ['t' => $this->getTable('tag/tag')],
                't.tag_id = relation.tag_id',
                [
                    'tag_id' => new Maho\Db\Expr('MIN(t.tag_id)'),
                    'status' => new Maho\Db\Expr('MIN(t.status)'),
                    'tag_name' => new Maho\Db\Expr('MIN(t.name)'),
                ],
            );

        return $this;
    }
}
