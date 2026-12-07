<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

/**
 * @method Mage_Sales_Model_Resource_Quote_Item_Option _getResource()
 * @method Mage_Sales_Model_Resource_Quote_Item_Option getResource()
 * @method Mage_Sales_Model_Resource_Quote_Item_Option_Collection getCollection()
 */
class Mage_Sales_Model_Quote_Item_Option extends Mage_Core_Model_Abstract implements Mage_Catalog_Model_Product_Configuration_Item_Option_Interface
{
    protected ?Mage_Sales_Model_Quote_Item $_item = null;
    protected ?Mage_Catalog_Model_Product $_product = null;

    #[\Override]
    protected function _construct(): void
    {
        $this->_init('sales/quote_item_option');
    }

    /**
     * Checks that item option model has data changes
     */
    #[\Override]
    protected function _hasModelChanged(): bool
    {
        if (!$this->hasDataChanges()) {
            return false;
        }

        return $this->_getResource()->hasDataChanged($this);
    }

    /**
     * Set quote item
     *
     * @return  $this
     */
    public function setItem(Mage_Sales_Model_Quote_Item $item): static
    {
        $this->_item = $item;
        if ($this->getItemId() != $item->getId()) {
            $this->setItemId($item->getId());
        }
        return $this;
    }

    /**
     * Get option item
     *
     * @return Mage_Sales_Model_Quote_Item
     */
    public function getItem(): ?\Mage_Sales_Model_Quote_Item
    {
        return $this->_item;
    }

    /**
     * Set option product
     *
     * @param   Mage_Catalog_Model_Product $product
     * @return  $this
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
            $this->setItemId($this->getItem()->getId());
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

    public function setBackorders(?float $value): static
    {
        return $this->setData('backorders', $value);
    }

    public function getCode(): ?string
    {
        $value = $this->getData('code');
        return $value === null ? null : (string) $value;
    }

    public function setCode(?string $value): static
    {
        return $this->setData('code', $value);
    }

    public function setHasError(?bool $value = true): static
    {
        return $this->setData('has_error', $value);
    }

    public function setHasQtyOptionUpdate(?bool $value = true): static
    {
        return $this->setData('has_qty_option_update', $value);
    }

    public function setIsQtyDecimal(?bool $value = true): static
    {
        return $this->setData('is_qty_decimal', $value);
    }

    public function getItemId(): ?int
    {
        $value = $this->getData('item_id');
        return $value === null ? null : (int) $value;
    }

    public function setItemId(?int $value): static
    {
        return $this->setData('item_id', $value);
    }

    public function setMessage(?string $value): static
    {
        return $this->setData('message', $value);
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

}
