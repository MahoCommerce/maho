<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Wishlist
 */

declare(strict_types=1);

/**
 * Item option model
 *
 * @package    Mage_Wishlist
 *
 * @method Mage_Wishlist_Model_Resource_Item_Option_Collection getCollection()
 */
class Mage_Wishlist_Model_Item_Option extends Mage_Core_Model_Abstract implements Mage_Catalog_Model_Product_Configuration_Item_Option_Interface
{
    protected ?Mage_Wishlist_Model_Item $_item = null;
    protected ?Mage_Catalog_Model_Product $_product = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('wishlist/item_option');
    }

    /**
     * Checks that item option model has data changes
     *
     * @return bool
     */
    #[\Override]
    protected function _hasModelChanged(): ?bool
    {
        if (!$this->hasDataChanges()) {
            return false;
        }

        return $this->_getResource()->hasDataChanged($this);
    }

    /**
     * Set quote item
     */
    public function setItem(Mage_Wishlist_Model_Item $item): static
    {
        $this->_item = $item;
        if ($this->getWishlistItemId() != $item->getId()) {
            $this->setWishlistItemId($item->getId());
        }
        return $this;
    }

    /**
     * Get option item
     *
     * @return Mage_Wishlist_Model_Item
     */
    public function getItem(): ?\Mage_Wishlist_Model_Item
    {
        return $this->_item;
    }

    /**
     * Set option product
     *
     * @param   Mage_Catalog_Model_Product $product
     */
    public function setProduct(?Mage_Catalog_Model_Product $product): static
    {
        $this->_product = $product;
        if ($this->getProductId() != $product->getId()) {
            $this->setProductId($product->getId());
        }
        return $this;
    }

    /**
     * Get option product
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct(): ?\Mage_Catalog_Model_Product
    {
        return $this->_product;
    }

    /**
     * Get option value
     */
    #[\Override]
    public function getValue(): ?string
    {
        $value = $this->getData('value');
        return $value === null ? null : (string) $value;
    }

    /**
     * Initialize item identifier before save data
     */
    #[\Override]
    protected function _beforeSave(): static
    {
        if ($this->getItem()) {
            $this->setWishlistItemId($this->getItem()->getId());
        }
        return parent::_beforeSave();
    }

    /**
     * Clone option object
     */
    public function __clone()
    {
        $this->setId(null);
        $this->_item    = null;
    }

    public function getCode(): ?string
    {
        $value = $this->getData('code');
        return $value === null ? null : (string) $value;
    }

    public function getProductId(): ?int
    {
        $value = $this->getData('product_id');
        return $value === null ? null : (int) $value;
    }

    public function setProductId(?int $value): static
    {
        return $this->setData('product_id', $value);
    }

    #[\Override]
    public function setValue(?string $value): static
    {
        return $this->setData('value', $value);
    }

    public function getWishlistItemId(): ?int
    {
        $value = $this->getData('wishlist_item_id');
        return $value === null ? null : (int) $value;
    }

    public function setWishlistItemId(?int $value): static
    {
        return $this->setData('wishlist_item_id', $value);
    }

}
