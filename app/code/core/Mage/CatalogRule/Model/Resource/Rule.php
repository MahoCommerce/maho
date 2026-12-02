<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogRule
 */

/**
 * @phpstan-import-type AssociatedEntityInfo from Mage_Rule_Model_Resource_Abstract
 */
class Mage_CatalogRule_Model_Resource_Rule extends Mage_Rule_Model_Resource_Abstract
{
    /**
     * Number of products in range for insert
     */
    public const int RANGE_PRODUCT_STEP = 1000000;

    /**
     * Store associated with rule entities information map
     *
     * @var array<string, AssociatedEntityInfo>
     */
    #[\Override]
    protected $_associatedEntitiesMap = [
        'website' => [
            'associations_table' => 'catalogrule/website',
            'rule_id_field'      => 'rule_id',
            'entity_id_field'    => 'website_id',
        ],
        'customer_group' => [
            'associations_table' => 'catalogrule/customer_group',
            'rule_id_field'      => 'rule_id',
            'entity_id_field'    => 'customer_group_id',
        ],
    ];

    /**
     * Factory instance
     *
     * @var Mage_Core_Model_Factory
     */
    protected $_factory;

    /**
     * App instance
     *
     * @var Mage_Core_Model_App
     */
    protected $_app;

    /**
     * Constructor with parameters
     * Array of arguments with keys
     *  - 'factory' Mage_Core_Model_Factory
     */
    public function __construct(array $args = [])
    {
        $this->_factory = empty($args['factory']) ? Mage::getSingleton('core/factory') : $args['factory'];
        $this->_app     = empty($args['app']) ? Mage::app() : $args['app'];

        parent::__construct();
    }

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalogrule/rule', 'rule_id');
    }

    /**
     * Add customer group ids and website ids to rule data after load
     */
    #[\Override]
    protected function _afterLoad(Mage_Core_Model_Abstract $object)
    {
        $object->setData('customer_group_ids', (array) $this->getCustomerGroupIds($object->getId()));
        $object->setData('website_ids', (array) $this->getWebsiteIds($object->getId()));

        return parent::_afterLoad($object);
    }

    /**
     * Bind catalog rule to customer group(s) and website(s).
     * Update products which are matched for rule.
     *
     * @return $this
     */
    #[\Override]
    protected function _afterSave(Mage_Core_Model_Abstract $object)
    {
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

        parent::_afterSave($object);
        return $this;
    }

    /**
     * Deletes records in catalogrule/product_data by rule ID and product IDs
     *
     * @param int $ruleId
     */
    public function cleanProductData($ruleId, array $productIds = []): void
    {
        /** @var Maho\Db\Adapter\AdapterInterface $write */
        $write = $this->_getWriteAdapter();

        $conditions = ['rule_id = ?' => $ruleId];

        if (count($productIds) > 0) {
            $conditions['product_id IN (?)'] = $productIds;
        }

        $write->delete($this->getTable('catalogrule/rule_product'), $conditions);
    }

    /**
     * Return whether the product fits the rule
     *
     * @param array $websiteIds
     * @return bool
     */
    public function validateProduct(Mage_CatalogRule_Model_Rule $rule, \Maho\DataObject $product, $websiteIds = [])
    {
        return $rule->getConditions()->validate($product);
    }

    /**
     * Inserts rule data into catalogrule/rule_product table
     */
    public function insertRuleData(Mage_CatalogRule_Model_Rule $rule, array $websiteIds, array $productIds = []): void
    {
        /** @var Maho\Db\Adapter\AdapterInterface $write */
        $write = $this->_getWriteAdapter();

        $customerGroupIds = $rule->getCustomerGroupIds();

        $fromDate = (string) $rule->getFromDate();
        $toDate = (string) $rule->getToDate();
        $locale = Mage::app()->getLocale();
        // Skip a rule that ends before yesterday or starts after tomorrow in UTC.
        // The price index builds only these three days.
        if ($fromDate > $locale->formatDateForDb('+1 day', withTime: false)
            || ($toDate !== '' && $toDate < $locale->formatDateForDb('-1 day', withTime: false))
        ) {
            return;
        }
        $sortOrder = (int) $rule->getSortOrder();
        $actionOperator = $rule->getSimpleAction();
        $actionAmount = (float) $rule->getDiscountAmount();
        $subActionOperator = $rule->getSubIsEnable() ? $rule->getSubSimpleAction() : '';
        $subActionAmount = (float) $rule->getSubDiscountAmount();
        $actionStop = (int) $rule->getStopRulesProcessing();

        if (count($productIds) == 0) {
            \Maho\Profiler::start('__MATCH_PRODUCTS__');
            $productIds = $rule->getMatchingProductIds();
            \Maho\Profiler::stop('__MATCH_PRODUCTS__');
        }

        $rows = [];
        foreach ($websiteIds as $websiteId) {
            $website = Mage::app()->getWebsite($websiteId);
            $timezone = new DateTimeZone($website->getConfig(Mage_Core_Model_Locale::XML_PATH_DEFAULT_TIMEZONE) ?: Mage_Core_Model_Locale::DEFAULT_TIMEZONE);
            $fromTime = $fromDate === '' ? 0 : new DateTimeImmutable($fromDate, $timezone)->getTimestamp();
            $toTime = $toDate === '' ? 0 : new DateTimeImmutable($toDate . ' 23:59:59', $timezone)->getTimestamp();
            foreach ($productIds as $productId => $validationByWebsite) {
                if (empty($validationByWebsite[$websiteId])) {
                    continue;
                }
                foreach ($customerGroupIds as $customerGroupId) {
                    $rows[] = [
                        'rule_id'             => $rule->getId(),
                        'from_time'           => $fromTime,
                        'to_time'             => $toTime,
                        'website_id'          => $websiteId,
                        'customer_group_id'   => $customerGroupId,
                        'product_id'          => $productId,
                        'action_operator'     => $actionOperator,
                        'action_amount'       => $actionAmount,
                        'action_stop'         => $actionStop,
                        'sort_order'          => $sortOrder,
                        'sub_simple_action'   => $subActionOperator,
                        'sub_discount_amount' => $subActionAmount,
                    ];

                    if (count($rows) == 1000) {
                        $write->insertMultiple($this->getTable('catalogrule/rule_product'), $rows);
                        $rows = [];
                    }
                }
            }
        }

        if (!empty($rows)) {
            $write->insertMultiple($this->getTable('catalogrule/rule_product'), $rows);
        }
    }

    /**
     * Update products which are matched for rule
     *
     * @throws Exception
     * @return $this
     */
    public function updateRuleProductData(Mage_CatalogRule_Model_Rule $rule)
    {
        $ruleId = $rule->getId();
        $write  = $this->_getWriteAdapter();
        $write->beginTransaction();
        try {
            if ($rule->getProductsFilter()) {
                $this->cleanProductData($ruleId, (array) $rule->getProductsFilter());
            } else {
                $this->cleanProductData($ruleId);
            }

            if (!$rule->getIsActive()) {
                $write->commit();
                return $this;
            }

            $websiteIds = $rule->getWebsiteIds();
            if (!is_array($websiteIds)) {
                $websiteIds = explode(',', $websiteIds);
            }
            if (empty($websiteIds)) {
                $write->commit();
                return $this;
            }

            $rule->resetMatchingProductIds();
            $this->insertRuleData($rule, $websiteIds);
            $write->commit();
        } catch (Throwable $e) {
            $write->rollBack();
            throw $e;
        }

        return $this;
    }

    /**
     * Get all product ids matched for rule
     *
     * @param int $ruleId
     *
     * @return array
     */
    public function getRuleProductIds($ruleId)
    {
        $read = $this->_getReadAdapter();
        $select = $read->select()->from($this->getTable('catalogrule/rule_product'), 'product_id')
            ->where('rule_id=?', $ruleId);

        return $read->fetchCol($select);
    }

    /**
     * Remove catalog rules product prices for specified date range and product
     *
     * @param int|string $fromDate
     * @param int|string $toDate
     * @param int|null $productId
     *
     * @return $this
     */
    public function removeCatalogPricesForDateRange($fromDate, $toDate, $productId = null)
    {
        $write = $this->_getWriteAdapter();
        $conds = [];
        $cond = $write->quoteInto('rule_date between ?', Mage::app()->getLocale()->formatDateForDb($fromDate));
        $cond = $write->quoteInto($cond . ' and ?', Mage::app()->getLocale()->formatDateForDb($toDate));
        $conds[] = $cond;
        if (!is_null($productId)) {
            $conds[] = $write->quoteInto('product_id=?', $productId);
        }

        /**
         * Add information about affected products
         * It can be used in processes which related with product price (like catalog index)
         */
        $select = $this->_getWriteAdapter()->select()
            ->from($this->getTable('catalogrule/rule_product_price'), 'product_id')
            ->where(implode(' AND ', $conds))
            ->group('product_id');

        $replace = $write->insertFromSelect(
            $select,
            $this->getTable('catalogrule/affected_product'),
            ['product_id'],
            true,
        );
        $write->query($replace);
        $write->delete($this->getTable('catalogrule/rule_product_price'), $conds);
        return $this;
    }

    /**
     * Delete old price rules data
     *
     * @param string $date
     * @param int|null $productId
     *
     * @return $this
     */
    public function deleteOldData($date, $productId = null)
    {
        $write = $this->_getWriteAdapter();
        $conds = [];
        $conds[] = $write->quoteInto('rule_date<?', Mage::app()->getLocale()->formatDateForDb($date));
        if (!is_null($productId)) {
            $conds[] = $write->quoteInto('product_id=?', $productId);
        }
        $write->delete($this->getTable('catalogrule/rule_product_price'), $conds);
        return $this;
    }

    /**
     * Get DB resource statement for processing query result
     *
     * @param int $fromDate
     * @param int $toDate
     * @param int|null $productId
     * @param int|null $websiteId
     *
     * @return \Maho\Db\Statement\StatementInterface
     */
    protected function _getRuleProductsStmt($fromDate, $toDate, $productId = null, $websiteId = null)
    {
        $read = $this->_getReadAdapter();
        /**
         * Sort order is important
         * It used for check stop price rule condition.
         * website_id   customer_group_id   product_id  sort_order
         *  1           1                   1           0
         *  1           1                   1           1
         *  1           1                   1           2
         * if row with sort order 1 will have stop flag we should exclude
         * all next rows for same product id from price calculation
         */
        $select = $read->select()
            ->from(['rp' => $this->getTable('catalogrule/rule_product')])
            ->where($read->quoteInto('rp.from_time = 0 or rp.from_time <= ?', $toDate)
            . ' OR ' . $read->quoteInto('rp.to_time = 0 or rp.to_time >= ?', $fromDate))
            ->order(['rp.website_id', 'rp.customer_group_id', 'rp.product_id', 'rp.sort_order', 'rp.rule_id']);

        if (!is_null($productId)) {
            $select->where('rp.product_id=?', $productId);
        }

        /**
         * Join default price and websites prices to result
         */
        $priceAttr  = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'price');
        $priceTable = $priceAttr->getBackend()->getTable();
        $attributeId = $priceAttr->getId();

        $joinCondition = '%1$s.entity_id=rp.product_id AND (%1$s.attribute_id=' . $attributeId
            . ') and %1$s.store_id=%2$s';

        $select->join(
            ['pp_default' => $priceTable],
            sprintf($joinCondition, 'pp_default', Mage_Core_Model_App::ADMIN_STORE_ID),
            ['default_price' => 'pp_default.value'],
        );

        if ($websiteId !== null) {
            $website  = Mage::app()->getWebsite($websiteId);
            $defaultGroup = $website->getDefaultGroup();
            if ($defaultGroup instanceof Mage_Core_Model_Store_Group) {
                $storeId = $defaultGroup->getDefaultStoreId();
            } else {
                $storeId = Mage_Core_Model_App::ADMIN_STORE_ID;
            }

            $select->joinInner(
                ['product_website' => $this->getTable('catalog/product_website')],
                'product_website.product_id=rp.product_id '
                . 'AND rp.website_id=product_website.website_id '
                . 'AND product_website.website_id=' . $websiteId,
                [],
            );

            $tableAlias = 'pp' . $websiteId;
            $fieldAlias = 'website_' . $websiteId . '_price';
            $select->joinLeft(
                [$tableAlias => $priceTable],
                sprintf($joinCondition, $tableAlias, $storeId),
                [$fieldAlias => $tableAlias . '.value'],
            );
        } else {
            foreach (Mage::app()->getWebsites() as $website) {
                $websiteId  = $website->getId();
                $defaultGroup = $website->getDefaultGroup();
                if ($defaultGroup instanceof Mage_Core_Model_Store_Group) {
                    $storeId = $defaultGroup->getDefaultStoreId();
                } else {
                    $storeId = Mage_Core_Model_App::ADMIN_STORE_ID;
                }

                $tableAlias = 'pp' . $websiteId;
                $fieldAlias = 'website_' . $websiteId . '_price';
                $select->joinLeft(
                    [$tableAlias => $priceTable],
                    sprintf($joinCondition, $tableAlias, $storeId),
                    [$fieldAlias => $tableAlias . '.value'],
                );
            }
        }

        return $read->query($select);
    }

    /**
     * Generate catalog price rules prices for specified date range
     * If from date is not defined - will be used previous day by UTC
     * If to date is not defined - will be used next day by UTC
     *
     * @param int|Mage_Catalog_Model_Product $product
     *
     * @throws Exception
     * @return $this
     */
    public function applyAllRules($product = null)
    {
        $this->_reindexCatalogRule($product);
        return $this;
    }

    /**
     * Run reindex
     *
     * @param int|Mage_Catalog_Model_Product $product
     */
    protected function _reindexCatalogRule($product = null): void
    {
        $indexerCode = 'catalogrule/action_index_refresh';
        $value = null;
        if ($product) {
            $value = $product instanceof Mage_Catalog_Model_Product ? $product->getId() : $product;
            $indexerCode = 'catalogrule/action_index_refresh_row';
        }

        /** @var Mage_CatalogRule_Model_Action_Index_Refresh $indexer */
        $indexer = Mage::getModel(
            $indexerCode,
            [
                'connection' => $this->_getWriteAdapter(),
                'factory'    => Mage::getModel('core/factory'),
                'resource'   => $this,
                'app'        => Mage::app(),
                'value'      => $value,
            ],
        );
        $indexer->execute();
    }

    /**
     * Calculate product price based on price rule data and previous information
     *
     * @param array $ruleData
     * @param null|array $productData
     *
     * @return float
     */
    protected function _calcRuleProductPrice($ruleData, $productData = null)
    {
        if ($productData !== null && isset($productData['rule_price'])) {
            $productPrice = $productData['rule_price'];
        } else {
            $websiteId = $ruleData['website_id'];
            $productPrice = $ruleData['website_' . $websiteId . '_price'] ?? $ruleData['default_price'];
        }

        $productPrice = Mage::helper('catalogrule')->calcPriceRule(
            $ruleData['action_operator'],
            $ruleData['action_amount'],
            $productPrice,
        );

        return Mage::app()->getStore()->roundPrice($productPrice);
    }

    /**
     * Save rule prices for products to DB
     *
     * @param array $arrData
     *
     * @return $this
     */
    protected function _saveRuleProductPrices($arrData)
    {
        if (empty($arrData)) {
            return $this;
        }

        $adapter    = $this->_getWriteAdapter();
        $productIds = [];

        $adapter->beginTransaction();
        try {
            foreach ($arrData as $key => $data) {
                $productIds['product_id'] = $data['product_id'];
                $arrData[$key]['rule_date'] = Mage::app()->getLocale()->formatDateForDb($data['rule_date'], withTime: false);
                $arrData[$key]['latest_start_date'] = Mage::app()->getLocale()->formatDateForDb($data['latest_start_date'], withTime: false);
                $arrData[$key]['earliest_end_date'] = Mage::app()->getLocale()->formatDateForDb($data['earliest_end_date'], withTime: false);
            }
            $adapter->insertOnDuplicate($this->getTable('catalogrule/affected_product'), array_unique($productIds));
            $adapter->insertOnDuplicate($this->getTable('catalogrule/rule_product_price'), $arrData);
            $adapter->commit();
        } catch (Exception $e) {
            $adapter->rollBack();
            throw $e;
        }

        return $this;
    }

    /**
     * Get catalog rules product price for specific date, website and
     * customer group
     *
     * @param int|string|DateTimeInterface $date
     * @param int $wId
     * @param int $gId
     * @param int $pId
     *
     * @return float|bool
     */
    public function getRulePrice($date, $wId, $gId, $pId)
    {
        if ($pId === null) {
            return false;
        }
        $data = $this->getRulePrices($date, $wId, $gId, [$pId]);
        return $data[$pId] ?? false;
    }

    /**
     * Retrieve product prices by catalog rule for specific date, website and customer group
     * Collect data with  product Id => price pairs
     *
     * @param int|string|DateTimeInterface $date
     * @param int $websiteId
     * @param int $customerGroupId
     * @param array $productIds
     *
     * @return array
     */
    public function getRulePrices($date, $websiteId, $customerGroupId, $productIds)
    {
        $adapter = $this->_getReadAdapter();
        $select  = $adapter->select()
            ->from($this->getTable('catalogrule/rule_product_price'), ['product_id', 'rule_price'])
            ->where('rule_date = ?', Mage::app()->getLocale()->formatDateForDb($date, withTime: false))
            ->where('website_id = ?', $websiteId)
            ->where('customer_group_id = ?', $customerGroupId)
            ->where('product_id IN(?)', $productIds);
        return $adapter->fetchPairs($select);
    }

    /**
     * Retrieve all products with an active catalog rule price for a date, website and customer group.
     * Collect data with product Id => rule_price pairs.
     *
     * @param int|string|DateTimeInterface $date
     * @param int $websiteId
     * @param int $customerGroupId
     * @param array|null $productIds optional product id whitelist
     *
     * @return array<int, float>
     */
    public function getActiveRuleProductPrices($date, $websiteId, $customerGroupId, ?array $productIds = null)
    {
        $select = $this->activeRulePriceSelect($date, $websiteId, $customerGroupId);
        if ($productIds !== null) {
            $select->where('product_id IN (?)', $productIds);
        }
        return $this->_getReadAdapter()->fetchPairs($select);
    }

    /** @return array<int, float> */
    public function getActiveRuleProductPricesForRule(
        int $ruleId,
        int $websiteId,
        int $customerGroupId,
        DateTimeInterface $now,
    ): array {
        $read = $this->_getReadAdapter();
        $timestamp = $now->getTimestamp();
        $membership = $read->select()->from($this->getTable('catalogrule/rule_product'), 'product_id')
            ->where('rule_id = ?', $ruleId)
            ->where('website_id = ?', $websiteId)
            ->where('customer_group_id = ?', $customerGroupId)
            ->where('from_time <= ?', $timestamp)
            ->where('to_time = 0 OR to_time >= ?', $timestamp);
        $select = $this->activeRulePriceSelect($now, $websiteId, $customerGroupId)
            ->where('product_id IN (?)', new Maho\Db\Expr($membership->assemble()));

        return $read->fetchPairs($select);
    }

    private function activeRulePriceSelect(
        string|int|DateTimeInterface|null $date,
        int|string|null $websiteId,
        int|string|null $customerGroupId,
    ): Maho\Db\Select {
        return $this->_getReadAdapter()->select()
            ->from($this->getTable('catalogrule/rule_product_price'), ['product_id', 'rule_price'])
            ->where('rule_date = ?', Mage::app()->getLocale()->formatDateForDb($date, withTime: false))
            ->where('website_id = ?', $websiteId)
            ->where('customer_group_id = ?', $customerGroupId);
    }

    /**
     * Get active rule data based on few filters
     *
     * @param int|string|DateTimeInterface $date
     * @param int $websiteId
     * @param int $customerGroupId
     * @param int $productId
     * @return array
     */
    public function getRulesFromProduct($date, $websiteId, $customerGroupId, $productId)
    {
        $adapter = $this->_getReadAdapter();
        if ($date instanceof DateTimeInterface) {
            $date = $date->getTimestamp();
        } elseif (is_string($date)) {
            $date = strtotime($date);
        }
        $select = $adapter->select()
            ->from($this->getTable('catalogrule/rule_product'))
            ->where('website_id = ?', $websiteId)
            ->where('customer_group_id = ?', $customerGroupId)
            ->where('product_id = ?', $productId)
            ->where('from_time = 0 or from_time <= ?', $date)
            ->where('to_time = 0 or to_time >= ?', $date)
            ->order('sort_order');

        return $adapter->fetchAll($select);
    }

    /**
     * Retrieve product price data for all customer groups
     *
     * @param int|string|DateTimeInterface $date
     * @param int $wId
     * @param int $pId
     *
     * @return array
     */
    public function getRulesForProduct($date, $wId, $pId)
    {
        $read = $this->_getReadAdapter();
        $select = $read->select()
            ->from($this->getTable('catalogrule/rule_product_price'), '*')
            ->where('rule_date=?', Mage::app()->getLocale()->formatDateForDb($date, withTime: false))
            ->where('website_id=?', $wId)
            ->where('product_id=?', $pId);

        return $read->fetchAll($select);
    }

    /**
     * Apply the rule to the product on $websiteIds. If the rule is active and the product matches it,
     * first delete the rule rows of the product on all other websites.
     *
     * @param array<int|string> $websiteIds
     */
    public function applyToProductOnAllWebsites(
        Mage_CatalogRule_Model_Rule $rule,
        Mage_Catalog_Model_Product $product,
        array $websiteIds,
    ): void {
        $ruleId = $rule->getId();
        if (!$rule->getIsActive() || ($product->getMatchedRules() !== null && !$this->_isProductMatchedRule($ruleId, $product))) {
            $this->applyToProduct($rule, $product, $websiteIds);
            return;
        }

        $write = $this->_getWriteAdapter();
        $write->beginTransaction();
        try {
            $conditions = ['rule_id = ?' => $ruleId, 'product_id = ?' => $product->getId()];
            if ($websiteIds) {
                $conditions['website_id NOT IN (?)'] = $websiteIds;
            }
            $write->delete($this->getTable('catalogrule/rule_product'), $conditions);
            $this->applyToProduct($rule, $product, $websiteIds);
            $write->commit();
        } catch (Throwable $e) {
            $write->rollBack();
            throw $e;
        }
    }

    /**
     * Apply catalog rule to product
     *
     * @param Mage_CatalogRule_Model_Rule $rule
     * @param Mage_Catalog_Model_Product $product
     * @param array $websiteIds
     *
     * @throws Exception
     * @return $this
     */
    public function applyToProduct($rule, $product, $websiteIds)
    {
        if (!$rule->getIsActive()) {
            return $this;
        }

        $ruleId    = $rule->getId();
        $productId = $product->getId();

        $write = $this->_getWriteAdapter();
        $write->beginTransaction();
        try {
            if ($websiteIds && ($product->getMatchedRules() === null || $this->_isProductMatchedRule($ruleId, $product))) {
                $write->delete($this->getTable('catalogrule/rule_product'), [
                    'rule_id = ?' => $ruleId,
                    'product_id = ?' => $productId,
                    'website_id IN (?)' => $websiteIds,
                ]);
            }
            if ($this->validateProduct($rule, $product, $websiteIds)) {
                $this->insertRuleData($rule, $websiteIds, [
                    $productId => array_combine(array_values($websiteIds), array_values($websiteIds))]);
            } elseif ($websiteIds) {
                $write->delete($this->getTable('catalogrule/rule_product_price'), [
                    'product_id = ?' => $productId,
                    'website_id IN (?)' => $websiteIds,
                ]);
            }

            $write->commit();
        } catch (Throwable $e) {
            $write->rollBack();
            throw $e;
        }
        return $this;
    }

    /**
     * Get ids of matched rules for specific product
     *
     * @param int $productId
     * @return array
     */
    public function getProductRuleIds($productId)
    {
        $read = $this->_getReadAdapter();
        $select = $read->select()->from($this->getTable('catalogrule/rule_product'), 'rule_id');
        // A product that is not saved yet has the id ''
        $select->where('product_id = ?', (int) $productId);
        return array_flip($read->fetchCol($select));
    }

    /**
     * Is product has been matched the rule
     *
     * @param int $ruleId
     * @param Mage_Catalog_Model_Product $product
     * @return bool
     */
    protected function _isProductMatchedRule($ruleId, $product)
    {
        $rules = $product->getMatchedRules();
        return isset($rules[$ruleId]);
    }
}
