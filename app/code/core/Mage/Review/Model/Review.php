<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Review
 */

declare(strict_types=1);

/**
 * @method Mage_Review_Model_Resource_Review _getResource()
 * @method Mage_Review_Model_Resource_Review getResource()
 * @method Mage_Review_Model_Resource_Review_Collection getCollection()
 */
class Mage_Review_Model_Review extends Mage_Core_Model_Abstract
{
    /**
     * Event prefix for observer
     *
     * @var string
     */
    #[\Override]
    protected $_eventPrefix = 'review';

    /**
     * Review entity codes
     */
    public const string ENTITY_PRODUCT_CODE   = 'product';
    public const string ENTITY_CUSTOMER_CODE  = 'customer';
    public const string ENTITY_CATEGORY_CODE  = 'category';

    public const int STATUS_APPROVED       = 1;
    public const int STATUS_PENDING        = 2;
    public const int STATUS_NOT_APPROVED   = 3;

    /** The longest values that the columns of review_detail hold. */
    public const int MAX_TITLE_LENGTH = 255;
    public const int MAX_NICKNAME_LENGTH = 128;
    public const int MAX_DETAIL_LENGTH = 65535;

    #[\Override]
    protected function _construct()
    {
        $this->_init('review/review');
    }

    /**
     * @return Mage_Review_Model_Resource_Review_Product_Collection
     */
    public function getProductCollection()
    {
        return Mage::getResourceModel('review/review_product_collection');
    }

    /**
     * @return Mage_Review_Model_Resource_Review_Status_Collection
     */
    public function getStatusCollection()
    {
        return Mage::getResourceModel('review/review_status_collection');
    }

    /**
     * @param int $entityPkValue
     * @param bool $approvedOnly
     * @param int $storeId
     * @return string
     */
    public function getTotalReviews($entityPkValue, $approvedOnly = false, $storeId = 0)
    {
        return $this->getResource()->getTotalReviews($entityPkValue, $approvedOnly, $storeId);
    }

    /**
     * @return $this
     */
    public function aggregate()
    {
        $this->getResource()->aggregate($this);
        return $this;
    }

    /**
     * @param Mage_Catalog_Model_Product $product
     * @param int $storeId
     */
    public function getEntitySummary($product, $storeId = 0): void
    {
        $product->setRatingSummary($product->getReviewSummary($storeId));
    }

    /**
     * @return int
     */
    public function getPendingStatus()
    {
        return self::STATUS_PENDING;
    }

    /**
     * Refuse a new review, or a new title, detail or nickname, that validate() refuses. A stored review stays valid.
     *
     * @throws Mage_Core_Exception_Input
     */
    #[\Override]
    protected function _beforeSave()
    {
        if (!$this->getId() || array_any(['title', 'detail', 'nickname'], $this->dataHasChangedFor(...))) {
            Mage_Core_Exception_Input::assertValid($this->validate(), 'review');
        }
        return parent::_beforeSave();
    }

    /**
     * Return true, or the message of each invalid field by the name of the field.
     *
     * @return array<string, string>|true
     */
    public function validate()
    {
        $core = Mage::helper('core');
        $helper = Mage::helper('review');
        $errors = [];
        if (!$core->isValidNotBlank($this->getTitle())) {
            $errors['title'] = $helper->__('Review summary can\'t be empty');
        } elseif (mb_strlen((string) $this->getTitle()) > self::MAX_TITLE_LENGTH) {
            $errors['title'] = $helper->__('Review title cannot exceed %d characters', self::MAX_TITLE_LENGTH);
        }
        if (!$core->isValidNotBlank($this->getNickname())) {
            $errors['nickname'] = $helper->__('Nickname can\'t be empty');
        } elseif (mb_strlen((string) $this->getNickname()) > self::MAX_NICKNAME_LENGTH) {
            $errors['nickname'] = $helper->__('Nickname cannot exceed %d characters', self::MAX_NICKNAME_LENGTH);
        }
        if (!$core->isValidNotBlank($this->getDetail())) {
            $errors['detail'] = $helper->__('Review can\'t be empty');
        } elseif (strlen((string) $this->getDetail()) > self::MAX_DETAIL_LENGTH) {
            $errors['detail'] = $helper->__('Review detail is too long');
        }

        return $errors === [] ? true : $errors;
    }

