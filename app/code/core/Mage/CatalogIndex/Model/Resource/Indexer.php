<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogIndex
 */

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * @phpstan-import-type TierPriceRow from Mage_CatalogIndex_Model_Data_Abstract
 * @phpstan-import-type MinimalPrice from Mage_CatalogIndex_Model_Data_Abstract
 * @phpstan-import-type AttributeValueRow from Mage_CatalogIndex_Model_Data_Abstract
 */
class Mage_CatalogIndex_Model_Resource_Indexer extends Mage_Core_Model_Resource_Db_Abstract
{
    /**
     * Rows that wait for _commitInsert(), by table
     *
     * @var array<string, list<list<DbValue|float>>>
     */
    protected array $_insertData     = [];

    /**
     * Columns of the rows of each table
     *
     * @var array<string, list<string>>
     */
    protected array $_tableFields    = [];

    /**
     * The loaded attributes, by attribute ID
     *
     * @var array<int, Mage_Eav_Model_Entity_Attribute>
     */
    protected array $_attributeCache = [];

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product', 'entity_id');
    }

    /**
     * @param int $id
     * @return Mage_Eav_Model_Entity_Attribute
     */
    protected function _loadAttribute($id)
    {
        $this->_attributeCache[$id] ??= Mage::getModel('eav/entity_attribute')->load($id);

        return $this->_attributeCache[$id];
    }

    /**
     * Delete index data by specific conditions
     *
     * @param bool|list<int> $eav clear eav index data flag, or the attribute IDs to clear
     * @param bool|list<int> $price clear price index data flag, or the attribute IDs to clear
     * @param bool $minimal clear minimal price index data flag
     * @param bool $finalPrice clear final price index data flag
     * @param bool $tierPrice clear tier price index data flag
     * @param Mage_Catalog_Model_Product|Mage_Catalog_Model_Product_Condition_Interface|list<int>|null $products applicable products, or their IDs
     * @param Mage_Core_Model_Store|Mage_Core_Model_Resource_Store_Collection|array<int, Mage_Core_Model_Store|int>|null $store applicable stores, or their IDs
     */
    public function clear(
        bool|array $eav = true,
        bool|array $price = true,
        bool $minimal = true,
        bool $finalPrice = true,
        bool $tierPrice = true,
        Mage_Catalog_Model_Product|Mage_Catalog_Model_Product_Condition_Interface|array|null $products = null,
        Mage_Core_Model_Store|Mage_Core_Model_Resource_Store_Collection|array|null $store = null,
    ): void {
        $suffix = '';
        $priceSuffix = '';
        $tables = ['eav' => 'catalogindex/eav', 'price' => 'catalogindex/price'];
        if (!is_null($products)) {
            if ($products instanceof Mage_Catalog_Model_Product) {
                $products = [(int) $products->getId()];
            } elseif ($products instanceof Mage_Catalog_Model_Product_Condition_Interface) {
                $suffix = 'entity_id IN (' . $products->getIdsSelect($this->_getWriteAdapter())->__toString() . ')';
            }
            if (empty($suffix)) {
                $suffix = $this->_getWriteAdapter()->quoteInto('entity_id in (?)', $products);
            }
        }
        if (!is_null($store)) {
            $websiteIds = [];

            if ($store instanceof Mage_Core_Model_Store) {
                $store = $store->getId();
                $websiteIds[] = Mage::app()->getStore($store)->getWebsiteId();
            } elseif ($store instanceof Mage_Core_Model_Resource_Store_Collection) {
                $store = $store->getAllIds();
                foreach ($store as $one) {
                    $websiteIds[] = Mage::app()->getStore($one)->getWebsiteId();
                }
            } elseif (is_array($store)) {
                $resultStores = [];
                foreach ($store as $s) {
                    if ($s instanceof Mage_Core_Model_Store) {
                        $resultStores[] = $s->getId();
                        $websiteIds[] = $s->getWebsiteId();
                    } elseif (is_numeric($s)) {
                        $websiteIds[] = Mage::app()->getStore($s)->getWebsiteId();
                        $resultStores[] = $s;
                    }
                }
                $store = $resultStores;
            }

            if ($suffix) {
                $suffix .= ' AND ';
            }

            $priceSuffix = $suffix . $this->_getWriteAdapter()->quoteInto('website_id in (?)', $websiteIds);
            $suffix .= $this->_getWriteAdapter()->quoteInto('store_id in (?)', $store);
        }

        if ($tierPrice) {
            $tables['tierPrice'] = 'catalogindex/price';
            $tierPrice = [Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'tier_price')];
        }
        if ($finalPrice) {
            $tables['finalPrice'] = 'catalogindex/price';
            $tierPrice = [Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'price')];
        }
        if ($minimal) {
            $tables['minimal'] = 'catalogindex/minimal_price';
        }

        foreach ($tables as $variable => $table) {
            $variable = ${$variable};
            $suffixToInsert = $suffix;
            if (in_array($table, $this->_getPriceTables())) {
                $suffixToInsert = $priceSuffix;
            }

            if ($variable === true) {
                $query = "DELETE FROM {$this->getTable($table)} ";
                if ($suffixToInsert) {
                    $query .= "WHERE {$suffixToInsert}";
                }

                $this->_getWriteAdapter()->query($query);
            } elseif (is_array($variable) && count($variable)) {
                $query  = "DELETE FROM {$this->getTable($table)} WHERE ";
                $query .= $this->_getWriteAdapter()->quoteInto('attribute_id in (?)', $variable);
                if ($suffixToInsert) {
                    $query .= " AND {$suffixToInsert}";
                }

                $this->_getWriteAdapter()->query($query);
            }
        }
    }

    /**
     * Get tables which are used for index related with price
     *
     * @return list<string>
     */
    protected function _getPriceTables(): array
    {
        return ['catalogindex/price', 'catalogindex/minimal_price'];
    }

    /**
     * Reindex data for tier prices
     *
     * @param list<int> $products the product IDs
     * @param int|null $forcedId the ID of the parent product, to index the data of the children under it
     */
    public function reindexTiers(array $products, Mage_Core_Model_Store $store, ?int $forcedId = null): static
    {
        $websiteId = $store->getWebsiteId();
        $attribute = Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'tier_price');
        $this->_beginInsert(
            'catalogindex/price',
            ['entity_id', 'attribute_id', 'value', 'website_id', 'customer_group_id', 'qty'],
        );

        /**
         * Get information about product types
         * [$productType => []]
         */
        $products = Mage::getSingleton('catalogindex/retreiver')->assignProductTypes($products);
        if (is_null($forcedId)) {
            foreach ($products as $type => $typeIds) {
                $retreiver = Mage::getSingleton('catalogindex/retreiver')->getRetreiver($type);
                if ($retreiver->areChildrenIndexable(Mage_CatalogIndex_Model_Retreiver::CHILDREN_FOR_TIERS)) {
                    foreach ($typeIds as $id) {
                        $children = $retreiver->getChildProductIds($store, [$id]);
                        if ($children) {
                            $this->reindexTiers($children, $store, $id);
                        }
                    }
                }
            }
        }

        $attributeIndex = $this->getTierData($products, $store);
        foreach ($attributeIndex as $index) {
            $id = ($forcedId ?? $index['entity_id']);
            if ($id && $index['value']) {
                if ($index['all_groups'] == 1) {
                    foreach (Mage::getSingleton('catalogindex/retreiver')->getCustomerGroups() as $group) {
                        $this->_insert('catalogindex/price', [
                            $id,
                            $attribute,
                            $index['value'],
                            $websiteId,
                            (int) $group->getId(),
                            (int) $index['qty'],
                        ]);
                    }
                } else {
                    $this->_insert('catalogindex/price', [
                        $id,
                        $attribute,
                        $index['value'],
                        $websiteId,
                        (int) $index['customer_group_id'],
                        (int) $index['qty'],
                    ]);
                }
            }
        }
        $this->_commitInsert('catalogindex/price');
        return $this;
    }

    /**
     * Reindex product prices
     *
     * @param list<int> $products the product IDs
     * @param list<int> $attributeIds
     */
    public function reindexPrices(array $products, array $attributeIds, Mage_Core_Model_Store $store): static
    {
        $this->reindexAttributes($products, $attributeIds, $store, null, 'catalogindex/price', true);
        return $this;
    }

    /**
     * Reindex product final prices
     *
     * @param list<int> $products the product IDs
     * @param int|null $forcedId the ID of the parent product, to index the data of the children under it
     */
    public function reindexFinalPrices(array $products, Mage_Core_Model_Store $store, ?int $forcedId = null): static
    {
        $priceAttribute = Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'price');
        $this->_beginInsert('catalogindex/price', [
            'entity_id',
            'website_id',
            'customer_group_id',
            'value',
            'attribute_id',
            'tax_class_id',
        ]);

        $productTypes = Mage::getSingleton('catalogindex/retreiver')->assignProductTypes($products);
        foreach ($productTypes as $type => $products) {
            $retreiver = Mage::getSingleton('catalogindex/retreiver')->getRetreiver($type);
            foreach ($products as $product) {
                if (is_null($forcedId)) {
                    if ($retreiver->areChildrenIndexable(Mage_CatalogIndex_Model_Retreiver::CHILDREN_FOR_PRICES)) {
                        $children = $retreiver->getChildProductIds($store, [$product]);
                        if ($children) {
                            $this->reindexFinalPrices($children, $store, $product);
                        }
                    }
                }
                foreach (Mage::getSingleton('catalogindex/retreiver')->getCustomerGroups() as $group) {
                    $finalPrice = $retreiver->getFinalPrice($product, $store, $group);
                    $taxClassId = $retreiver->getTaxClassId($product, $store);
                    $id = $product;
                    if (!is_null($forcedId)) {
                        $id = $forcedId;
                    }

                    if ($finalPrice !== null && $id !== false && $priceAttribute !== false) {
                        $this->_insert('catalogindex/price', [
                            $id,
                            $store->getWebsiteId(),
                            $group->getId(),
                            $finalPrice,
                            $priceAttribute,
                            $taxClassId,
                        ]);
                    }
                }
            }
        }
        $this->_commitInsert('catalogindex/price');
        return $this;
    }

    /**
     * Reindex product minimal prices
     *
     * @param list<int> $products the product IDs
     */
    public function reindexMinimalPrices(array $products, Mage_Core_Model_Store $store): static
    {
        $this->_beginInsert('catalogindex/minimal_price', [
            'website_id',
            'entity_id',
            'customer_group_id',
            'value',
            'tax_class_id',
        ]);
        $this->clear(false, false, true, false, false, $products, $store);
        $products = Mage::getSingleton('catalogindex/retreiver')->assignProductTypes($products);

        foreach ($products as $type => $typeIds) {
            $retreiver = Mage::getSingleton('catalogindex/retreiver')->getRetreiver($type);

            foreach ($typeIds as $id) {
                $minimal = [];
                if ($retreiver->areChildrenIndexable(Mage_CatalogIndex_Model_Retreiver::CHILDREN_FOR_PRICES)) {
                    $children = $retreiver->getChildProductIds($store, [$id]);
                    if ($children) {
                        $minimal = $this->getMinimalPrice([$type => $children], $store);
                    }
                } else {
                    $minimal = $this->getMinimalPrice([$type => [$id]], $store);
                }

                foreach ($minimal as $price) {
                    $price['tax_class_id'] ??= 0;
                    $this->_insert('catalogindex/minimal_price', [
                        $store->getWebsiteId(),
                        $id,
                        $price['customer_group_id'],
                        $price['minimal_value'],
                        $price['tax_class_id'],
                    ]);
                }
            }
        }

        $this->_commitInsert('catalogindex/minimal_price');
        return $this;
    }

    /**
     * Reindex attributes data
     *
     * @param list<int> $products the product IDs
     * @param list<int> $attributeIds
     * @param int|null $forcedId the ID of the parent product, to index the data of the children under it
     */
    public function reindexAttributes(
        array $products,
        array $attributeIds,
        Mage_Core_Model_Store $store,
        ?int $forcedId = null,
        string $table = 'catalogindex/eav',
        bool $storeIsWebsite = false,
    ): static {
        $storeField = 'store_id';
        $websiteId = null;
        if ($storeIsWebsite) {
            $storeField = 'website_id';
            $websiteId = $store->getWebsiteId();
        }

        $this->_beginInsert($table, ['entity_id', 'attribute_id', 'value', $storeField]);

        $products = Mage::getSingleton('catalogindex/retreiver')->assignProductTypes($products);

        if (is_null($forcedId)) {
            foreach ($products as $type => $typeIds) {
                $retreiver = Mage::getSingleton('catalogindex/retreiver')->getRetreiver($type);
                if ($retreiver->areChildrenIndexable(Mage_CatalogIndex_Model_Retreiver::CHILDREN_FOR_ATTRIBUTES)) {
                    foreach ($typeIds as $id) {
                        $children = $retreiver->getChildProductIds($store, [$id]);
                        if ($children) {
                            $this->reindexAttributes($children, $attributeIds, $store, $id, $table, $storeIsWebsite);
                        }
                    }
                }
            }
        }

        $attributeIndex = $this->getProductData($products, $attributeIds, $store);
        foreach ($attributeIndex as $index) {
            $id = ($forcedId ?? $index['entity_id']);

            if ($id && $index['attribute_id'] && isset($index['value'])) {
                $attribute = $this->_loadAttribute((int) $index['attribute_id']);
                if ($attribute->getFrontendInput() == 'multiselect') {
                    $index['value'] = explode(',', $index['value']);
                }

                if (is_array($index['value'])) {
                    foreach ($index['value'] as $value) {
                        $this->_insert($table, [
                            $id,
                            $index['attribute_id'],
                            $value,
                            ($websiteId ?? $store->getId()),
                        ]);
                    }
                } else {
                    $this->_insert($table, [
                        $id,
                        $index['attribute_id'],
                        $index['value'],
                        ($websiteId ?? $store->getId()),
                    ]);
                }
            }
        }

        $this->_commitInsert($table);
        return $this;
    }

    /**
     * Get tier prices data by set of products
     *
     * @param array<string, list<int>> $products the product IDs by product type
     * @return list<TierPriceRow>
     */
    public function getTierData(array $products, Mage_Core_Model_Store $store): array
    {
        $result = [];
        foreach ($products as $type => $typeIds) {
            $retreiver = Mage::getSingleton('catalogindex/retreiver')->getRetreiver($type);
            $byType = $retreiver->getTierPrices($typeIds, $store);
            if ($byType) {
                $result = array_merge($result, $byType);
            }
        }
        return $result;
    }

    /**
     * Get minimal prices by set of the products
     *
     * @param array<string, list<int>> $products the product IDs by product type
     * @return list<MinimalPrice>
     */
    public function getMinimalPrice(array $products, Mage_Core_Model_Store $store): array
    {
        $result = [];
        foreach ($products as $type => $typeIds) {
            $retreiver = Mage::getSingleton('catalogindex/retreiver')->getRetreiver($type);
            $byType = $retreiver->getMinimalPrice($typeIds, $store);
            if ($byType) {
                $result = array_merge($result, $byType);
            }
        }
        return $result;
    }

    /**
     * Get data for products
     *
     * @param array<string, list<int>> $products the product IDs by product type
     * @param list<int> $attributeIds
     * @return list<AttributeValueRow>
     */
    public function getProductData(array $products, array $attributeIds, Mage_Core_Model_Store $store): array
    {
        $result = [];
        foreach ($products as $type => $typeIds) {
            $retreiver = Mage::getSingleton('catalogindex/retreiver')->getRetreiver($type);
            $byType = $retreiver->getAttributeData($typeIds, $attributeIds, $store);
            if ($byType) {
                $result = array_merge($result, $byType);
            }
        }
        return $result;
    }

    /**
     * Prepare base information for data insert
     *
     * @param list<string> $fields
     */
    protected function _beginInsert(string $table, array $fields): static
    {
        $this->_tableFields[$table] = $fields;
        return $this;
    }

    /**
     * Put data into table
     *
     * @param string $table
     * @param bool $forced
     * @return $this
     */
    protected function _commitInsert($table, $forced = true): static
    {
        if (isset($this->_insertData[$table]) && count($this->_insertData[$table]) && ($forced || count($this->_insertData[$table]) >= 100)) {
            $query = 'REPLACE INTO ' . $this->getTable($table) . ' (' . implode(', ', $this->_tableFields[$table]) . ') VALUES ';
            $separator = '';
            foreach ($this->_insertData[$table] as $row) {
                $rowString = $this->_getWriteAdapter()->quoteInto('(?)', $row);
                $query .= $separator . $rowString;
                $separator = ', ';
            }
            $this->_getWriteAdapter()->query($query);
            $this->_insertData[$table] = [];
        }
        return $this;
    }

    /**
     * Insert data to table
     *
     * @param list<DbValue|float> $data
     */
    protected function _insert(string $table, array $data): static
    {
        $this->_insertData[$table][] = $data;
        $this->_commitInsert($table, false);
        return $this;
    }
}
