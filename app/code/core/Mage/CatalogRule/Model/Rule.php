<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogRule
 */

declare(strict_types=1);

/**
 * Catalog Rule data model
 *
 * @method Mage_CatalogRule_Model_Resource_Rule _getResource()
 * @method Mage_CatalogRule_Model_Resource_Rule getResource()
 * @method Mage_CatalogRule_Model_Resource_Rule_Collection getCollection()
 *
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 */
class Mage_CatalogRule_Model_Rule extends Mage_Rule_Model_Abstract
{
    /**
     * Related cache types config path
     */
    public const string XML_NODE_RELATED_CACHE = 'global/catalogrule/related_cache_types';

    /**
     * The lock that applyAll() holds while it runs
     */
    public const string APPLY_LOCK = 'catalogrule_apply_all';

    /**
     * Seconds that applyAll() waits for another run to end
     */
    public const int APPLY_LOCK_WAIT_SECONDS = 3600;

    /** Each child node is the code of an action that a rule accepts. A module adds a node for its action. */
    public const string XML_PATH_SIMPLE_ACTIONS = 'global/catalogrule/rule/simple_actions';

    /** The core actions of a catalog price rule. getSimpleActions() returns the list that a store accepts. */
    public const array SIMPLE_ACTIONS = ['by_percent', 'by_fixed', 'to_percent', 'to_fixed'];

    /** The actions whose amount is a percentage */
    public const array PERCENT_ACTIONS = ['by_percent', 'to_percent'];

    /**
     * Prefix of model events names
     *
     * @var string
     */
    #[\Override]
    protected $_eventPrefix = 'catalogrule_rule';

    /**
     * Parameter name in event
     *
     * In observe method you can use $observer->getEvent()->getRule() in this case
     *
     * @var string
     */
    #[\Override]
    protected $_eventObject = 'rule';

    /**
     * Store matched product Ids
     *
     * @var array<int, array<int, int>>|null validation results by product ID and website ID
     */
    protected ?array $_productIds = null;

    /**
     * Limitation for products collection
     *
     * @var list<int>|null the product IDs, or null for all products
     */
    protected ?array $_productsFilter = null;

    /**
     * Store current date at "Y-m-d H:i:s" format
     *
     * @var string
     */
    protected $_now;

    /**
     * Cached data of prices calculated by price rules
     *
     * @var array<string, array{int, float|null}> the timestamp and the price, by cache key
     */
    protected static array $_priceRulesData = [];

    /**
     * Factory instance
     *
     * @var Mage_Core_Model_Factory
     */
    protected $_factory = null;

    /**
     * Configuration object
     *
     * @var Mage_Core_Model_Config
     */
    protected $_config = null;

    /**
     * Configuration object
     *
     * @var Mage_Core_Model_App
     */
    protected $_app = null;

    /**
     * @param array{factory?: Mage_Core_Model_Factory, config?: Mage_Core_Model_Config, app?: Mage_Core_Model_App} $args
     */
    public function __construct(array $args = [])
    {
        $this->_factory = empty($args['factory']) ? Mage::getSingleton('core/factory') : $args['factory'];
        $this->_config  = empty($args['config']) ? Mage::getConfig() : $args['config'];
        $this->_app     = empty($args['app']) ? Mage::app() : $args['app'];

        parent::__construct();
    }

    /**
     * Init resource model and id field
     */
    #[\Override]
    protected function _construct()
    {
        parent::_construct();
        $this->_init('catalogrule/rule');
        $this->setIdFieldName('rule_id');
    }

    /**
     * @throws Mage_Core_Exception_Input with one error for each problem of the rule
     */
    #[\Override]
    protected function _beforeSave()
    {
        $this->validateRecord()->throwIfErrors();
        return parent::_beforeSave();
    }

