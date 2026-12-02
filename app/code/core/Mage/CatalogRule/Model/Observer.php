<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogRule
 */

class Mage_CatalogRule_Model_Observer
{
    /**
     * Store calculated catalog rules prices for products
     * Prices collected per website, customer group, date and product
     *
     * @var array
     */
    protected $_rulePrices = [];

    /**
     * Apply all catalog price rules for specific product
     *
     * @param \Maho\Event\Observer $observer
     * @return  $this
     */
    #[Maho\Config\Observer('catalog_product_save_commit_after', area: 'adminhtml', type: 'singleton')]
    public function applyAllRulesOnProduct($observer)
    {
        /** @var Mage_Catalog_Model_Product $product */
        $product = $observer->getEvent()->getProduct();
        if ($product->getIsMassupdate()) {
            return $this;
        }

        Mage::getModel('catalogrule/rule')->applyAllRulesToProduct($product);

        return $this;
    }

    /**
     * Load matched catalog price rules for specific product.
     * Is used for comparison in Mage_CatalogRule_Model_Resource_Rule::applyToProduct method
     *
     * @param \Maho\Event\Observer $observer
     * @return  $this
     */
    #[Maho\Config\Observer('catalog_product_save_before', area: 'adminhtml', type: 'singleton')]
    public function loadProductRules($observer)
    {
        /** @var Mage_Catalog_Model_Product $product */
        $product = $observer->getEvent()->getProduct();
        if (!$product instanceof Mage_Catalog_Model_Product) {
            return $this;
        }
        Mage::getModel('catalogrule/rule')->loadProductRules($product);
        return $this;
    }

    /**
     * Apply all price rules for current date.
     * Handle catalog_product_import_after event
     *
     * @param \Maho\Event\Observer $observer
     *
     * @return  $this
     */
    #[Maho\Config\Observer('catalog_product_import_after', area: 'adminhtml', type: 'singleton')]
    public function applyAllRules($observer)
    {
        /** @var Mage_CatalogRule_Model_Resource_Rule $resource */
        $resource = Mage::getResourceSingleton('catalogrule/rule');
        $resource->applyAllRules();
        Mage::getModel('catalogrule/flag')->loadSelf()
            ->setState(0)
            ->save();

        return $this;
    }

    /**
     * A rule price is computed from the price the website sells at, so a rate change leaves the
     * rule prices of that website stale until the rules are applied again.
     */
    #[Maho\Config\Observer('directory_currency_rates_save_after')]
    public function flagRulesOnRateChange(\Maho\Event\Observer $observer): void
    {
        if (Mage::helper('catalog')->ratesChangeWebsitePrices((array) $observer->getEvent()->getData('rates'))) {
            Mage::getModel('catalogrule/flag')->loadSelf()->setState(1)->save();
        }
    }

    /** A new base currency moves the derived prices of the website, so its rule prices go stale. */
    #[Maho\Config\Observer('core_config_data_save_after')]
    public function flagRulesOnBaseCurrencyChange(\Maho\Event\Observer $observer): void
    {
        $config = $observer->getEvent()->getDataObject();
        if ($config instanceof Mage_Core_Model_Config_Data
            && $config->getPath() === Mage_Directory_Model_Currency::XML_PATH_CURRENCY_BASE
            && $config->isValueChanged()
            && !Mage::helper('catalog')->isPriceGlobal()
        ) {
            Mage::getModel('catalogrule/flag')->loadSelf()->setState(1)->save();
        }
    }

    /**
     * Preload all price rules for all items in quote
     *
     * @return  $this
     */
    #[Maho\Config\Observer('sales_quote_collect_totals_before', area: 'frontend', type: 'singleton', id: 'preload_price_rules')]
    #[Maho\Config\Observer('sales_quote_collect_totals_before', area: 'api', type: 'singleton', id: 'preload_price_rules')]
    public function preloadPriceRules(\Maho\Event\Observer $observer)
    {
        /** @var Mage_Sales_Model_Quote $quote */
        $quote = $observer->getQuote();
        $date = Mage::app()->getLocale()->utcToStore($quote->getStoreId())->format(Mage_Core_Model_Locale::DATE_FORMAT);
        $wId = $quote->getStore()->getWebsiteId();
        $gId = $quote->getCustomerGroupId();

        $productIds = [];
        foreach ($quote->getAllItems() as $item) {
            $productIds[] = (int) $item->getProductId();
        }

        $this->preloadRulePrices($productIds, $date, $wId, $gId);
        return $this;
    }

