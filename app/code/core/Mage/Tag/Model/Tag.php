<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tag
 */

declare(strict_types=1);

/**
 * @method Mage_Tag_Model_Resource_Tag _getResource()
 * @method Mage_Tag_Model_Resource_Tag getResource()
 * @method Mage_Tag_Model_Resource_Tag_Collection getCollection()
 * @method Mage_Tag_Model_Resource_Tag_Collection getResourceCollection()
 *
 * @method bool hasBasePopularity()
 * @method bool hasStoreId()
 */
class Mage_Tag_Model_Tag extends Mage_Core_Model_Abstract
{
    public const int STATUS_DISABLED = -1;
    public const int STATUS_PENDING = 0;
    public const int STATUS_APPROVED = 1;

    // statuses for tag relation add
    public const string ADD_STATUS_SUCCESS = 'success';
    public const string ADD_STATUS_NEW = 'new';
    public const string ADD_STATUS_EXIST = 'exist';
    public const string ADD_STATUS_REJECTED = 'rejected';

    /**
     * Entity code.
     * Can be used as part of method name for entity processing
     */
    public const string ENTITY = 'tag';

    /**
     * Event prefix for observer
     *
     * @var string
     */
    #[\Override]
    protected $_eventPrefix = 'tag';

    /**
     * This flag means should we or not add base popularity on tag load
     *
     * @var bool
     */
    protected $_addBasePopularity = false;

    #[\Override]
    protected function _construct()
    {
        $this->_init('tag/tag');
    }

    /**
     * Init indexing process after tag data commit
     *
     * @return $this
     */
    #[\Override]
    public function afterCommitCallback(): static
    {
        parent::afterCommitCallback();
        Mage::getSingleton('index/indexer')->processEntityAction(
            $this,
            self::ENTITY,
            Mage_Index_Model_Event::TYPE_SAVE,
        );
        return $this;
    }

    /**
     * Setter for addBasePopularity flag
     *
     * @param bool $flag
     * @return $this
     */
    public function setAddBasePopularity($flag = true): static
    {
        $this->_addBasePopularity = $flag;
        return $this;
    }

    /**
     * Getter for addBasePopularity flag
     *
     * @return bool
     */
    public function getAddBasePopularity()
    {
        return $this->_addBasePopularity;
    }

    /**
     * Product event tags collection getter
     */
    protected function _getProductEventTagsCollection(\Maho\Event\Observer $observer): \Mage_Tag_Model_Resource_Tag_Collection
    {
        return $this->getResourceCollection()
            ->joinRel()
            ->addProductFilter($observer->getEvent()->getProduct()->getId())
            ->addTagGroup()
            ->load();
    }

    /**
     * @return int
     */
    public function getPopularity()
    {
        return $this->_getData('popularity');
    }

    /**
     * @return string
     */
    public function getName()
    {
        return $this->_getData('name');
    }

    /**
     * @return int
     */
    public function getTagId()
    {
        return $this->_getData('tag_id');
    }

    /**
     * @return int
     */
    public function getRatio()
    {
        return $this->_getData('ratio');
    }

    /**
     * @param int $ratio
     * @return $this
     */
    public function setRatio($ratio): static
    {
        $this->setData('ratio', $ratio);
        return $this;
    }

    /**
     * @param string $name
     * @return $this
     */
    public function loadByName($name): static
    {
        $this->_getResource()->loadByName($this, $name);
        return $this;
    }

    /**
     * @return $this
     */
    public function aggregate(): static
    {
        $this->_getResource()->aggregate($this);
        return $this;
    }

    /**
     * @param \Maho\Event\Observer $observer
     * @return $this
     */
    #[Maho\Config\Observer('catalog_controller_product_save_visibility_changed', area: 'adminhtml')]
    #[Maho\Config\Observer('catalog_controller_product_delete', area: 'adminhtml')]
    public function productEventAggregate($observer): static
    {
        $this->_getProductEventTagsCollection($observer)->walk('aggregate');
        return $this;
    }

    /**
     * Product delete event action
     *
     * @param \Maho\Event\Observer $observer
     * @return $this
     */
    #[Maho\Config\Observer('catalog_product_delete_before', area: 'adminhtml')]
    public function productDeleteEventAction($observer): static
    {
        $this->_getResource()->decrementProducts($this->_getProductEventTagsCollection($observer)->getAllIds());
        return $this;
    }