    /**
     * Add an error to $errors for each problem of the rule, and return $errors.
     */
    public function validateRecord(Mage_Core_Exception_Input $errors = new Mage_Core_Exception_Input()): Mage_Core_Exception_Input
    {
        $helper = Mage::helper('catalogrule');
        $this->_validateScope($errors);
        $actions = $this->getSimpleActions();
        foreach (['simple_action' => 'discount_amount', 'sub_simple_action' => 'sub_discount_amount'] as $actionField => $amountField) {
            $action = $this->getData($actionField);
            if ($action === null || $action === '') {
                $action = $actionField === 'simple_action' ? 'by_percent' : null;
            }
            $amount = (float) $this->getData($amountField);
            if ($action !== null && !in_array($action, $actions, true)) {
                $this->_addRecordError($errors, $actionField, $helper->__('The action must be one of: %s.', implode(', ', $actions)));
            }
            if ($amount < 0) {
                $this->_addRecordError($errors, $amountField, $helper->__('The discount amount must be 0 or more.'));
            } elseif ($amount > 100 && in_array($action, self::PERCENT_ACTIONS, true)) {
                $this->_addRecordError($errors, $amountField, $helper->__('The discount amount must not be more than 100 for %s.', implode(' and ', self::PERCENT_ACTIONS)), [$actionField]);
            }
        }
        if ((int) $this->getSortOrder() < 0) {
            $this->_addRecordError($errors, 'sort_order', $helper->__('%s must be 0 or more.', $helper->__('Priority')));
        }
        return $errors;
    }

    /**
     * Return the codes of the actions that a rule accepts: the child nodes of global/catalogrule/rule/simple_actions.
     *
     * @return list<string>
     */
    public function getSimpleActions(): array
    {
        $node = Mage::getConfig()->getNode(self::XML_PATH_SIMPLE_ACTIONS);
        return $node ? array_map(strval(...), array_keys($node->asArray())) : self::SIMPLE_ACTIONS;
    }

    /**
     * Getter for rule conditions collection
     *
     * @return Mage_CatalogRule_Model_Rule_Condition_Combine
     */
    #[\Override]
    public function getConditionsInstance()
    {
        return Mage::getModel('catalogrule/rule_condition_combine');
    }

    /**
     * Getter for rule actions collection
     *
     * @return Mage_CatalogRule_Model_Rule_Action_Collection
     */
    #[\Override]
    public function getActionsInstance()
    {
        return Mage::getModel('catalogrule/rule_action_collection');
    }

    #[\Override]
    public function getCustomerGroupIds(): array
    {
        if (!$this->hasCustomerGroupIds()) {
            $customerGroupIds = $this->_getResource()->getCustomerGroupIds($this->getId());
            $this->setData('customer_group_ids', (array) $customerGroupIds);
        }
        return parent::getCustomerGroupIds() ?? [];
    }

    /**
     * Retrieve current date for current rule
     *
     * @return string
     */
    public function getNow()
    {
        if (!$this->_now) {
            return Mage::app()->getLocale()->nowUtc();
        }
        return $this->_now;
    }

    /**
     * Set current date for current rule
     *
     * @param string $now
     */
    public function setNow($now): void
    {
        $this->_now = $now;
    }

    /**
     * Get the validation results of the products that the rule can match, by product ID and website ID
     *
     * @return array<int, array<int, int>> 1 when the product matches the rule on the website, else 0, by product ID and website ID
     */
    public function getMatchingProductIds(): array
    {
        if (is_null($this->_productIds)) {
            $this->_productIds = [];
            $this->setCollectedAttributes([]);

            if ($websiteIds = $this->getWebsiteIds()) {
                $productCollection = Mage::getResourceModel('catalog/product_collection');
                $select = $productCollection->getSelect()
                    ->join(
                        ['product_website' => $productCollection->getTable('catalog/product_website')],
                        'product_website.product_id = e.entity_id',
                        [],
                    )
                    ->where('product_website.website_id IN (?)', $websiteIds);
                if ($this->_productsFilter) {
                    $productCollection->addIdFilter($this->_productsFilter);
                }
                $conditions = $this->getConditions();
                if ($conditions instanceof Mage_Catalog_Model_Rule_Condition_Combine) {
                    $conditions->collectValidatedAttributes($productCollection);
                }
                if (!$select->getPart(Maho\Db\Select::GROUP)) {
                    $select->columns(['matched_website_id' => 'product_website.website_id']);
                }

                Mage::getSingleton('core/resource_iterator')->walk(
                    $select,
                    [$this->callbackValidateProduct(...)],
                    [
                        'attributes' => $this->getCollectedAttributes(),
                        'product'    => Mage::getModel('catalog/product'),
                    ],
                );
            }
        }

        return $this->_productIds;
    }