    /** @param array<int, int|string|null> $productIds */
    private function preloadRulePrices(
        array $productIds,
        string|int|DateTimeInterface|null $date,
        int|string|null $websiteId,
        int|string|null $groupId,
    ): void {
        $missing = [];
        foreach ($productIds as $productId) {
            $key = $this->_getRulePricesKey([$date, $websiteId, $groupId, $productId]);
            if ($productId && !isset($this->_rulePrices[$key])) {
                $missing[$key] = $productId;
            }
        }

        if ($missing) {
            $prices = Mage::getResourceSingleton('catalogrule/rule')
                ->getRulePrices($date, $websiteId, $groupId, array_values($missing));
            foreach ($missing as $key => $productId) {
                $this->_rulePrices[$key] = $prices[$productId] ?? false;
            }
        }
    }

    /**
     * Apply catalog price rules to product on frontend
     *
     * @param \Maho\Event\Observer $observer
     *
     * @return  $this
     */
    #[Maho\Config\Observer('catalog_product_get_final_price', area: 'frontend', type: 'singleton')]
    #[Maho\Config\Observer('catalog_product_get_final_price', area: 'api', type: 'singleton')]
    public function processFrontFinalPrice($observer)
    {
        /** @var Mage_Catalog_Model_Product $product */
        $product    = $observer->getEvent()->getProduct();
        $pId        = $product->getId();
        $storeId    = $product->getStoreId();

        if ($observer->hasDate()) {
            $date = $observer->getEvent()->getDate();
        } else {
            $date = Mage::app()->getLocale()->utcToStore($storeId)->format(Mage_Core_Model_Locale::DATE_FORMAT);
        }

        if ($observer->hasWebsiteId()) {
            $wId = $observer->getEvent()->getWebsiteId();
        } else {
            $wId = Mage::app()->getStore($storeId)->getWebsiteId();
        }

        if ($observer->hasCustomerGroupId()) {
            $gId = $observer->getEvent()->getCustomerGroupId();
        } elseif ($product->hasCustomerGroupId()) {
            $gId = $product->getCustomerGroupId();
        } else {
            $gId = Mage::helper('customer')->getCurrentGroupId();
        }

        $key = $this->_getRulePricesKey([$date, $wId, $gId, $pId]);
        if (!isset($this->_rulePrices[$key])) {
            $rulePrice = Mage::getResourceModel('catalogrule/rule')
                ->getRulePrice($date, $wId, $gId, $pId);
            $this->_rulePrices[$key] = $rulePrice;
        }
        if ($this->_rulePrices[$key] !== false) {
            $finalPrice = min($product->getData('final_price'), $this->_rulePrices[$key]);
            $product->setFinalPrice($finalPrice);
        }
        return $this;
    }

    /**
     * Apply catalog price rules to product in admin
     *
     * @param \Maho\Event\Observer $observer
     *
     * @return  $this
     */
    #[Maho\Config\Observer('catalog_product_get_final_price', area: 'adminhtml', type: 'singleton')]
    #[Maho\Config\Observer('catalog_product_get_final_price', area: 'crontab', type: 'singleton')]
    public function processAdminFinalPrice($observer)
    {
        /** @var Mage_Catalog_Model_Product $product */
        $product = $observer->getEvent()->getProduct();
        // A product with no id, such as a custom order line, has no rule price
        if (!$product->getId()) {
            return $this;
        }
        $storeId = $product->getStoreId();
        $date = Mage::app()->getLocale()->utcToStore($storeId)->format(Mage_Core_Model_Locale::DATE_FORMAT);
        $key = false;

        if ($ruleData = Mage::registry('rule_data')) {
            $wId = $ruleData->getWebsiteId();
            $gId = $ruleData->getCustomerGroupId();
            $pId = $product->getId();

            $key = $this->_getRulePricesKey([$date, $wId, $gId, $pId]);
        } elseif (!is_null($storeId) && !is_null($product->getCustomerGroupId())) {
            $wId = Mage::app()->getStore($storeId)->getWebsiteId();
            $gId = $product->getCustomerGroupId();
            $pId = $product->getId();
            $key = $this->_getRulePricesKey([$date, $wId, $gId, $pId]);
        }

        if ($key) {
            if (isset($wId, $gId) && !isset($this->_rulePrices[$key])) {
                $rulePrice = Mage::getResourceModel('catalogrule/rule')
                    ->getRulePrice($date, $wId, $gId, $pId);
                $this->_rulePrices[$key] = $rulePrice;
            }
            if ($this->_rulePrices[$key] !== false) {
                $finalPrice = min($product->getData('final_price'), $this->_rulePrices[$key]);
                $product->setFinalPrice($finalPrice);
            }
        }

        return $this;
    }

