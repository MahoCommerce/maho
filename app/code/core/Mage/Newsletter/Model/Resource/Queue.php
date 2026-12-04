<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Newsletter
 */

/**
 * @extends Mage_Core_Model_Resource_Db_Abstract<Mage_Newsletter_Model_Queue>
 */
class Mage_Newsletter_Model_Resource_Queue extends Mage_Core_Model_Resource_Db_Abstract
{
    /**
     * Recipient links probed and written per statement when adding explicit
     * subscriber lists: a bulk addition can be large, so neither the IN() list
     * nor the row array may hold the whole set at once.
     */
    public const int LINK_INSERT_CHUNK = 1000;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('newsletter/queue', 'queue_id');
    }

    /**
     * Add subscribers to queue
     *
     * @param list<int> $subscriberIds
     */
    public function addSubscribersToQueue(Mage_Newsletter_Model_Queue $queue, array $subscriberIds): void
    {
        if (count($subscriberIds) == 0) {
            Mage::throwException(Mage::helper('newsletter')->__('No subscribers selected.'));
        }

        if (!$queue->getId() && $queue->getQueueStatus() != Mage_Newsletter_Model_Queue::STATUS_NEVER) {
            Mage::throwException(Mage::helper('newsletter')->__('Invalid queue selected.'));
        }

        $adapter = $this->_getWriteAdapter();
        $table = $this->getTable('newsletter/queue_link');

        $adapter->beginTransaction();
        try {
            foreach (array_chunk($subscriberIds, self::LINK_INSERT_CHUNK) as $chunk) {
                $usedIds = $adapter->fetchCol(
                    $adapter->select()
                        ->from($table, 'subscriber_id')
                        ->where('queue_id = ?', $queue->getId())
                        ->where('subscriber_id in (?)', $chunk),
                );

                $rows = [];
                foreach (array_diff($chunk, $usedIds) as $subscriberId) {
                    $rows[] = ['queue_id' => $queue->getId(), 'subscriber_id' => $subscriberId];
                }

                if ($rows !== []) {
                    $adapter->insertMultiple($table, $rows);
                }
            }
            $adapter->commit();
        } catch (Exception $e) {
            $adapter->rollBack();
            throw $e;
        }
    }

    /**
     * Snapshot the campaign audience as queue links, once.
     *
     * Deferred to the first batch rather than done on save: the recipients are
     * then the ones subscribed when the campaign goes out, not when it was
     * written, and editing a draft no longer rewrites the whole audience.
     */
    public function materializeRecipients(Mage_Newsletter_Model_Queue $queue): void
    {
        $stores = $this->getStores($queue);
        if ($stores === [] || $this->getRecipientCount($queue) > 0) {
            return;
        }

        if ($this->hasUnsatisfiableSegmentRestriction($queue)) {
            Mage::log(sprintf(
                'Newsletter campaign %d names customer segments that cannot be resolved: no recipients linked.',
                (int) $queue->getId(),
            ), Mage::LOG_WARNING);
            return;
        }

        // One server-side statement: hauling a six-figure audience through PHP
        // would hold a long transaction that also blocks the worker keepalive.
        $adapter = $this->_getWriteAdapter();
        $select = $adapter->select()
            ->from(['subscriber' => $this->getTable('newsletter/subscriber')], [
                'queue_id' => new Maho\Db\Expr((string) (int) $queue->getId()),
                'subscriber_id',
            ])
            ->where('subscriber.store_id IN (?)', $stores)
            ->where('subscriber.subscriber_status = ?', Mage_Newsletter_Model_Subscriber::STATUS_SUBSCRIBED);

        $segmentIds = $this->getSegmentIds($queue);
        if ($segmentIds !== []) {
            $select->where(Mage::getResourceSingleton('customersegmentation/segment')
                ->getSegmentMembershipSql('subscriber', $segmentIds));
        }

        $adapter->query($select->insertIgnoreFromSelect(
            $this->getTable('newsletter/queue_link'),
            ['queue_id', 'subscriber_id'],
        ));
    }

    /**
     * Empty unless Maho_CustomerSegmentation, which owns the column, is enabled.
     *
     * @return list<int>
     */
    public function getSegmentIds(Mage_Newsletter_Model_Queue $queue): array
    {
        if (!Mage::helper('core')->isModuleEnabled('Maho_CustomerSegmentation')) {
            return [];
        }

        return Mage::helper('customersegmentation')->getQueueSegmentIds($queue->getCustomerSegmentIds());
    }

    /**
     * A restriction naming no resolvable segment: the module owning the column is
     * disabled, or the column holds no usable id. Mailing every subscriber of the
     * campaign's stores is the one reading that is certainly wrong, and the grid
     * already projects no recipients for such a campaign.
     */
    public function hasUnsatisfiableSegmentRestriction(Mage_Newsletter_Model_Queue $queue): bool
    {
        return (string) $queue->getCustomerSegmentIds() !== '' && $this->getSegmentIds($queue) === [];
    }

    /**
     * Recipients linked to this campaign, sent or not
     */
    public function getRecipientCount(Mage_Newsletter_Model_Queue $queue): int
    {
        $adapter = $this->_getReadAdapter();

        return (int) $adapter->fetchOne(
            $adapter->select()
                ->from($this->getTable('newsletter/queue_link'), new Maho\Db\Expr('COUNT(*)'))
                ->where('queue_id = ?', $queue->getId()),
        );
    }

    /**
     * Removes subscriber from queue
     */
    public function removeSubscribersFromQueue(Mage_Newsletter_Model_Queue $queue): void
    {
        $this->_getWriteAdapter()->delete(
            $this->getTable('newsletter/queue_link'),
            [
                'queue_id = ?' => $queue->getId(),
                'letter_sent_at IS NULL',
            ],
        );
    }

    /**
     * Links queue to store
     *
     * @return $this
     */
    public function setStores(Mage_Newsletter_Model_Queue $queue)
    {
        // Stores decide the audience, which is snapshotted at the first batch: changing
        // them afterwards could only strand the recipients already linked.
        if ((int) $queue->getQueueStatus() !== Mage_Newsletter_Model_Queue::STATUS_NEVER) {
            return $this;
        }

        $adapter = $this->_getWriteAdapter();
        $adapter->delete(
            $this->getTable('newsletter/queue_store_link'),
            ['queue_id = ?' => $queue->getId()],
        );

        $stores = $queue->getStores();
        if (!is_array($stores)) {
            $stores = [];
        }

        foreach ($stores as $storeId) {
            $data = [];
            $data['store_id'] = $storeId;
            $data['queue_id'] = $queue->getId();
            $adapter->insert($this->getTable('newsletter/queue_store_link'), $data);
        }

        $this->removeSubscribersFromQueue($queue);

        return $this;
    }

    /**
     * Returns queue linked stores
     *
     * @return list<int>
     */
    public function getStores(Mage_Newsletter_Model_Queue $queue)
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()->from($this->getTable('newsletter/queue_store_link'), 'store_id')
            ->where('queue_id = :queue_id');

        return array_map(intval(...), $adapter->fetchCol($select, ['queue_id' => $queue->getId()]));
    }

    /**
     * Saving template after saving queue action
     *
     * @param Mage_Newsletter_Model_Queue $queue
     * @return $this
     */
    #[\Override]
    protected function _afterSave(Mage_Core_Model_Abstract $queue)
    {
        if ($queue->getSaveStoresFlag()) {
            $this->setStores($queue);
        }
        return $this;
    }
}