    public function resetMatchingProductIds(): void
    {
        $this->_productIds = null;
    }

    /**
     * Callback function for product matching
     *
     * @param array{attributes: array<string, true>|null, product: Mage_Catalog_Model_Product, row: array<string, DbValue>, idx: int} $args
     */
    public function callbackValidateProduct(array $args): void
    {
        $product = clone $args['product'];
        $product->setData($args['row']);

        $websiteIds = isset($args['row']['matched_website_id'])
            ? [$args['row']['matched_website_id'] => true]
            : array_flip($product->getWebsiteIds());
        $websites = array_intersect_key($this->_getWebsitesMap(), $websiteIds);
        $productId = $product->getId();
        foreach ($websites as $websiteId => $defaultStoreId) {
            $product->setStoreId($defaultStoreId);
            $this->_productIds[$productId][$websiteId] = (int) $this->getConditions()->validate($product);
        }
    }

    /**
     * Prepare website to default assigned store map
     *
     * @return array<int, int> the ID of the default store, by website ID
     */
    protected function _getWebsitesMap(): array
    {
        $map = [];
        foreach ($this->_app->getWebsites(true) as $website) {
            if ($website->getDefaultStore()) {
                $map[$website->getId()] = $website->getDefaultStore()->getId();
            }
        }
        return $map;
    }

    /**
     * Apply rule to product
     *
     * @param array<int>|null $websiteIds null for the websites of the rule that the product is in
     */
    public function applyToProduct(int|Mage_Catalog_Model_Product $product, ?array $websiteIds = null): void
    {
        if (is_numeric($product)) {
            /** @var Mage_Catalog_Model_Product $product */
            $product = $this->_factory->getModel('catalog/product')->load($product);
        }
        $websiteIds ??= array_intersect(array_map(intval(...), $this->getWebsiteIds()), $product->getWebsiteIds());
        $this->getResource()->applyToProduct($this, $product, $websiteIds);
        $this->getResource()->applyAllRules($product);
        $this->_cleanProductCache($product);
    }

    /**
     * Apply all price rules, clean related cache and refresh price index. Then clear the "rules not
     * applied" flag, unless a rule changed during the run.
     *
     * @throws Exception
     */
    public function applyAll(): void
    {
        // The queue, the cron job and the REST API can start a run at the same time, so a run waits for the other one
        $lock = Mage::getSingleton('core/lock');
        if (!$lock->acquireWithin(self::APPLY_LOCK, self::APPLY_LOCK_WAIT_SECONDS)) {
            throw new RuntimeException(Mage::helper('catalogrule')->__('Another run of the catalog price rules is in progress.'));
        }
        try {
            // Read before the rules: a save during the run changes this time, and its rule is not in the prices
            $flagUpdatedAt = Mage::getModel('catalogrule/flag')->loadSelf()->getLastUpdate();
            $this->getResourceCollection()->walk([$this->_getResource(), 'updateRuleProductData']);
            $this->_getResource()->applyAllRules();
            $this->_cleanCache();
            $indexProcess = Mage::getSingleton('index/indexer')->getProcessByCode('catalog_product_price');
            if ($indexProcess) {
                $indexProcess->changeStatus(Mage_Index_Model_Process::STATUS_REQUIRE_REINDEX);
                $indexProcess->reindexAll();
            }
            $flag = Mage::getModel('catalogrule/flag')->loadSelf();
            if ($flag->getLastUpdate() === $flagUpdatedAt) {
                $flag->setState(0)->save();
            }
        } finally {
            $lock->release(self::APPLY_LOCK);
        }
    }