    /**
     * Calculate price using catalog price rules of configurable product
     *
     * @return $this
     */
    #[Maho\Config\Observer('catalog_product_type_configurable_price', type: 'singleton')]
    public function catalogProductTypeConfigurablePrice(\Maho\Event\Observer $observer)
    {
        /** @var Mage_Catalog_Model_Product $product */
        $product = $observer->getEvent()->getProduct();
        if ($product instanceof Mage_Catalog_Model_Product
            && $product->getConfigurablePrice() !== null
        ) {
            // calcProductPriceRule() applies the option discount only to a product with a parent ID
            $hasParentId = $product->hasData('parent_id');
            $parentId = $product->getParentId();
            $product->setParentId($parentId ?: true);
            try {
                $productPriceRule = Mage::getModel('catalogrule/rule')->calcProductPriceRule($product, $product->getConfigurablePrice());
            } finally {
                if ($hasParentId) {
                    $product->setParentId($parentId);
                } else {
                    $product->unsetData('parent_id');
                }
            }
            if ($productPriceRule !== null) {
                $product->setConfigurablePrice($productPriceRule);
            }
        }

        return $this;
    }

    /**
     * Daily update catalog price rule by cron
     * Update include interval 3 days - current day - 1 days before + 1 days after
     * This method is called from cron process, cron is working in UTC time and
     * we should generate data for interval -1 day ... +1 day
     *
     * @param \Maho\Event\Observer $observer
     *
     * @return  $this
     */
    #[Maho\Config\CronJob('catalogrule_apply_all', schedule: '0 1 * * *')]
    public function dailyCatalogUpdate($observer)
    {
        /** @var Mage_CatalogRule_Model_Rule $model */
        $model = Mage::getSingleton('catalogrule/rule');
        $model->applyAll();

        return $this;
    }

    /**
     * Clean out calculated catalog rule prices for products
     */
    #[Maho\Config\Observer('catalogrule_after_apply', type: 'singleton')]
    public function flushPriceCache(): void
    {
        $this->_rulePrices = [];
        Mage_CatalogRule_Model_Rule::clearProductPriceRuleCache();
    }

    /**
     * Calculate minimal final price with catalog rule price
     *
     * @return $this
     */
    #[Maho\Config\Observer('prepare_catalog_product_price_index_table', type: 'singleton')]
    public function prepareCatalogProductPriceIndexTable(\Maho\Event\Observer $observer)
    {
        $select             = $observer->getEvent()->getSelect();

        $indexTable         = $observer->getEvent()->getIndexTable();
        $entityId           = $observer->getEvent()->getEntityId();
        $customerGroupId    = $observer->getEvent()->getCustomerGroupId();
        $websiteId          = $observer->getEvent()->getWebsiteId();
        $websiteDate        = $observer->getEvent()->getWebsiteDate();
        $updateFields       = $observer->getEvent()->getUpdateFields();

        Mage::getSingleton('catalogrule/rule_product_price')
            ->applyPriceRuleToIndexTable(
                $select,
                $indexTable,
                $entityId,
                $customerGroupId,
                $websiteId,
                $updateFields,
                $websiteDate,
            );

        return $this;
    }

    /**
     * Check rules that contains affected attribute
     * If rules were found they will be set to inactive and notice will be add to admin session
     */
    protected function _checkCatalogRulesAvailability(string $attributeCode): static
    {
        /** @var Mage_CatalogRule_Model_Resource_Rule_Collection $collection */
        $collection = Mage::getResourceModel('catalogrule/rule_collection')
            ->addAttributeInConditionFilter($attributeCode);

        $disabledRulesCount = 0;
        foreach ($collection as $rule) {
            /** @var Mage_CatalogRule_Model_Rule $rule */
            $rule->setIsActive(false);
            $this->_removeAttributeFromConditions($rule->getConditions(), $attributeCode);
            $rule->save();

            $disabledRulesCount++;
        }

        if ($disabledRulesCount) {
            Mage::getModel('catalogrule/rule')->applyAll();
            Mage::getSingleton('adminhtml/session')->addWarning(
                Mage::helper('catalogrule')->__('%d Catalog Price Rules based on "%s" attribute have been disabled.', $disabledRulesCount, $attributeCode),
            );
        }

        return $this;
    }

    /**
     * Remove catalog attribute condition by attribute code from rule conditions
     */
    protected function _removeAttributeFromConditions(Mage_Rule_Model_Condition_Combine $combine, string $attributeCode): void
    {
        $conditions = $combine->getConditions();
        foreach ($conditions as $conditionId => $condition) {
            if ($condition instanceof Mage_Rule_Model_Condition_Combine) {
                $this->_removeAttributeFromConditions($condition, $attributeCode);
            }
            if ($condition instanceof Mage_Rule_Model_Condition_Product_Abstract) {
                if ($condition->getAttribute() == $attributeCode) {
                    unset($conditions[$conditionId]);
                }
            }
        }
        $combine->setConditions($conditions);
    }