    /**
     * Perform actions after object delete
     *
     * @return $this
     */
    #[\Override]
    protected function _afterDeleteCommit()
    {
        $this->getResource()->afterDeleteCommit($this);
        return parent::_afterDeleteCommit();
    }

    /**
     * Append review summary to product collection
     *
     * @param Mage_Catalog_Model_Resource_Product_Collection $collection
     * @return $this
     */
    public function appendSummary($collection)
    {
        $entityIds = [];
        foreach ($collection->getItems() as $item) {
            $entityIds[] = $item->getId();
        }

        if (!count($entityIds)) {
            return $this;
        }

        $summaryData = Mage::getResourceModel('review/review_summary_collection')
            ->addEntityFilter($entityIds)
            ->addStoreFilter(Mage::app()->getStore()->getId())
            ->load();

        /** @var Mage_Review_Model_Review_Summary $summary */
        foreach ($summaryData as $summary) {
            if (($item = $collection->getItemById($summary->getEntityPkValue()))) {
                $item->setRatingSummary($summary);
            }
        }

        foreach ($collection->getItems() as $item) {
            if (!$item->hasData('rating_summary')) {
                $item->setRatingSummary(Mage::getModel('review/review_summary'));
            }
        }

        return $this;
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
     * Check if current review approved or not
     *
     * @return bool
     */
    public function isApproved()
    {
        return $this->getStatusId() == self::STATUS_APPROVED;
    }

    /**
     * Check if current review available on passed store
     *
     * @param int|Mage_Core_Model_Store $store
     * @return bool
     */
    public function isAvailableOnStore($store = null)
    {
        $store = Mage::app()->getStore($store);
        if ($store) {
            return in_array($store->getId(), (array) $this->getStores());
        }

        return false;
    }

    /**
     * Get review entity type id by code
     *
     * @param string $entityCode
     * @return int|bool
     */
    public function getEntityIdByCode($entityCode)
    {
        return $this->getResource()->getEntityIdByCode($entityCode);
    }

    public function getCustomerId(): ?int
    {
        $value = $this->getData('customer_id');
        return $value === null ? null : (int) $value;
    }

    public function setCustomerId(?int $value): static
    {
        return $this->setData('customer_id', $value);
    }

    public function getDetail(): ?string
    {
        $value = $this->getData('detail');
        return $value === null ? null : (string) $value;
    }

    public function setEntityId(?int $value): static
    {
        return $this->setData('entity_id', $value);
    }

    public function getEntityPkValue(): ?int
    {
        $value = $this->getData('entity_pk_value');
        return $value === null ? null : (int) $value;
    }

    public function setEntityPkValue(?int $value): static
    {
        return $this->setData('entity_pk_value', $value);
    }

    public function getNickname(): ?string
    {
        $value = $this->getData('nickname');
        return $value === null ? null : (string) $value;
    }

    public function setRatingVotes(?Mage_Rating_Model_Resource_Rating_Option_Vote_Collection $value): static
    {
        return $this->setData('rating_votes', $value);
    }

    public function getReviewId(): ?int
    {
        $value = $this->getData('review_id');
        return $value === null ? null : (int) $value;
    }

    public function getStatusId(): ?int
    {
        $value = $this->getData('status_id');
        return $value === null ? null : (int) $value;
    }

    public function setStatusId(?int $value): static
    {
        return $this->setData('status_id', $value);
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
     * @return list<int>|null
     */
    public function getStores(): ?array
    {
        $value = $this->getData('stores');
        return $value === null ? null : array_values(array_map(intval(...), $value));
    }

    /**
     * @param list<int|string>|null $value
     */
    public function setStores(?array $value): static
    {
        return $this->setData('stores', $value);
    }

    public function getTitle(): ?string
    {
        $value = $this->getData('title');
        return $value === null ? null : (string) $value;
    }

    public function setTitle(?string $value): static
    {
        return $this->setData('title', $value);
    }

    public function setDetail(?string $value): static
    {
        return $this->setData('detail', $value);
    }

    public function setNickname(?string $value): static
    {
        return $this->setData('nickname', $value);
    }

}
