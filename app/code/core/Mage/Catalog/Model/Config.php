<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Model_Config extends Mage_Eav_Model_Config
{
    public const string XML_PATH_LIST_DEFAULT_SORT_BY     = 'catalog/frontend/default_sort_by';
    public const string XML_PATH_SORT_DAYS                = 'catalog/frontend/sort_days';

    public const string SORT_NEWEST      = 'newest';
    public const string SORT_BESTSELLERS = 'bestsellers';
    public const string SORT_MOST_VIEWED = 'most_viewed';

    /**
     * Sorts that list the highest value first, unless the shopper picks a direction.
     */
    public const array DESCENDING_SORTS = [self::SORT_NEWEST, self::SORT_BESTSELLERS, self::SORT_MOST_VIEWED];

    /**
     * @var array<int, array<int, ?string>>|null the attribute set names, by entity type ID and attribute set ID
     */
    protected ?array $_attributeSetsById = null;

    /**
     * @var array<int, array<string, int>>|null the attribute set IDs, by entity type ID and attribute set name in lowercase
     */
    protected ?array $_attributeSetsByName = null;

    /**
     * @var array<int, array<int, ?string>>|null the attribute group names, by attribute set ID and attribute group ID
     */
    protected ?array $_attributeGroupsById = null;

    /**
     * @var array<int, array<string, int>>|null the attribute group IDs, by attribute set ID and attribute group name in lowercase
     */
    protected ?array $_attributeGroupsByName = null;

    /**
     * @var array<string, string>|null the product type names, by product type ID
     */
    protected ?array $_productTypesById = null;

    /**
     * @var array<string, string>|null the product type IDs, by product type name in lowercase
     */
    protected ?array $_productTypesByName = null;

    /**
     * Array of attributes codes needed for product load
     *
     * @var list<string>|null
     */
    protected ?array $_productAttributes = null;

    /**
     * Product Attributes used in product listing
     *
     * @var array<string, Mage_Eav_Model_Entity_Attribute_Abstract>|null
     */
    protected ?array $_usedInProductListing = null;

    /**
     * Product Attributes For Sort By
     *
     * @var array<string, Mage_Eav_Model_Entity_Attribute_Abstract>|null
     */
    protected ?array $_usedForSortBy = null;

    protected ?int $_storeId = null;

    public const string XML_PATH_PRODUCT_COLLECTION_ATTRIBUTES = 'frontend/product/collection/attributes';

    /**
     * @param int $storeId
     * @return $this
     */
    public function setStoreId($storeId): static
    {
        $this->_storeId = $storeId;
        return $this;
    }

    /**
     * Return store id, if is not set return current app store
     *
     * @return int
     */
    public function getStoreId()
    {
        return $this->_storeId ?? Mage::app()->getStore()->getId();
    }

    /**
     * @return $this
     */
    public function loadAttributeSets(): static
    {
        if ($this->_attributeSetsById) {
            return $this;
        }

        $attributeSetCollection = Mage::getResourceModel('eav/entity_attribute_set_collection')
            ->load();

        $this->_attributeSetsById = [];
        $this->_attributeSetsByName = [];
        foreach ($attributeSetCollection as $id => $attributeSet) {
            $entityTypeId = $attributeSet->getEntityTypeId();
            $name = $attributeSet->getAttributeSetName();
            $this->_attributeSetsById[$entityTypeId][$id] = $name;
            $this->_attributeSetsByName[$entityTypeId][strtolower($name)] = $id;
        }
        return $this;
    }

    /**
     * @param int $entityTypeId
     * @param int $id
     * @return bool
     */
    public function getAttributeSetName($entityTypeId, $id)
    {
        if (!is_numeric($id)) {
            return $id;
        }
        $this->loadAttributeSets();

        if (!is_numeric($entityTypeId)) {
            $entityTypeId = $this->getEntityType($entityTypeId)->getId();
        }
        return $this->_attributeSetsById[$entityTypeId][$id] ?? false;
    }

    /**
     * @param int|string $entityTypeId
     * @param string $name
     * @return bool|string
     */
    public function getAttributeSetId($entityTypeId, $name)
    {
        if (is_numeric($name)) {
            return $name;
        }
        $this->loadAttributeSets();

        if (!is_numeric($entityTypeId)) {
            $entityTypeId = $this->getEntityType($entityTypeId)->getId();
        }
        $name = strtolower($name);
        return $this->_attributeSetsByName[$entityTypeId][$name] ?? false;
    }

    /**
     * @return $this
     */
    public function loadAttributeGroups(): static
    {
        if ($this->_attributeGroupsById) {
            return $this;
        }

        $attributeSetCollection = Mage::getResourceModel('eav/entity_attribute_group_collection')
            ->load();

        $this->_attributeGroupsById = [];
        $this->_attributeGroupsByName = [];
        foreach ($attributeSetCollection as $id => $attributeGroup) {
            $attributeSetId = $attributeGroup->getAttributeSetId();
            $name = $attributeGroup->getAttributeGroupName();
            $this->_attributeGroupsById[$attributeSetId][$id] = $name;
            $this->_attributeGroupsByName[$attributeSetId][strtolower($name)] = $id;
        }
        return $this;
    }

    /**
     * @param int $attributeSetId
     * @param int $id
     * @return bool
     */
    public function getAttributeGroupName($attributeSetId, $id)
    {
        if (!is_numeric($id)) {
            return $id;
        }

        $this->loadAttributeGroups();

        if (!is_numeric($attributeSetId)) {
            $attributeSetId = $this->getAttributeSetId(Mage_Catalog_Model_Product::ENTITY, $attributeSetId);
        }
        return $this->_attributeGroupsById[$attributeSetId][$id] ?? false;
    }

    /**
     * @param int $attributeSetId
     * @param string $name
     * @return bool|string
     */
    public function getAttributeGroupId($attributeSetId, $name)
    {
        if (is_numeric($name)) {
            return $name;
        }

        $this->loadAttributeGroups();

        if (!is_numeric($attributeSetId)) {
            $attributeSetId = $this->getAttributeSetId(Mage_Catalog_Model_Product::ENTITY, $attributeSetId);
        }
        $name = strtolower($name);
        return $this->_attributeGroupsByName[$attributeSetId][$name] ?? false;
    }

    /**
     * @return $this
     */
    public function loadProductTypes(): static
    {
        if ($this->_productTypesById) {
            return $this;
        }

        /*
        $productTypeCollection = Mage::getResourceModel('catalog/product_type_collection')
            ->load();
        */
        $productTypeCollection = Mage::getModel('catalog/product_type')
            ->getOptionArray();

        $this->_productTypesById = [];
        $this->_productTypesByName = [];
        foreach ($productTypeCollection as $id => $type) {
            //$name = $type->getCode();
            $name = $type;
            $this->_productTypesById[$id] = $name;
            $this->_productTypesByName[strtolower($name)] = $id;
        }
        return $this;
    }

    /**
     * @param string $name
     * @return bool|string
     */
    public function getProductTypeId($name)
    {
        if (is_numeric($name)) {
            return $name;
        }

        $this->loadProductTypes();

        $name = strtolower($name);
        return $this->_productTypesByName[$name] ?? false;
    }

    /**
     * @param int|string $id
     * @return string|false
     */
    public function getProductTypeName($id)
    {
        if (!is_numeric($id)) {
            return $id;
        }

        $this->loadProductTypes();

        return $this->_productTypesById[$id] ?? false;
    }

    /**
     * @param Mage_Eav_Model_Entity_Attribute_Source_Interface $source
     * @param string $value
     * @return string|null
     */
    public function getSourceOptionId($source, $value)
    {
        foreach ($source->getAllOptions() as $option) {
            if (strcasecmp($option['label'], $value) == 0 || $option['value'] == $value) {
                return $option['value'];
            }
        }
        return null;
    }

    /**
     * Load Product attributes
     *
     * @return list<string>
     */
    public function getProductAttributes(): array
    {
        $this->_productAttributes ??= array_keys($this->getAttributesUsedInProductListing());
        return $this->_productAttributes;
    }

    /**
     * Retrieve Product Collection Attributes from XML config file
     * Used only for install/upgrade
     *
     * @return list<string>
     */
    public function getProductCollectionAttributes(): array
    {
        $attributes = Mage::getConfig()
            ->getNode(self::XML_PATH_PRODUCT_COLLECTION_ATTRIBUTES)
            ->asArray();
        return array_keys($attributes);
    }

    /**
     * Retrieve resource model
     *
     * @return Mage_Catalog_Model_Resource_Config
     */
    protected function _getResource()
    {
        return Mage::getResourceModel('catalog/config');
    }

    /**
     * Retrieve Attributes used in product listing
     *
     * @return array<string, Mage_Eav_Model_Entity_Attribute_Abstract>
     */
    public function getAttributesUsedInProductListing(): array
    {
        if (is_null($this->_usedInProductListing)) {
            $allAttributes = Mage::getSingleton('eav/config')
                ->getAttributes(Mage_Catalog_Model_Product::ENTITY);
            $this->_usedInProductListing = [];
            foreach ($allAttributes as $attribute) {
                if ($attribute->getData('used_in_product_listing')) {
                    $this->_usedInProductListing[$attribute->getAttributeCode()] = $attribute;
                }
            }
        }
        return $this->_usedInProductListing;
    }

    /**
     * Retrieve Attributes array used for sort by
     *
     * @return array<string, Mage_Eav_Model_Entity_Attribute_Abstract>
     */
    public function getAttributesUsedForSortBy(): array
    {
        if (is_null($this->_usedForSortBy)) {
            $allAttributes = Mage::getSingleton('eav/config')
                ->getAttributes(Mage_Catalog_Model_Product::ENTITY);
            $this->_usedForSortBy = [];
            foreach ($allAttributes as $attribute) {
                if ($attribute->getData('used_for_sort_by')) {
                    $this->_usedForSortBy[$attribute->getAttributeCode()] = $attribute;
                }
            }
        }
        return $this->_usedForSortBy;
    }

    /**
     * Retrieve Attributes Used for Sort by as array
     * key = code, value = name
     *
     * @return array<string, ?string> the labels, by attribute code
     */
    public function getAttributeUsedForSortByArray(): array
    {
        $options = [
            'position'  => Mage::helper('catalog')->__('Position'),
        ];
        foreach ($this->getAttributesUsedForSortBy() as $attribute) {
            /** @var Mage_Eav_Model_Entity_Attribute_Abstract $attribute */
            $options[$attribute->getAttributeCode()] = $attribute->getStoreLabel();
        }

        return $options + $this->getAutomaticSortOptions();
    }

    /**
     * Retrieve the sorts that the store computes, with the code as key and the label as value.
     * The Most Viewed sort needs the Mage_Reports module, and the store must record the views of products.
     *
     * @return array<string, string>
     */
    public function getAutomaticSortOptions(): array
    {
        $helper = Mage::helper('catalog');
        $options = [
            self::SORT_NEWEST => $helper->__('Newest'),
            self::SORT_BESTSELLERS => $helper->__('Bestsellers'),
        ];
        if ($helper->isModuleEnabled('Mage_Reports') && Mage::helper('reports')->isReportsEnabled() && Mage::helper('reports')->isRecentlyViewedEnabled()) {
            $options[self::SORT_MOST_VIEWED] = $helper->__('Most Viewed');
        }
        return $options;
    }

    /**
     * Retrieve the number of days that the Bestsellers and Most Viewed sorts count.
     */
    public function getSortDays(): int
    {
        return max(1, Mage::getStoreConfigAsInt(self::XML_PATH_SORT_DAYS));
    }

    /**
     * Retrieve the start of the window that the Bestsellers and Most Viewed sorts count, in UTC ('Y-m-d H:i:s').
     */
    public function getSortWindowStart(): string
    {
        return (string) Mage::app()->getLocale()->formatDateForDb('-' . $this->getSortDays() . ' days');
    }

    /**
     * Retrieve Product List Default Sort By
     *
     * @param mixed $store
     * @return string
     */
    public function getProductListDefaultSortBy($store = null)
    {
        return Mage::getStoreConfig(self::XML_PATH_LIST_DEFAULT_SORT_BY, $store);
    }
}
