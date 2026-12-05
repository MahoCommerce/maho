<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogIndex
 */

declare(strict_types=1);

/**
 * CatalogIndex Data Retriever Abstract Model
 *
 * @package    Mage_CatalogIndex
 *
 * @method Mage_CatalogIndex_Model_Resource_Data_Abstract getResource()
 *
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * @phpstan-type LinkSettings array{table: string, parent_field: string, child_field: string, additional?: array<string, int|string>}
 * @phpstan-type MinimalPrice array<string, DbValue|float>
 * A database row of a tier price of a product, with these keys. The tier columns are null when the product
 * has no tier price.
 * - entity_id: the product ID
 * - type_id: the product type code
 * - customer_group_id: the customer group of the tier
 * - qty: the quantity from which the tier applies
 * - value: the tier price
 * - all_groups: 1 when the tier applies to all customer groups
 * @phpstan-type TierPriceRow array<string, DbValue>
 */
class Mage_CatalogIndex_Model_Data_Abstract extends Mage_Core_Model_Abstract
{
    /**
     * Product Type instance
     *
     * @var Mage_Catalog_Model_Product_Type_Abstract|Mage_Core_Model_Abstract|null
     */
    protected $_typeInstance;

    /**
     * Defines when product type has children
     *
     * @var array<int, bool>|false
     */
    protected $_haveChildren = [
        Mage_CatalogIndex_Model_Retreiver::CHILDREN_FOR_TIERS => true,
        Mage_CatalogIndex_Model_Retreiver::CHILDREN_FOR_PRICES => true,
        Mage_CatalogIndex_Model_Retreiver::CHILDREN_FOR_ATTRIBUTES => true,
    ];

    /**
     * Defines when product type has parents
     *
     * @var bool
     */
    protected $_haveParents = true;

    public const int LINK_GET_CHILDREN = 1;
    public const int LINK_GET_PARENTS = 2;

    /**
     * Initialize abstract resource model
     */
    #[\Override]
    protected function _construct()
    {
        $this->_init('catalogindex/data_abstract');
    }

    /**
     * Return all children ids
     *
     * @param int|list<int|string> $parentIds
     * @return list<int>|false
     */
    public function getChildProductIds(Mage_Core_Model_Store $store, int|array $parentIds): array|false
    {
        if (!$this->_haveChildren) {
            return false;
        }

        if (!$this->_getLinkSettings()) {
            return false;
        }

        return $this->fetchLinkInformation($store, $this->_getLinkSettings(), self::LINK_GET_CHILDREN, $parentIds);
    }

    /**
     * Return all parent ids
     *
     * @param int|list<int|string> $childIds
     * @return list<int>|false
     */
    public function getParentProductIds(Mage_Core_Model_Store $store, int|array $childIds): array|false
    {
        if (!$this->_haveParents) {
            return false;
        }

        if (!$this->_getLinkSettings()) {
            return false;
        }

        return $this->fetchLinkInformation($store, $this->_getLinkSettings(), self::LINK_GET_PARENTS, $childIds);
    }

    /**
     * Returns an array of product children/parents
     *
     * @param LinkSettings $settings
     * @param int|list<int|string> $suppliedId
     * @return list<int>
     */
    protected function fetchLinkInformation(Mage_Core_Model_Store $store, array $settings, int $type, int|array $suppliedId): array
    {
        switch ($type) {
            case self::LINK_GET_CHILDREN:
                $whereField = $settings['parent_field'];
                $idField = $settings['child_field'];
                break;

            case self::LINK_GET_PARENTS:
                $idField = $settings['parent_field'];
                $whereField = $settings['child_field'];
                break;

            default:
                throw new InvalidArgumentException("Unknown link type {$type}.");
        }

        $additional = $settings['additional'] ?? [];

        return $this->getResource()->fetchLinkInformation($store->getId(), $settings['table'], $idField, $whereField, $suppliedId, $additional);
    }

