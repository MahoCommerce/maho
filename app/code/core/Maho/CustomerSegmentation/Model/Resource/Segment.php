<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_CustomerSegmentation
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Maho_CustomerSegmentation_Model_Resource_Segment extends Mage_Core_Model_Resource_Db_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('customersegmentation/segment', 'segment_id');
    }

    /**
     * Return the customers that match the segment.
     * The websites of the segment form one group for each base currency. The customers of a group match against the
     * orders and carts of the stores of that currency, so that the amounts of one match add up in one currency.
     *
     * @return list<int|string>
     */
    public function getMatchingCustomerIds(Maho_CustomerSegmentation_Model_Segment $segment, ?int $websiteId = null): array
    {
        if ($websiteId) {
            return $this->getGroupMatchingCustomerIds($segment, [$websiteId]);
        }

        $websites = Mage::app()->getWebsites();
        $groups = [];
        foreach ($segment->getWebsiteIds() ?: array_keys($websites) as $id) {
            if (isset($websites[$id])) {
                $groups[(string) $websites[$id]->getBaseCurrencyCode()][] = (int) $id;
            }
        }

        $customerIds = [];
        foreach ($groups as $groupWebsiteIds) {
            array_push($customerIds, ...$this->getGroupMatchingCustomerIds($segment, $groupWebsiteIds));
        }
        return array_values(array_unique($customerIds));
    }

    /**
     * @param non-empty-list<int> $websiteIds websites that use one base currency
     * @return list<int|string>
     */
    protected function getGroupMatchingCustomerIds(Maho_CustomerSegmentation_Model_Segment $segment, array $websiteIds): array
    {
        $select = $this->_getReadAdapter()->select()
            ->from(['e' => $this->getTable('customer/entity')], ['entity_id'])
            ->where('e.website_id IN (?)', $websiteIds);

        // Apply customer group filter
        $groupIds = $segment->getCustomerGroupIds();
        if (!empty($groupIds)) {
            $select->where('e.group_id IN (?)', $groupIds);
        }

        // Apply segment conditions
        $conditions = $segment->getConditions();
        if ($conditions instanceof Maho_CustomerSegmentation_Model_Segment_Condition_Combine) {
            $conditionsSql = $conditions->getConditionsSql($this->_getReadAdapter(), $websiteIds[0]);
            if ($conditionsSql) {
                $select->where($conditionsSql);
            }
        }

        // Only active customers
        $select->where('e.is_active = ?', 1);

        return $this->_getReadAdapter()->fetchCol($select);
    }

    /**
     * @param list<int|string> $customerIds
     */
    public function updateCustomerMembership(Maho_CustomerSegmentation_Model_Segment $segment, array $customerIds): self
    {
        $adapter = $this->_getWriteAdapter();
        $segmentId = $segment->getId();
        $segmentCustomerTable = $this->getTable('customersegmentation/segment_customer');

        // Get current members
        $currentMembers = $adapter->fetchPairs(
            $adapter->select()
                ->from($segmentCustomerTable, ['customer_id', 'website_id'])
                ->where('segment_id = ?', $segmentId),
        );

        // Prepare new members data
        $newMembers = [];
        foreach ($customerIds as $customerId) {
            $customer = Mage::getModel('customer/customer')->load($customerId);
            if ($customer->getId()) {
                $websiteId = $customer->getWebsiteId();
                // Ensure websiteId is valid - fallback to default if not set
                if (!$websiteId) {
                    $websiteId = Mage::app()->getDefaultStoreView()->getWebsiteId();
                }
                $newMembers[$customerId] = (int) $websiteId;
            }
        }

        // Delete removed members
        $toDelete = array_diff_key($currentMembers, $newMembers);
        if (!empty($toDelete)) {
            $adapter->delete($segmentCustomerTable, [
                'segment_id = ?' => $segmentId,
                'customer_id IN (?)' => array_keys($toDelete),
            ]);
        }

        // Insert new members
        $toInsert = array_diff_key($newMembers, $currentMembers);
        if (!empty($toInsert)) {
            $nowString = Mage::app()->getLocale()->formatDateForDb('now');
            $insertData = [];
            foreach ($toInsert as $customerId => $websiteId) {
                $insertData[] = [
                    'segment_id'  => $segmentId,
                    'customer_id' => $customerId,
                    'website_id'  => $websiteId,
                    'added_at'    => $nowString,
                    'updated_at'  => $nowString,
                ];
            }
            $adapter->insertMultiple($segmentCustomerTable, $insertData);
        }

        return $this;
    }

    public function isCustomerInSegment(int $segmentId, int $customerId, ?int $websiteId = null): bool
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getTable('customersegmentation/segment_customer'), ['customer_id'])
            ->where('segment_id = ?', $segmentId)
            ->where('customer_id = ?', $customerId);

        if ($websiteId !== null) {
            $select->where('website_id = ?', $websiteId);
        }

        return (bool) $this->_getReadAdapter()->fetchOne($select);
    }

    public function applySegmentToCollection(Maho_CustomerSegmentation_Model_Segment $segment, Mage_Customer_Model_Resource_Customer_Collection $collection): self
    {
        $collection->getSelect()->joinInner(
            ['segment_customer' => $this->getTable('customersegmentation/segment_customer')],
            'segment_customer.customer_id = e.entity_id',
            [],
        )->where('segment_customer.segment_id = ?', $segment->getId());

        return $this;
    }

    /**
     * @param list<int> $segmentIds
     */
    public function getSegmentMembershipSql(string $subscriberAlias, array $segmentIds): string
    {
        $select = $this->getSegmentMembershipSelect($subscriberAlias)
            ->where('segment_customer.segment_id IN (?)', $segmentIds);

        return sprintf('EXISTS (%s)', $select->assemble());
    }

    /**
     * Same restriction driven by a column: an empty list means no restriction.
     */
    public function getCampaignSegmentMembershipSql(string $subscriberAlias, string $segmentIdsColumn): string
    {
        $adapter = $this->_getReadAdapter();
        $select = $this->getSegmentMembershipSelect($subscriberAlias)
            ->where((string) $adapter->getFindInSetExpr('segment_customer.segment_id', $segmentIdsColumn));

        return sprintf(
            '(%1$s IS NULL OR %1$s = %2$s OR EXISTS (%3$s))',
            $segmentIdsColumn,
            $adapter->quote(''),
            $select->assemble(),
        );
    }

    /**
     * Membership is per website, so the subscription has to be in the same
     * website as the membership row; a campaign spanning two websites would
     * otherwise mail a website-1 member through a website-2 subscription.
     */
    protected function getSegmentMembershipSelect(string $subscriberAlias): Maho\Db\Select
    {
        return $this->_getReadAdapter()->select()
            ->from(
                ['segment_customer' => $this->getTable('customersegmentation/segment_customer')],
                [new Maho\Db\Expr('1')],
            )
            ->joinInner(
                ['segment_store' => $this->getTable('core/store')],
                "segment_store.store_id = {$subscriberAlias}.store_id"
                    . ' AND segment_store.website_id = segment_customer.website_id',
                [],
            )
            ->where("segment_customer.customer_id = {$subscriberAlias}.customer_id");
    }

    /**
     * @return list<int|string>
     */
    public function getCustomerSegmentIds(int $customerId, ?int $websiteId = null): array
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getTable('customersegmentation/segment_customer'), ['segment_id'])
            ->where('customer_id = ?', $customerId);

        if ($websiteId !== null) {
            $select->where('website_id = ?', $websiteId);
        }

        return $this->_getReadAdapter()->fetchCol($select);
    }

    /**
     * @return list<int|string>
     */
    public function getActiveSegmentIds(int $websiteId): array
    {
        $adapter = $this->_getReadAdapter();
        $findInSet = $adapter->getFindInSetExpr($adapter->quote($websiteId), 'website_ids');

        $select = $adapter->select()
            ->from($this->getMainTable(), ['segment_id'])
            ->where('is_active = ?', 1)
            ->where((string) $findInSet);

        return $adapter->fetchCol($select);
    }

    #[\Override]
    protected function _beforeSave(Mage_Core_Model_Abstract $object): static
    {
        // The columns hold comma-separated IDs, and the typed setters of the model take lists
        foreach (['website_ids', 'customer_group_ids'] as $field) {
            if (is_array($object->getData($field))) {
                $object->setData($field, implode(',', $object->getData($field)));
            }
        }

        // Encode conditions as JSON
        if ($object->getConditions()) {
            try {
                $object->setConditionsSerialized(Mage::helper('core')->jsonEncode($object->getConditions()->asArray()));
            } catch (\JsonException $e) {
                Mage::logException($e);
                throw $e;
            }
        }

        return parent::_beforeSave($object);
    }

    /**
     * @return list<string>
     */
    public function getWebsiteIds(?int $segmentId): array
    {
        if ($segmentId === null) {
            return [];
        }

        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getMainTable(), ['website_ids'])
            ->where('segment_id = ?', $segmentId);

        $websiteIds = $adapter->fetchOne($select);
        return $websiteIds ? explode(',', $websiteIds) : [];
    }

    /**
     * @return list<array<string, DbValue>>
     */
    public function getCustomerSegmentRelations(int|string $segmentId): array
    {
        $adapter = $this->_getReadAdapter();
        $select = $adapter->select()
            ->from($this->getTable('customersegmentation/segment_customer'), ['customer_id', 'website_id'])
            ->where('segment_id = ?', (int) $segmentId);

        return $adapter->fetchAll($select);
    }
}
