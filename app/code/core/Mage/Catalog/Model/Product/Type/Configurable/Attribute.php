<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * @phpstan-import-type DbValue from \Maho\Db\Adapter\AdapterInterface
 * The price of one value of a configurable attribute, as the attribute collection loads it.
 * - product_super_attribute_id: the ID of the configurable attribute of the product
 * - value_index: the option ID of the value, as the child product holds it, so an int or a numeric string
 * - pricing_value: the price change of the value, null when the value has no price
 * - is_percent: 1 when pricing_value is a percent of the product price
 * - use_default_value: true when the price comes from the global scope
 * - order: the position of the value in the option list of the attribute
 * - value_id: the ID of the price row, only when the value has a price
 * @phpstan-type PriceRow array{product_super_attribute_id: int, value_index: int|string, label: string, default_label: string, store_label: string, is_percent: DbValue, pricing_value: DbValue, use_default_value: bool, order: int, value_id?: DbValue}
 * The price of one value of a configurable attribute, as the admin product form sends it.
 * - value_index: the option ID of the value, as a string of the request
 * - pricing_value: the price change of the value
 * - is_percent: 1 when pricing_value is a percent of the product price
 * - use_default_value: true when the save keeps the global price for the website
 * @phpstan-type ValueRow array{value_index?: int|string, pricing_value?: string|int|float|null, is_percent?: string|int|null, use_default_value?: bool, ...<string, string|int|float|bool|null>}
 *
 * @method Mage_Catalog_Model_Resource_Product_Type_Configurable_Attribute _getResource()
 * @method Mage_Catalog_Model_Resource_Product_Type_Configurable_Attribute getResource()
 * @method Mage_Catalog_Model_Resource_Product_Type_Configurable_Attribute_Collection getCollection()
 */
class Mage_Catalog_Model_Product_Type_Configurable_Attribute extends Mage_Core_Model_Abstract
{
    #[\Override]
    protected function _construct(): void
    {
        $this->_init('catalog/product_type_configurable_attribute');
    }

    /**
     * Add price data to attribute
     *
     * @param PriceRow $priceData
     */
    public function addPrice(array $priceData): static
    {
        $data = $this->getPrices();
        $data ??= [];
        $data[] = $priceData;
        $this->setPrices($data);
        return $this;
    }

    /**
     * Retrieve attribute label
     *
     * @return string
     */
    public function getLabel(): ?string
    {
        if ($this->getData('use_default') && $this->getProductAttribute()) {
            return $this->getProductAttribute()->getStoreLabel();
        }
        if (is_null($this->getData('label')) && $this->getProductAttribute()) {
            $this->setData('label', $this->getProductAttribute()->getStoreLabel());
        }

        return $this->getData('label');
    }

    /**
     * After save process
     *
     * @return $this
     */
    #[\Override]
    protected function _afterSave(): static
    {
        parent::_afterSave();
        $this->_getResource()->saveLabel($this);
        $this->_getResource()->savePrices($this);
        return $this;
    }

    public function getAttributeCode(): ?string
    {
        $value = $this->getData('attribute_code');
        return $value === null ? null : (string) $value;
    }

    public function getAttributeId(): ?int
    {
        $value = $this->getData('attribute_id');
        return $value === null ? null : (int) $value;
    }

    public function setAttributeId(?int $value): static
    {
        return $this->setData('attribute_id', $value);
    }

    public function setLabel(?string $value): static
    {
        return $this->setData('label', $value);
    }

    public function getPosition(): ?int
    {
        $value = $this->getData('position');
        return $value === null ? null : (int) $value;
    }

    public function setPosition(?int $value): static
    {
        return $this->setData('position', $value);
    }

    /**
     * @return list<PriceRow>|null
     */
    public function getPrices(): ?array
    {
        return $this->getData('prices');
    }

    /**
     * @param list<PriceRow>|null $value
     */
    public function setPrices(?array $value): static
    {
        return $this->setData('prices', $value);
    }

    public function getProductAttribute(): ?Mage_Eav_Model_Entity_Attribute_Abstract
    {
        return $this->getData('product_attribute');
    }

    public function setProductAttribute(?Mage_Eav_Model_Entity_Attribute_Abstract $value): static
    {
        return $this->setData('product_attribute', $value);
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

    public function getStoreId(): ?int
    {
        $value = $this->getData('store_id');
        return $value === null ? null : (int) $value;
    }

    public function setStoreId(?int $value): static
    {
        return $this->setData('store_id', $value);
    }

    public function getUseDefault(): ?int
    {
        $value = $this->getData('use_default');
        return $value === null ? null : (int) $value;
    }

    public function setUseDefault(?int $value): static
    {
        return $this->setData('use_default', $value);
    }

    /**
     * The price of each value of the attribute, as the admin product form sends them
     *
     * @return list<ValueRow>|null
     */
    public function getValues(): ?array
    {
        return $this->getData('values');
    }

}
