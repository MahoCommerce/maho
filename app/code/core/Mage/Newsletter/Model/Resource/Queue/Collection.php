<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Newsletter
 */

class Mage_Newsletter_Model_Resource_Queue_Collection extends Mage_Core_Model_Resource_Db_Collection_Abstract
{
    /**
     * True when subscribers info joined
     */
    protected bool $_addSubscribersFlag   = false;

    /**
     * True when filtered by store
     */
    protected bool $_isStoreFilter        = false;

    /**
     * Initializes collection
     */
    #[\Override]
    protected function _construct(): void
    {
        $this->_map['fields']['queue_id'] = 'main_table.queue_id';
        $this->_init('newsletter/queue');
    }

    /**
     * @return $this
     */
    public function addTemplateInfo(): static
    {
        $this->getSelect()->joinLeft(
            ['template' => $this->getTable('template')],
            'template.template_id=main_table.template_id',
            ['template_subject','template_sender_name','template_sender_email'],
        );
        $this->_joinedTables['template'] = true;
        return $this;
    }

    /**
     * Adds subscribers info to selelect
     *
     * @return $this
     */
    protected function _addSubscriberInfoToSelect(): static
    {
        $this->getSelect()->columns([
            'subscribers_sent'  => new Maho\Db\Expr($this->_getSubscribersSentExpr('main_table.queue_id')),
            'subscribers_total' => new Maho\Db\Expr(
                $this->_getSubscribersTotalExpr('main_table.queue_id', 'main_table.queue_status'),
            ),
        ]);
        return $this;
    }

    /**
     * Recipients already mailed, as a scalar correlated on $queueIdColumn.
     */
    protected function _getSubscribersSentExpr(string $queueIdColumn): string
    {
        $select = $this->getConnection()->select()
            ->from(['qls' => $this->getTable('newsletter/queue_link')], 'COUNT(qls.queue_link_id)')
            ->where("qls.queue_id = $queueIdColumn")
            ->where('qls.letter_sent_at IS NOT NULL');

        return sprintf('(%s)', $select->assemble());
    }

    /**
     * Recipients are only linked once the first batch goes out, so a campaign
     * with nothing linked yet reports the audience it would reach today; that
     * covers drafts as well as started or paused campaigns waiting for their
     * first batch. The grid column and the grid filter both come from here, or
     * they would disagree about the very same number.
     */
    protected function _getSubscribersTotalExpr(string $queueIdColumn, string $statusColumn): string
    {
        $linked = sprintf('(%s)', $this->getConnection()->select()
            ->from(['qlt' => $this->getTable('newsletter/queue_link')], 'COUNT(qlt.queue_link_id)')
            ->where("qlt.queue_id = $queueIdColumn")
            ->assemble());

        $projectedSelect = $this->getConnection()->select()
            ->from(['qsl' => $this->getTable('newsletter/queue_store_link')], 'COUNT(*)')
            ->join(['sub' => $this->getTable('newsletter/subscriber')], 'sub.store_id = qsl.store_id', [])
            ->where("qsl.queue_id = $queueIdColumn")
            ->where('sub.subscriber_status = ?', Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);

        // Campaign joined in rather than read from the enclosing query: not every
        // backend resolves an outer reference two subqueries deep.
        if (Mage::helper('core')->isModuleEnabled('Maho_CustomerSegmentation')) {
            $projectedSelect
                ->join(['nq' => $this->getMainTable()], 'nq.queue_id = qsl.queue_id', [])
                ->where(Mage::getResourceSingleton('customersegmentation/segment')
                    ->getCampaignSegmentMembershipSql('sub', 'nq.customer_segment_ids'));
        }

        $projected = sprintf('(%s)', $projectedSelect->assemble());

        $notFinished = sprintf(
            '%s IN (%d, %d, %d)',
            $statusColumn,
            Mage_Newsletter_Model_Queue::STATUS_NEVER,
            Mage_Newsletter_Model_Queue::STATUS_SENDING,
            Mage_Newsletter_Model_Queue::STATUS_PAUSE,
        );

        return sprintf(
            '(%s)',
            $this->getConnection()->getCheckSql("$notFinished AND $linked = 0", $projected, $linked),
        );
    }