    /**
     * getter for self::STATUS_APPROVED
     */
    public function getApprovedStatus(): int
    {
        return self::STATUS_APPROVED;
    }

    /**
     * getter for self::STATUS_PENDING
     */
    public function getPendingStatus(): int
    {
        return self::STATUS_PENDING;
    }

    /**
     * getter for self::STATUS_DISABLED
     */
    public function getDisabledStatus(): int
    {
        return self::STATUS_DISABLED;
    }

    /**
     * @return Mage_Tag_Model_Resource_Product_Collection
     */
    public function getEntityCollection()
    {
        return Mage::getResourceModel('tag/product_collection');
    }

    /**
     * @return Mage_Tag_Model_Resource_Customer_Collection
     */
    public function getCustomerCollection()
    {
        return Mage::getResourceModel('tag/customer_collection');
    }

    /**
     * @return string
     */
    public function getTaggedProductsUrl()
    {
        return Mage::getUrl('tag/product/list', ['tagId' => $this->getTagId()]);
    }

    /**
     * @return string
     */
    public function getViewTagUrl()
    {
        return Mage::getUrl('tag/customer/view', ['tagId' => $this->getTagId()]);
    }

    /**
     * @return string
     */
    public function getEditTagUrl()
    {
        return Mage::getUrl('tag/customer/edit', ['tagId' => $this->getTagId()]);
    }

    /**
     * @return string
     */
    public function getRemoveTagUrl()
    {
        return Mage::getUrl('tag/customer/remove', ['tagId' => $this->getTagId()]);
    }

    /**
     * @return Mage_Tag_Model_Resource_Popular_Collection
     */
    public function getPopularCollection()
    {
        return Mage::getResourceModel('tag/popular_collection');
    }

    /**
     * Retrieves array of related product IDs
     *
     * @return list<int>
     */
    public function getRelatedProductIds(): array
    {
        return Mage::getModel('tag/tag_relation')
            ->setTagId($this->getTagId())
            ->setStoreId($this->getStoreId())
            ->setStatusFilter($this->getStatusFilter())
            ->setCustomerId(null)
            ->getProductIds();
    }

    /**
     * Checks is available current tag in specified store
     */
    public function isAvailableInStore(?int $storeId = null): bool
    {
        $storeId ??= Mage::app()->getStore()->getId();
        return in_array($storeId, $this->getVisibleInStoreIds(), true);
    }

    /**
     * @return $this
     * @throws Mage_Core_Exception
     */
    #[\Override]
    protected function _beforeDelete()
    {
        $this->_protectFromNonAdmin();
        return parent::_beforeDelete();
    }

    /**
     * Save tag relation with product, customer and store
     *
     * @param int $productId
     * @param int $customerId
     * @param int $storeId
     * @return string - relation add status
     */
    public function saveRelation($productId, $customerId, $storeId): string
    {
        /** @var Mage_Tag_Model_Tag_Relation $relationModel */
        $relationModel = Mage::getModel('tag/tag_relation');
        $relationModel->setTagId($this->getId())
            ->setStoreId($storeId)
            ->setProductId($productId)
            ->setCustomerId($customerId)
            ->setActive()
            ->setCreatedAt(Mage::app()->getLocale()->formatDateForDb('now'));

        $result = '';
        $relationModelSaveNeed = false;
        switch ($this->getStatus()) {
            case $this->getApprovedStatus():
                if ($this->_checkLinkBetweenTagProduct($relationModel)) {
                    $relation = $this->_getLinkBetweenTagCustomerProduct($relationModel);
                    if ($relation->getId()) {
                        if (!$relation->getActive()) {
                            // activate relation if it was inactive
                            $relationModel->setId($relation->getId());
                            $relationModelSaveNeed = true;
                        }
                    } else {
                        $relationModelSaveNeed = true;
                    }
                    $result = self::ADD_STATUS_EXIST;
                } else {
                    $relationModelSaveNeed = true;
                    $result = self::ADD_STATUS_SUCCESS;
                }
                break;
            case $this->getPendingStatus():
                $relation = $this->_getLinkBetweenTagCustomerProduct($relationModel);
                if ($relation->getId()) {
                    if (!$relation->getActive()) {
                        $relationModel->setId($relation->getId());
                        $relationModelSaveNeed = true;
                    }
                } else {
                    $relationModelSaveNeed = true;
                }
                $result = self::ADD_STATUS_NEW;
                break;
            case $this->getDisabledStatus():
                if ($this->_checkLinkBetweenTagCustomerProduct($relationModel)) {
                    $result = self::ADD_STATUS_REJECTED;
                } else {
                    $this->setStatus($this->getPendingStatus())->save();
                    $relationModelSaveNeed = true;
                    $result = self::ADD_STATUS_NEW;
                }
                break;
        }
        if ($relationModelSaveNeed) {
            $relationModel->save();
        }

        return $result;
    }