    /**
     * Queue applyAll(). A second request is dropped while the first one waits. A request that comes
     * while it runs queues one more run, because the run read the rules at its start. The result
     * goes to the inbox of $adminUserId.
     */
    public function queueApplyAll(?int $adminUserId = null): void
    {
        \Maho\Queue\QueueManager::dispatch(
            new Mage_CatalogRule_Model_ApplyAllMessage($adminUserId),
            queue: Mage_CatalogRule_Model_ApplyAllMessage::QUEUE_NAME,
            stamps: [new \Maho\Queue\Stamp\DedupeKeyStamp(Mage_CatalogRule_Model_ApplyAllMessage::DEDUPE_KEY, pendingOnly: true)],
        );
    }

    /**
     * Apply all price rules to product
     *
     * @param  int|Mage_Catalog_Model_Product $product
     * @return $this
     */
    public function applyAllRulesToProduct($product): static
    {
        if (is_numeric($product)) {
            /** @var Mage_Catalog_Model_Product $product */
            $product = Mage::getModel('catalog/product')->load($product);
        }

        $productWebsiteIds = $product->getWebsiteIds();

        /** @var Mage_CatalogRule_Model_Resource_Rule_Collection $rules */
        $rules = Mage::getModel('catalogrule/rule')->getCollection()
            ->addFieldToFilter('is_active', 1);
        if ($rules->count() === 0) {
            return $this;
        }
        foreach ($rules as $rule) {
            $websiteIds = array_intersect($productWebsiteIds, $rule->getWebsiteIds());
            $this->getResource()->applyToProduct($rule, $product, $websiteIds);
        }

        $this->getResource()->applyAllRules($product);
        $this->_cleanProductCache($product);

        Mage::getSingleton('index/indexer')->processEntityAction(
            new \Maho\DataObject(['id' => $product->getId()]),
            Mage_Catalog_Model_Product::ENTITY,
            Mage_Catalog_Model_Product_Indexer_Price::EVENT_TYPE_REINDEX_PRICE,
        );

        return $this;
    }

    /**
     * Calculate price using catalog price rule of product
     *
     * @param float $price
     * @return float|null
     */
    public function calcProductPriceRule(Mage_Catalog_Model_Product $product, $price)
    {
        $productId  = $product->getId();
        $storeId    = $product->getStoreId();
        $websiteId  = Mage::app()->getStore($storeId)->getWebsiteId();
        if ($product->hasCustomerGroupId()) {
            $customerGroupId = $product->getCustomerGroupId();
        } else {
            $customerGroupId = Mage::helper('customer')->getCurrentGroupId();
        }
        $timestamp = Mage::app()->getLocale()->utcToStore($storeId)->getTimestamp();
        $isConfigurableOption = (bool) $product->getParentId();
        $cacheKey = "$websiteId|$customerGroupId|$productId|$price|" . (int) $isConfigurableOption;

        if ((self::$_priceRulesData[$cacheKey][0] ?? null) !== $timestamp) {
            $priceRules = null;
            $rulesData = $this->_getResource()->getRulesFromProduct($timestamp, $websiteId, $customerGroupId, (int) $productId);
            if ($rulesData) {
                $priceRules = $price;
                foreach ($rulesData as $ruleData) {
                    if ($isConfigurableOption) {
                        if (!empty($ruleData['sub_simple_action'])) {
                            $priceRules = Mage::helper('catalogrule')->calcPriceRule(
                                $ruleData['sub_simple_action'],
                                $ruleData['sub_discount_amount'],
                                $priceRules,
                            );
                        }
                    } else {
                        $priceRules = Mage::helper('catalogrule')->calcPriceRule(
                            $ruleData['action_operator'],
                            $ruleData['action_amount'],
                            $priceRules,
                        );
                    }
                    if ($ruleData['action_stop']) {
                        break;
                    }
                }
            }
            self::$_priceRulesData[$cacheKey] = [$timestamp, $priceRules];
        }
        return self::$_priceRulesData[$cacheKey][1];
    }

