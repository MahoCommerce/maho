<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
class Mage_Catalog_Model_Product_Attribute_Set_Api extends Mage_Api_Model_Resource_Abstract
{
    /**
     * Retrieve attribute set list
     *
     * @return array
     */
    public function items()
    {
        $entityType = Mage::getModel('catalog/product')->getResource()->getEntityType();
        $collection = Mage::getResourceModel('eav/entity_attribute_set_collection')
            ->setEntityTypeFilter($entityType->getId());

        $result = [];
        foreach ($collection as $attributeSet) {
            $result[] = [
                'set_id' => $attributeSet->getId(),
                'name'   => $attributeSet->getAttributeSetName(),
            ];
        }

        return $result;
    }

    /**
     * Create new attribute set based on another set
     *
     * @param string $attributeSetName
     * @param string $skeletonSetId
     * @return int
     */
    public function create($attributeSetName, $skeletonSetId)
    {
        $this->_initProductAttributeSet($skeletonSetId, 'invalid_skeleton_set_id');
        $entityTypeId = $this->_getProductEntityTypeId();
        /** @var Mage_Eav_Model_Entity_Attribute_Set $attributeSet */
        $attributeSet = Mage::getModel('eav/entity_attribute_set')
                ->setEntityTypeId($entityTypeId)
                ->setAttributeSetName($attributeSetName);
        try {
            // check if name is valid
            $attributeSet->validate();
            // copy parameters to new set from skeleton set
            $attributeSet->save();
            $attributeSet->initFromSkeleton($skeletonSetId)->save();
        } catch (Mage_Eav_Exception $e) {
            $this->_fault('invalid_data', $e->getMessage());
        } catch (Exception $e) {
            $this->_fault('create_attribute_set_error', $e->getMessage());
        }
        return (int) $attributeSet->getId();
    }

    /**
     * Remove attribute set
     *
     * @param string $attributeSetId
     * @param bool $forceProductsRemove
     * @return bool
     */
    public function remove($attributeSetId, $forceProductsRemove = false)
    {
        $attributeSet = $this->_initProductAttributeSet($attributeSetId);
        // if attribute set has related goods and $forceProductsRemove is not set throw exception
        if (!$forceProductsRemove) {
            /** @var Mage_Catalog_Model_Resource_Product_Collection $catalogProductsCollection */
            $catalogProductsCollection = Mage::getModel('catalog/product')->getCollection()
                    ->addFieldToFilter('attribute_set_id', (int) $attributeSet->getId());
            if (count($catalogProductsCollection)) {
                $this->_fault('attribute_set_has_related_products');
            }
        }
        try {
            $attributeSet->delete();
        } catch (Exception $e) {
            $this->_fault('remove_attribute_set_error', $e->getMessage());
        }
        return true;
    }

    /**
     * Add attribute to attribute set
     *
     * @param string $attributeId
     * @param string $attributeSetId
     * @param string|null $attributeGroupId
     * @param string $sortOrder
     * @return bool
     */
    public function attributeAdd($attributeId, $attributeSetId, $attributeGroupId = null, $sortOrder = '0')
    {
        $attribute = $this->_initProductAttribute($attributeId);
        $attributeSet = $this->_initProductAttributeSet($attributeSetId);
        if (!empty($attributeGroupId)) {
            $this->_initProductAttributeGroup($attributeGroupId, (int) $attributeSet->getId());
        } else {
            // define default attribute group id for current attribute set
            $attributeGroupId = $attributeSet->getDefaultGroupId();
        }
        $attribute->setAttributeSetId($attributeSet->getId())->loadEntityAttributeIdBySet();
        if ($attribute->getEntityAttributeId()) {
            $this->_fault('attribute_is_already_in_set');
        }
        try {
            $attribute->setEntityTypeId($attributeSet->getEntityTypeId())
                    ->setAttributeSetId($attributeSet->getId())
                    ->setAttributeGroupId($attributeGroupId)
                    ->setSortOrder($sortOrder)
                    ->save();
        } catch (Exception $e) {
            $this->_fault('add_attribute_error', $e->getMessage());
        }
        return true;
    }

    /**
     * Remove attribute from attribute set
     *
     * @param string $attributeId
     * @param string $attributeSetId
     * @return bool
     */
    public function attributeRemove($attributeId, $attributeSetId)
    {
        $attribute = $this->_initProductAttribute($attributeId);
        $attributeSet = $this->_initProductAttributeSet($attributeSetId);
        // check if attribute is in set
        $attribute->setAttributeSetId($attributeSet->getId())->loadEntityAttributeIdBySet();
        if (!$attribute->getEntityAttributeId()) {
            $this->_fault('attribute_is_not_in_set');
        }
        try {
            // delete record from eav_entity_attribute
            // using entity_attribute_id loaded by loadEntityAttributeIdBySet()
            $attribute->deleteEntity();
        } catch (Exception $e) {
            $this->_fault('remove_attribute_error', $e->getMessage());
        }

        return true;
    }