    /**
     * Check whether product is already marked in store with tag
     *
     * @param Mage_Tag_Model_Tag_Relation $relationModel
     * @return bool
     */
    protected function _checkLinkBetweenTagProduct($relationModel)
    {
        $customerId = $relationModel->getCustomerId();
        $relationModel->setCustomerId(null);
        $result = in_array($relationModel->getProductId(), $relationModel->getProductIds());
        $relationModel->setCustomerId($customerId);
        return $result;
    }

    /**
     * Check whether product is already marked in store with tag by customer
     *
     * @param Mage_Tag_Model_Tag_Relation $relationModel
     */
    protected function _checkLinkBetweenTagCustomerProduct($relationModel): bool
    {
        return (count($this->_getLinkBetweenTagCustomerProduct($relationModel)->getProductIds()) > 0);
    }

    /**
     * Get relation model for product marked in store with tag by customer
     *
     * @param Mage_Tag_Model_Tag_Relation $relationModel
     * @return Mage_Tag_Model_Tag_Relation
     */
    protected function _getLinkBetweenTagCustomerProduct($relationModel)
    {
        return Mage::getModel('tag/tag_relation')->loadByTagCustomer(
            $relationModel->getProductId(),
            $this->getId(),
            $relationModel->getCustomerId(),
            $relationModel->getStoreId(),
        );
    }

    /**
     * Processing object after save data
     *
     * @return $this
     */
    #[\Override]
    protected function _afterSave()
    {
        if ($this->hasData('tag_assigned_products')) {
            $tagRelationModel = Mage::getModel('tag/tag_relation');
            $tagRelationModel->addRelations($this, $this->getData('tag_assigned_products'));
        }

        return parent::_afterSave();
    }

    public function getBasePopularity(): ?int
    {
        $value = $this->getData('base_popularity');
        return $value === null ? null : (int) $value;
    }

    public function setBasePopularity(?int $value): static
    {
        return $this->setData('base_popularity', $value);
    }

    public function getFirstCustomerId(): ?int
    {
        $value = $this->getData('first_customer_id');
        return $value === null ? null : (int) $value;
    }

    public function setFirstCustomerId(?int $value): static
    {
        return $this->setData('first_customer_id', $value);
    }

    public function getFirstStoreId(): ?int
    {
        $value = $this->getData('first_store_id');
        return $value === null ? null : (int) $value;
    }

    public function setFirstStoreId(?int $value): static
    {
        return $this->setData('first_store_id', $value);
    }

    public function setName(?string $value): static
    {
        return $this->setData('name', $value);
    }

    public function getStatus(): ?int
    {
        $value = $this->getData('status');
        return $value === null ? null : (int) $value;
    }

    public function setStatus(?int $value): static
    {
        return $this->setData('status', $value);
    }

    public function getStatusFilter(): ?int
    {
        $value = $this->getData('status_filter');
        return $value === null ? null : (int) $value;
    }

    public function setStatusFilter(?int $value): static
    {
        return $this->setData('status_filter', $value);
    }

    public function getStore(): ?int
    {
        $value = $this->getData('store');
        return $value === null ? null : (int) $value;
    }

    public function setStore(?int $value): static
    {
        return $this->setData('store', $value);
    }

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    /**
     * @return list<int>
     */
    public function getVisibleInStoreIds(): array
    {
        return $this->getData('visible_in_store_ids') ?? [];
    }

    /**
     * @param list<int>|null $value
     */
    public function setVisibleInStoreIds(?array $value): static
    {
        return $this->setData('visible_in_store_ids', $value);
    }

}
