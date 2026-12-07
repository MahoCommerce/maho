<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tag
 */

declare(strict_types=1);

/**
 * @method Mage_Tag_Model_Resource_Tag_Relation _getResource()
 * @method Mage_Tag_Model_Resource_Tag_Relation getResource()
 * @method bool hasStoreId()
 */
class Mage_Tag_Model_Tag_Relation extends Mage_Core_Model_Abstract
{
    /**
     * Relation statuses
     */
    public const int STATUS_ACTIVE     = 1;
    public const int STATUS_NOT_ACTIVE = 0;

    /**
     * Entity code.
     * Can be used as part of method name for entity processing
     */
    public const string ENTITY = 'tag_relation';

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('tag/tag_relation');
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
     * Load relation by Product (optional), tag, customer and store
     *
     * @param int|array<int|string>|null $productId
     * @param int $tagId
     * @param int $customerId
     * @return $this
     */
    public function loadByTagCustomer(int|array|null $productId, int|string|null $tagId, ?int $customerId, ?int $storeId = null): static
    {
        $this->setProductId($productId);
        $this->setTagId($tagId);
        $this->setCustomerId($customerId);
        if (!is_null($storeId)) {
            $this->setStoreId($storeId);
        }
        $this->_getResource()->loadByTagCustomer($this);
        return $this;
    }

    /**
     * Retrieve Relation Product Ids
     *
     * @return list<int>
     */
    public function getProductIds(): array
    {
        $ids = $this->getData('product_ids');
        if (is_null($ids)) {
            $ids = $this->_getResource()->getProductIds($this);
            $this->setProductIds($ids);
        }
        return $ids;
    }

    /**
     * Retrieve list of related tag ids for products specified in current object
     *
     * @return list<int>
     */
    public function getRelatedTagIds(): array
    {
        if (is_null($this->getData('related_tag_ids'))) {
            $this->setRelatedTagIds($this->_getResource()->getRelatedTagIds($this));
        }
        return $this->getData('related_tag_ids');
    }

    /**
     * Deactivate tag relations (using current settings)
     *
     * @return $this
     */
    public function deactivate(): static
    {
        $this->_getResource()->deactivate((int) $this->getTagId(), (int) $this->getCustomerId());
        return $this;
    }

    /**
     * Add TAG to PRODUCT relations
     *
     * @param list<int> $productIds
     */
    public function addRelations(Mage_Tag_Model_Tag $model, array $productIds = []): static
    {
        $this->setAddedProductIds($productIds);
        $this->setTagId((int) $model->getTagId());
        $this->setCustomerId(null);
        $this->setStoreId($model->getStore());
        $this->_getResource()->addRelations($this);
        return $this;
    }

    public function getActive(): ?bool
    {
        $value = $this->getData('active');
        return $value === null ? null : (bool) $value;
    }

    public function setActive(?bool $value = true): static
    {
        return $this->setData('active', $value);
    }

    /**
     * @return list<int>|null
     */
    public function getAddedProductIds(): ?array
    {
        return $this->getData('added_product_ids');
    }

    /**
     * @param list<int>|null $value
     */
    public function setAddedProductIds(?array $value): static
    {
        return $this->setData('added_product_ids', $value);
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

    /**
     * @return array<int|string>|int|null
     */
    public function getProductId(): array|int|null
    {
        $value = $this->getData('product_id');
        return $value === null || is_array($value) ? $value : (int) $value;
    }

    /**
     * @param array<int|string>|int|null $value
     */
    public function setProductId(array|int|null $value): static
    {
        return $this->setData('product_id', $value);
    }

    /**
     * @param list<int>|null $value
     */
    public function setProductIds(?array $value): static
    {
        return $this->setData('product_ids', $value);
    }

    /**
     * @param list<int>|null $value
     */
    public function setRelatedTagIds(?array $value): static
    {
        return $this->setData('related_tag_ids', $value);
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

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    public function getTagId(): ?int
    {
        $value = $this->getData('tag_id');
        return $value === null ? null : (int) $value;
    }

    public function setTagId(?int $value): static
    {
        return $this->setData('tag_id', $value);
    }

}