    public static function clearProductPriceRuleCache(): void
    {
        self::$_priceRulesData = [];
    }

    /**
     * Filtering products that must be checked for matching with rule
     *
     * @param list<int>|null $productIds the product IDs, or null for all products
     */
    public function setProductsFilter(?array $productIds): void
    {
        $this->_productsFilter = $productIds;
    }

    /**
     * Returns products filter
     *
     * @return list<int>|null
     */
    public function getProductsFilter(): ?array
    {
        return $this->_productsFilter;
    }

    /**
     * Clean related cache types
     *
     * @return $this
     */
    protected function _cleanCache(): static
    {
        $types = $this->_config->getNode(self::XML_NODE_RELATED_CACHE);
        if ($types) {
            foreach (array_keys($types->asArray()) as $type) {
                $this->_app->getCache()->cleanType($type);
            }
        }
        return $this;
    }

    /**
     * Clean the cache holding a single product's prices
     *
     * @return $this
     */
    protected function _cleanProductCache(Mage_Catalog_Model_Product $product): static
    {
        $this->_app->cleanCache([Mage_Catalog_Model_Product::CACHE_TAG . '_' . $product->getId()]);
        return $this;
    }

    /**
     * @return array<string, true>|null the codes of the attributes that the conditions of the rule use, as keys
     */
    public function getCollectedAttributes(): ?array
    {
        return $this->getData('collected_attributes');
    }

    /**
     * @param array<string, true>|null $value
     */
    public function setCollectedAttributes(?array $value): static
    {
        return $this->setData('collected_attributes', $value);
    }

    public function getDescription(): ?string
    {
        $value = $this->getData('description');
        return $value === null ? null : (string) $value;
    }

    public function setDescription(?string $value): static
    {
        return $this->setData('description', $value);
    }

    public function getFromDate(): ?string
    {
        $value = $this->getData('from_date');
        return $value === null ? null : (string) $value;
    }

    public function setFromDate(?string $value): static
    {
        return $this->setData('from_date', $value);
    }

    public function getIsActive(): ?bool
    {
        $value = $this->getData('is_active');
        return $value === null ? null : (bool) $value;
    }

    public function setIsActive(?bool $value = true): static
    {
        return $this->setData('is_active', $value);
    }

    public function getName(): ?string
    {
        $value = $this->getData('name');
        return $value === null ? null : (string) $value;
    }

    public function setName(?string $value): static
    {
        return $this->setData('name', $value);
    }

    public function getRuleId(): ?int
    {
        $value = $this->getData('rule_id');
        return $value === null ? null : (int) $value;
    }

    public function getSimpleAction(): ?string
    {
        $value = $this->getData('simple_action');
        return $value === null ? null : (string) $value;
    }

    public function setSimpleAction(?string $value): static
    {
        return $this->setData('simple_action', $value);
    }

    public function getSortOrder(): ?int
    {
        $value = $this->getData('sort_order');
        return $value === null ? null : (int) $value;
    }

    public function setSortOrder(?int $value): static
    {
        return $this->setData('sort_order', $value);
    }

    public function getStopRulesProcessing(): ?bool
    {
        $value = $this->getData('stop_rules_processing');
        return $value === null ? null : (bool) $value;
    }

    public function setStopRulesProcessing(?bool $value = true): static
    {
        return $this->setData('stop_rules_processing', $value);
    }

    public function getSubDiscountAmount(): ?float
    {
        $value = $this->getData('sub_discount_amount');
        return $value === null ? null : (float) $value;
    }

    public function getSubIsEnable(): ?bool
    {
        $value = $this->getData('sub_is_enable');
        return $value === null ? null : (bool) $value;
    }

    public function getSubSimpleAction(): ?string
    {
        $value = $this->getData('sub_simple_action');
        return $value === null ? null : (string) $value;
    }

    public function getToDate(): ?string
    {
        $value = $this->getData('to_date');
        return $value === null ? null : (string) $value;
    }

    public function setToDate(?string $value): static
    {
        return $this->setData('to_date', $value);
    }

}