    /**
     * Create group within existing attribute set
     *
     * @param  string|int $attributeSetId
     * @param  string $groupName
     * @return int
     */
    public function groupAdd($attributeSetId, $groupName)
    {
        $attributeSet = $this->_initProductAttributeSet($attributeSetId);

        /** @var Mage_Eav_Model_Entity_Attribute_Group $group */
        $group = Mage::getModel('eav/entity_attribute_group');
        $group->setAttributeSetId($attributeSet->getId())
                ->setAttributeGroupName($this->_prepareGroupName($groupName));
        if ($group->itemExists()) {
            $this->_fault('group_already_exists');
        }
        try {
            $group->save();
        } catch (Exception $e) {
            $this->_fault('group_add_error', $e->getMessage());
        }
        return (int) $group->getId();
    }

    /**
     * Rename existing group
     *
     * @param string|int $groupId
     * @param string $groupName
     * @return bool
     */
    public function groupRename($groupId, $groupName)
    {
        $model = $this->_initProductAttributeGroup($groupId);
        $model->setAttributeGroupName($this->_prepareGroupName($groupName));
        try {
            $model->save();
        } catch (Exception $e) {
            $this->_fault('group_rename_error', $e->getMessage());
        }
        return true;
    }

    /**
     * Remove group from existing attribute set
     *
     * @param  string|int $attributeGroupId
     * @return bool
     */
    public function groupRemove($attributeGroupId)
    {
        $group = $this->_initProductAttributeGroup($attributeGroupId);
        if ($group->hasConfigurableAttributes()) {
            $this->_fault('group_has_configurable_attributes');
        }
        if ($group->hasSystemAttributes()) {
            $this->_fault('group_has_system_attributes');
        }
        try {
            $group->delete();
        } catch (Exception $e) {
            $this->_fault('group_remove_error', $e->getMessage());
        }
        return true;
    }

    /**
     * Return the product attribute set $attributeSetId. Fault with $fault when it does not exist or
     * belongs to another entity type.
     *
     * @throws Mage_Api_Exception
     */
    protected function _initProductAttributeSet(mixed $attributeSetId, string $fault = 'invalid_attribute_set_id'): Mage_Eav_Model_Entity_Attribute_Set
    {
        /** @var Mage_Eav_Model_Entity_Attribute_Set $attributeSet */
        $attributeSet = Mage::getModel('eav/entity_attribute_set');
        if (is_numeric($attributeSetId)) {
            $attributeSet->load((int) $attributeSetId);
        }
        if (!$attributeSet->getId() || (int) $attributeSet->getEntityTypeId() !== $this->_getProductEntityTypeId()) {
            $this->_fault($fault);
        }

        return $attributeSet;
    }

    /**
     * Return the group $attributeGroupId of a product attribute set. Fault when it does not exist,
     * or when $attributeSetId is given and the group belongs to another set.
     *
     * @throws Mage_Api_Exception
     */
    protected function _initProductAttributeGroup(mixed $attributeGroupId, ?int $attributeSetId = null): Mage_Catalog_Model_Product_Attribute_Group
    {
        /** @var Mage_Catalog_Model_Product_Attribute_Group $group */
        $group = Mage::getModel('catalog/product_attribute_group');
        if (is_numeric($attributeGroupId)) {
            $group->load((int) $attributeGroupId);
        }
        if (!$group->getId()
            || ($attributeSetId !== null && (int) $group->getAttributeSetId() !== $attributeSetId)
        ) {
            $this->_fault('invalid_attribute_group_id');
        }

        $this->_initProductAttributeSet($group->getAttributeSetId(), 'invalid_attribute_group_id');

        return $group;
    }

    /**
     * Return the product attribute $attributeId. Fault when it does not exist or belongs to another entity type.
     *
     * @throws Mage_Api_Exception
     */
    protected function _initProductAttribute(mixed $attributeId): Mage_Eav_Model_Entity_Attribute
    {
        /** @var Mage_Eav_Model_Entity_Attribute $attribute */
        $attribute = Mage::getModel('eav/entity_attribute');
        if (is_numeric($attributeId)) {
            $attribute->load((int) $attributeId);
        }
        if (!$attribute->getId() || (int) $attribute->getEntityTypeId() !== $this->_getProductEntityTypeId()) {
            $this->_fault('invalid_attribute_id');
        }

        return $attribute;
    }

    /**
     * Return $groupName without tags and quotes. A template that prints the name in an HTML attribute
     * without escaping then cannot end that attribute. Fault when the name is not a scalar or is empty.
     *
     * @throws Mage_Api_Exception
     */
    protected function _prepareGroupName(mixed $groupName): string
    {
        if (!is_scalar($groupName)) {
            $this->_fault('invalid_data');
        }

        $groupName = trim(str_replace(['"', "'", '`'], '', Mage::helper('catalog')->stripTags((string) $groupName)));
        if ($groupName === '') {
            $this->_fault('invalid_data');
        }

        return $groupName;
    }

    protected function _getProductEntityTypeId(): int
    {
        return (int) Mage::getModel('catalog/product')->getResource()->getTypeId();
    }
}