    /**
     * Fetch final price for product, or null for a product type that has no price of its own
     */
    public function getFinalPrice(int $productId, Mage_Core_Model_Store $store, Mage_Customer_Model_Group $group): ?float
    {
        $basePrice = $specialPrice = $specialPriceFrom = $specialPriceTo = null;
        $priceId = Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'price');
        $specialPriceId = Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'special_price');
        $specialPriceFromId = Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'special_from_date');
        $specialPriceToId = Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'special_to_date');

        $attributes = [$priceId, $specialPriceId, $specialPriceFromId, $specialPriceToId];

        $productData = $this->getAttributeData([$productId], $attributes, $store);
        foreach ($productData as $row) {
            switch ($row['attribute_id']) {
                case $priceId:
                    $basePrice = $row['value'];
                    break;
                case $specialPriceId:
                    $specialPrice = $row['value'];
                    break;
                case $specialPriceFromId:
                    $specialPriceFrom = $row['value'];
                    break;
                case $specialPriceToId:
                    $specialPriceTo = $row['value'];
                    break;
            }
        }

        $finalPrice = Mage::getSingleton('catalog/product_type')
            ->priceFactory($this->getTypeCode())
            ->calculatePrice($basePrice, $specialPrice, $specialPriceFrom, $specialPriceTo, false, $store, $group, $productId);

        // calculatePrice() returns the price attribute string when no special price or rule price is lower
        return (float) $finalPrice;
    }

    /**
     * Return minimal prices for specified products
     *
     * @param list<int|string> $products
     * @return list<MinimalPrice>|null
     */
    public function getMinimalPrice(array $products, Mage_Core_Model_Store $store): ?array
    {
        $priceAttributes = [
            Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'tier_price'),
            Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'price')];

        $data = $this->getResource()->getMinimalPrice($products, $priceAttributes, $store->getId());

        $this->setMinimalPriceData($data);
        $eventData = ['indexer' => $this, 'product_ids' => $products, 'store' => $store];
        Mage::dispatchEvent('catalogindex_get_minimal_price', $eventData);
        $data = $this->getMinimalPriceData();

        return $data;
    }

    /**
     * Get tax class id for a product
     *
     * @param int $productId
     * @param Mage_Core_Model_Store $store
     * @return int
     */
    public function getTaxClassId($productId, $store)
    {
        $attributeId = Mage::getSingleton('eav/entity_attribute')->getIdByCode(Mage_Catalog_Model_Product::ENTITY, 'tax_class_id');
        $taxClassId  = $this->getResource()->getAttributeData([$productId], [$attributeId], $store->getId());
        if (is_array($taxClassId) && isset($taxClassId[0]['value'])) {
            $taxClassId = $taxClassId[0]['value'];
        } else {
            $taxClassId = 0;
        }
        return $taxClassId;
    }

    /**
     * Return the tier prices of $products in the website of $store
     *
     * @param list<int> $products the product IDs
     * @return list<TierPriceRow>
     */
    public function getTierPrices(array $products, Mage_Core_Model_Store $store): array
    {
        return $this->getResource()->getTierPrices($products, $store->getWebsiteId());
    }

    /**
     * Retrieve specified attribute data for specified products from specified store
     *
     * @param list<int|string>|string $products the product IDs, or an SQL expression that gives them
     * @param list<int> $attributes
     * @return list<array<string, DbValue>>
     */
    public function getAttributeData(array|string $products, array $attributes, Mage_Core_Model_Store $store): array
    {
        return $this->getResource()->getAttributeData($products, $attributes, $store->getId());
    }

    /**
     * Retrieve product type code
     *
     * @return string
     */
    public function getTypeCode()
    {
        Mage::throwException('Define custom data retreiver with getTypeCode function');
    }

    /**
     * Get child link table and field settings
     *
     * @return LinkSettings|false
     */
    protected function _getLinkSettings(): array|false
    {
        return false;
    }

    /**
     * Returns if type supports children of the specified type
     *
     * @param int $type
     * @return bool
     */
    public function areChildrenIndexable($type)
    {
        if (!$this->_haveChildren || !isset($this->_haveChildren[$type]) || !$this->_haveChildren[$type]) {
            return false;
        }
        return true;
    }

    /**
     * Retrieve Product Type Instance
     */
    public function getTypeInstance(): Mage_Catalog_Model_Product_Type_Abstract
    {
        if (is_null($this->_typeInstance)) {
            $product = Mage::getModel('catalog/product');
            $product->setTypeId($this->getTypeCode());
            $this->_typeInstance = Mage::getSingleton('catalog/product_type')
                ->factory($product, true);
        }
        return $this->_typeInstance;
    }

    /**
     * @return list<MinimalPrice>|null
     */
    public function getMinimalPriceData(): ?array
    {
        return $this->getData('minimal_price_data');
    }

    /**
     * @param list<MinimalPrice>|null $value
     */
    public function setMinimalPriceData(?array $value): static
    {
        return $this->setData('minimal_price_data', $value);
    }

}