    /**
     * Adds subscribers info to select and loads collection
     */
    #[\Override]
    public function load(bool $printQuery = false, bool $logQuery = false): static
    {
        if ($this->_addSubscribersFlag && !$this->isLoaded()) {
            $this->_addSubscriberInfoToSelect();
        }
        parent::load($printQuery, $logQuery);
        return $this;
    }

    /**
     * Joines subscribers information
     *
     * @return $this
     */
    public function addSubscribersInfo(): static
    {
        $this->_addSubscribersFlag = true;
        return $this;
    }

    /**
     * Checks if field is 'subscribers_total', 'subscribers_sent'
     * to add specific filter or adds reguler filter
     * @param list<string>|string|null $field
     */
    #[\Override]
    public function addFieldToFilter(array|string|null $field, array|string|int|null $condition = null): static
    {
        if (in_array($field, ['subscribers_total', 'subscribers_sent'])) {
            $this->addFieldToFilter('main_table.queue_id', ['in' => $this->_getIdsFromLink($field, $condition)]);
            return $this;
        }
        return parent::addFieldToFilter($field, $condition);
    }

    /**
     * Campaign ids whose recipient count matches, using the same expressions the
     * grid displays: counting queue_link rows here would hide every campaign
     * that has not started yet, the ones showing a projected audience.
     *
     * @param array<int|string, mixed>|string|int|null $condition the condition, as addFieldToFilter() takes it
     * @return list<int>
     */
    protected function _getIdsFromLink(string $field, array|string|int|null $condition): array
    {
        $expr = $field === 'subscribers_sent'
            ? $this->_getSubscribersSentExpr('q.queue_id')
            : $this->_getSubscribersTotalExpr('q.queue_id', 'q.queue_status');

        $select = $this->getConnection()->select()
            ->from(['q' => $this->getMainTable()], 'queue_id')
            ->where($this->_getConditionSql($expr, $condition));

        $idList = array_map(intval(...), $this->getConnection()->fetchCol($select));

        if (count($idList)) {
            return $idList;
        }

        return [0];
    }

    /**
     * Set filter for queue by subscriber. A null subscriber ID matches no queue.
     */
    public function addSubscriberFilter(?int $subscriberId): static
    {
        $this->getSelect()->join(
            ['link' => $this->getTable('newsletter/queue_link')],
            'main_table.queue_id=link.queue_id',
            ['letter_sent_at'],
        );
        if ($subscriberId === null) {
            $this->getSelect()->where('1 = 0');
        } else {
            $this->getSelect()->where('link.subscriber_id = ?', $subscriberId);
        }

        return $this;
    }

    /**
     * Add filter by only ready for sending item
     *
     * @return $this
     */
    public function addOnlyForSendingFilter(): static
    {
        $this->getSelect()
            ->where('main_table.queue_status in (?)', [Mage_Newsletter_Model_Queue::STATUS_SENDING,
                Mage_Newsletter_Model_Queue::STATUS_NEVER])
            ->where('main_table.queue_start_at <= ?', Mage::app()->getLocale()->formatDateForDb('now'))
            ->where('main_table.queue_start_at IS NOT NULL');

        return $this;
    }

    /**
     * Add filter by only not sent items
     *
     * @return $this
     */
    public function addOnlyUnsentFilter(): static
    {
        $this->addFieldToFilter('main_table.queue_status', Mage_Newsletter_Model_Queue::STATUS_NEVER);

        return $this;
    }

    /**
     * @return list<array{value: int|string, label: string|null}>
     */
    #[\Override]
    public function toOptionArray(): array
    {
        return $this->_toOptionArray('queue_id', 'template_subject');
    }

    /**
     * Filter collection by specified store ids
     *
     * @param list<int>|int $storeIds
     */
    public function addStoreFilter(array|int $storeIds): static
    {
        if (!$this->_isStoreFilter) {
            $this->getSelect()->joinInner(
                ['store_link' => $this->getTable('newsletter/queue_store_link')],
                'main_table.queue_id = store_link.queue_id',
                [],
            )
            ->where('store_link.store_id IN (?)', $storeIds)
            ->group('main_table.queue_id');
            $this->_isStoreFilter = true;
        }
        return $this;
    }
}
