<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_SalesRule
 */

/**
 * @extends Mage_Rule_Model_Resource_Abstract<Mage_SalesRule_Model_Rule>
 * @phpstan-import-type AssociatedEntityInfo from Mage_Rule_Model_Resource_Abstract
 * @phpstan-import-type ConditionArray from Mage_Rule_Model_Condition_Abstract
 * @phpstan-import-type ActionArray from Mage_Rule_Model_Action_Abstract
 */
class Mage_SalesRule_Model_Resource_Rule extends Mage_Rule_Model_Resource_Abstract
{
    /**
     * Store associated with rule entities information map
     *
     * @var array<string, AssociatedEntityInfo>
     */
    #[\Override]
    protected $_associatedEntitiesMap = [
        'website' => [
            'associations_table' => 'salesrule/website',
            'rule_id_field'      => 'rule_id',
            'entity_id_field'    => 'website_id',
        ],
        'customer_group' => [
            'associations_table' => 'salesrule/customer_group',
            'rule_id_field'      => 'rule_id',
            'entity_id_field'    => 'customer_group_id',
        ],
    ];

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('salesrule/rule', 'rule_id');
    }

    /**
     * Count one more use of the rule in one UPDATE. Inside a transaction the
     * row lock it takes also serializes the per-customer counters that follow.
     */
    public function incrementTimesUsed(int $ruleId): void
    {
        $this->_getWriteAdapter()->update(
            $this->getMainTable(),
            ['times_used' => new Maho\Db\Expr('times_used + 1')],
            ['rule_id = ?' => $ruleId],
        );
    }

    public function decrementTimesUsed(int $ruleId): void
    {
        $this->_getWriteAdapter()->update(
            $this->getMainTable(),
            ['times_used' => new Maho\Db\Expr('times_used - 1')],
            [
                'rule_id = ?' => $ruleId,
                'times_used > 0',
            ],
        );
    }

    /**
     * Add customer group ids and website ids to rule data after load
     *
     * @return $this
     */
    #[\Override]
    protected function _afterLoad(Mage_Core_Model_Abstract $object): static
    {
        // A missing rule has no ID, and PostgreSQL refuses to compare rule_id with ''
        if ($object->getId()) {
            $object->setData('customer_group_ids', (array) $this->getCustomerGroupIds($object->getId()));
            $object->setData('website_ids', (array) $this->getWebsiteIds($object->getId()));
        }

        parent::_afterLoad($object);
        return $this;
    }

    /**
     * Prepare sales rule's discount quantity
     *
     * @return $this
     */
    #[\Override]
    protected function _beforeSave(Mage_Core_Model_Abstract $object): static
    {
        if (!$object->getDiscountQty()) {
            $object->setDiscountQty(null);
        }

        if ($object->getDiscountStep() === null) {
            $object->setDiscountStep(0);
        }

        parent::_beforeSave($object);
        return $this;
    }

    /**
     * Bind sales rule to customer group(s) and website(s).
     * Save rule's associated store labels.
     * Save product attributes used in rule.
     *
     * @param Mage_SalesRule_Model_Rule $object
     */
    #[\Override]
    protected function _afterSave(Mage_Core_Model_Abstract $object)
    {
        if ($object->hasStoreLabels()) {
            $this->saveStoreLabels((int) $object->getId(), $object->getStoreLabels());
        }

        if ($object->hasWebsiteIds()) {
            $websiteIds = $object->getWebsiteIds();
            if (!is_array($websiteIds)) {
                $websiteIds = explode(',', (string) $websiteIds);
            }
            $this->bindRuleToEntity($object->getId(), $websiteIds, 'website');
        }

        if ($object->hasCustomerGroupIds()) {
            $customerGroupIds = $object->getCustomerGroupIds();
            if (!is_array($customerGroupIds)) {
                $customerGroupIds = explode(',', (string) $customerGroupIds);
            }
            $this->bindRuleToEntity($object->getId(), $customerGroupIds, 'customer_group');
        }

        // Save product attributes used in rule
        $ruleProductAttributes = array_merge(
            $this->getProductAttributes($object->getConditions()->asArray()),
            $this->getProductAttributes($object->getActions()->asArray()),
        );
        if (count($ruleProductAttributes)) {
            $this->setActualProductAttributes($object, $ruleProductAttributes);
        }

        // Update auto geterated specific coupons if exists
        if ($object->getUseAutoGeneration() && $object->hasDataChanges()) {
            Mage::getResourceModel('salesrule/coupon')->updateSpecificCoupons($object);
        }
        return parent::_afterSave($object);
    }

    /**
     * Retrieve coupon/rule uses for specified customer
     *
     * @param Mage_SalesRule_Model_Rule $rule
     * @param int $customerId
     *
     * @return string
     */
    public function getCustomerUses($rule, $customerId)
    {
        $read = $this->_getReadAdapter();
        $select = $read->select()->from($this->getTable('rule_customer'), ['cnt' => 'count(*)'])
            ->where('rule_id = :rule_id')
            ->where('customer_id = :customer_id');
        return $read->fetchOne($select, [':rule_id' => $rule->getRuleId(), ':customer_id' => $customerId]);
    }

    /**
     * Save rule labels for different store views
     *
     * @param array<int, string> $labels
     */
    public function saveStoreLabels(int $ruleId, array $labels): static
    {
        $deleteByStoreIds = [];
        $table   = $this->getTable('salesrule/label');
        $adapter = $this->_getWriteAdapter();

        $data    = [];
        foreach ($labels as $storeId => $label) {
            if (Mage::helper('core/string')->strlen($label)) {
                $data[] = ['rule_id' => $ruleId, 'store_id' => $storeId, 'label' => $label];
            } else {
                $deleteByStoreIds[] = $storeId;
            }
        }

        $adapter->beginTransaction();
        try {
            if (!empty($data)) {
                $adapter->insertOnDuplicate(
                    $table,
                    $data,
                    ['label'],
                );
            }

            if (!empty($deleteByStoreIds)) {
                $adapter->delete($table, [
                    'rule_id=?'       => $ruleId,
                    'store_id IN (?)' => $deleteByStoreIds,
                ]);
            }
            $adapter->commit();
        } catch (Exception $e) {
            $adapter->rollBack();
            throw $e;
        }

        return $this;
    }

    /**
     * Get all existing rule labels
     *
     * @return array<int, string>
     */
    public function getStoreLabels(int $ruleId): array
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getTable('salesrule/label'), ['store_id', 'label'])
            ->where('rule_id = :rule_id');
        $labels = array_filter($this->_getReadAdapter()->fetchPairs($select, [':rule_id' => $ruleId]), fn($label) => $label !== null);
        return array_map(strval(...), $labels);
    }

    /**
     * Get rule label by specific store id
     *
     * @param int $ruleId
     * @param int $storeId
     * @return string
     */
    public function getStoreLabel($ruleId, $storeId)
    {
        $select = $this->_getReadAdapter()->select()
            ->from($this->getTable('salesrule/label'), 'label')
            ->where('rule_id = :rule_id')
            ->where('store_id IN(0, :store_id)')
            ->order('store_id DESC');
        return $this->_getReadAdapter()->fetchOne($select, [':rule_id' => $ruleId, ':store_id' => $storeId]);
    }

    /**
     * Return codes of all product attributes currently used in promo rules for specified customer group and website
     *
     * @param int $websiteId
     * @param int $customerGroupId
     * @return mixed
     */
    public function getActiveAttributes($websiteId, $customerGroupId)
    {
        $read = $this->_getReadAdapter();
        $distinctAttributeIds = $read->select()
            ->distinct(true)
            ->from($this->getTable('salesrule/product_attribute'), 'attribute_id');
        $select = $read->select()
            ->from(['ea' => $this->getTable('eav/attribute')], ['attribute_code'])
            ->joinInner(['a' => $distinctAttributeIds], 'ea.attribute_id = a.attribute_id', []);
        return $read->fetchAll($select);
    }

    /**
     * Save product attributes currently used in conditions and actions of rule
     *
     * @param Mage_SalesRule_Model_Rule $rule
     * @param mixed $attributes
     * @return $this
     */
    public function setActualProductAttributes($rule, $attributes): static
    {
        $write = $this->_getWriteAdapter();
        $write->delete($this->getTable('salesrule/product_attribute'), ['rule_id=?' => $rule->getId()]);

        //Getting attribute IDs for attribute codes
        $attributeIds = [];
        $select = $this->_getReadAdapter()->select()
            ->from(['a' => $this->getTable('eav/attribute')], ['a.attribute_id'])
            ->where('a.attribute_code IN (?)', [$attributes]);
        $attributesFound = $this->_getReadAdapter()->fetchAll($select);
        if ($attributesFound) {
            foreach ($attributesFound as $attribute) {
                $attributeIds[] = $attribute['attribute_id'];
            }

            $data = [];
            foreach ($rule->getCustomerGroupIds() as $customerGroupId) {
                foreach ($rule->getWebsiteIds() as $websiteId) {
                    foreach ($attributeIds as $attribute) {
                        $data[] = [
                            'rule_id'           => $rule->getId(),
                            'website_id'        => $websiteId,
                            'customer_group_id' => $customerGroupId,
                            'attribute_id'      => $attribute,
                        ];
                    }
                }
            }
            $write->insertMultiple($this->getTable('salesrule/product_attribute'), $data);
        }

        return $this;
    }

    /**
     * Collect all product attributes used in rule's action or condition array
     *
     * @param ConditionArray|ActionArray $data
     * @return list<string>
     */
    public function getProductAttributes(array $data): array
    {
        $result = [];
        $this->_collectProductAttributes($data, $result);
        return $result;
    }

    /**
     * Recursively search condition/action array for product attributes
     *
     * @param array<string, mixed> $data
     * @param list<string> $result
     */
    protected function _collectProductAttributes(array $data, array &$result): void
    {
        if (isset($data['type']) && $data['type'] === 'salesrule/rule_condition_product' && is_string($data['attribute'] ?? null)) {
            $result[] = $data['attribute'];
        }
        foreach (['conditions', 'actions'] as $key) {
            if (isset($data[$key]) && is_array($data[$key])) {
                foreach ($data[$key] as $child) {
                    if (is_array($child)) {
                        $this->_collectProductAttributes($child, $result);
                    }
                }
            }
        }
    }
}