    /**
     * After save attribute if it is not used for promo rules already check rules for containing this attribute
     *
     * @return $this
     */
    #[Maho\Config\Observer('catalog_entity_attribute_save_after', area: 'adminhtml', type: 'singleton')]
    public function catalogAttributeSaveAfter(\Maho\Event\Observer $observer)
    {
        /** @var Mage_Catalog_Model_Entity_Attribute $attribute */
        $attribute = $observer->getEvent()->getAttribute();
        if ($attribute->dataHasChangedFor('is_used_for_promo_rules') && !$attribute->getIsUsedForPromoRules()) {
            $this->_checkCatalogRulesAvailability($attribute->getAttributeCode());
        }

        return $this;
    }

    /**
     * After delete attribute check rules that contains deleted attribute
     *
     * @return $this
     */
    #[Maho\Config\Observer('catalog_entity_attribute_delete_after', area: 'adminhtml', type: 'singleton')]
    public function catalogAttributeDeleteAfter(\Maho\Event\Observer $observer)
    {
        /** @var Mage_Catalog_Model_Entity_Attribute $attribute */
        $attribute = $observer->getEvent()->getAttribute();
        if ($attribute->getIsUsedForPromoRules()) {
            $this->_checkCatalogRulesAvailability($attribute->getAttributeCode());
        }

        return $this;
    }

    /**
     * @return $this
     * @throws Mage_Core_Model_Store_Exception
     */
    #[Maho\Config\Observer('prepare_catalog_product_collection_prices', area: 'frontend', type: 'singleton')]
    public function prepareCatalogProductCollectionPrices(\Maho\Event\Observer $observer)
    {
        /** @var Mage_Catalog_Model_Resource_Product_Collection $collection */
        $collection = $observer->getEvent()->getCollection();
        $store      = Mage::app()->getStore($observer->getEvent()->getStoreId());
        $websiteId  = $store->getWebsiteId();
        if ($observer->getEvent()->hasCustomerGroupId()) {
            $groupId = $observer->getEvent()->getCustomerGroupId();
        } else {
            $groupId = Mage::helper('customer')->getCurrentGroupId();
        }
        if ($observer->getEvent()->hasDate()) {
            $date = $observer->getEvent()->getDate();
        } else {
            $date = Mage::app()->getLocale()->utcToStore($store)->format(Mage_Core_Model_Locale::DATE_FORMAT);
        }

        $productIds = [];
        /** @var Mage_Catalog_Model_Product $product */
        foreach ($collection as $product) {
            $productIds[] = $product->getId();
        }

        $this->preloadRulePrices($productIds, $date, $websiteId, $groupId);
        return $this;
    }

    /**
     * Create catalog rule relations for imported products
     */
    #[Maho\Config\Observer('catalog_product_import_finish_before', area: 'adminhtml', type: 'singleton')]
    public function createCatalogRulesRelations(\Maho\Event\Observer $observer): void
    {
        /** @var Mage_ImportExport_Model_Import_Entity_Product $adapter */
        $adapter = $observer->getEvent()->getAdapter();
        $affectedEntityIds = $adapter->getAffectedEntityIds();

        if (empty($affectedEntityIds)) {
            return;
        }

        $rules = Mage::getModel('catalogrule/rule')->getCollection()
            ->addFieldToFilter('is_active', 1);

        /** @var Mage_CatalogRule_Model_Rule $rule */
        foreach ($rules as $rule) {
            $rule->setProductsFilter($affectedEntityIds);
            Mage::getResourceSingleton('catalogrule/rule')->updateRuleProductData($rule);
        }
    }

    /**
     * Runs Catalog Product Price Reindex
     */
    public function runCatalogProductPriceReindex(\Maho\Event\Observer $observer): void
    {
        $indexProcess = Mage::getSingleton('index/indexer')->getProcessByCode('catalog_product_price');
        if ($indexProcess) {
            $indexProcess->reindexAll();
        }
    }

    /**
     * Generate key for rule prices
     *
     * @param array $keyInfo
     * @return string
     */
    protected function _getRulePricesKey($keyInfo)
    {
        // Convert DateTime objects to date strings for key generation
        $processedInfo = [];
        foreach ($keyInfo as $info) {
            if ($info instanceof DateTimeInterface) {
                $processedInfo[] = $info->format(Mage_Core_Model_Locale::DATE_FORMAT);
            } else {
                $processedInfo[] = $info;
            }
        }
        return implode('|', $processedInfo);
    }
}
