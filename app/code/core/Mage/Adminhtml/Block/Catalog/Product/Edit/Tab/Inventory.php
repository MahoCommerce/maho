<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2025 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

declare(strict_types=1);

class Mage_Adminhtml_Block_Catalog_Product_Edit_Tab_Inventory extends Mage_Adminhtml_Block_Widget
{
    public function __construct()
    {
        parent::__construct();
        $this->setTemplate('catalog/product/tab/inventory.phtml');
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    public function getBackordersOption(): array
    {
        if ($this->isModuleEnabled('Mage_CatalogInventory', 'catalog')) {
            return Mage::getSingleton('cataloginventory/source_backorders')->toOptionArray();
        }

        return [];
    }

    /**
     * Retrieve stock option array
     *
     * @return list<array{value: int, label: string}>
     */
    public function getStockOption(): array
    {
        if ($this->isModuleEnabled('Mage_CatalogInventory', 'catalog')) {
            return Mage::getSingleton('cataloginventory/source_stock')->toOptionArray();
        }

        return [];
    }

    /**
     * Return current product instance
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct(): ?Mage_Catalog_Model_Product
    {
        return Mage::registry('product');
    }

    /**
     * Retrieve Catalog Inventory  Stock Item Model
     *
     * @return Mage_CatalogInventory_Model_Stock_Item
     */
    public function getStockItem(): ?Mage_CatalogInventory_Model_Stock_Item
    {
        return $this->getProduct()->getStockItem();
    }

    public function isConfigurable(): bool
    {
        return $this->getProduct()->isConfigurable();
    }

    public function getFieldValue(string $field): string|int|float|bool|null
    {
        if ($this->getStockItem()) {
            return $this->getStockItem()->getDataUsingMethod($field);
        }

        return Mage::getStoreConfig(Mage_CatalogInventory_Model_Stock_Item::XML_PATH_ITEM . $field);
    }

    public function getFieldValueAsFloat(string $field): float
    {
        return (float) $this->getFieldValue($field);
    }

    public function getConfigFieldValue(string $field): string|int|float|bool|null
    {
        if (!$this->getStockItem()) {
            return Mage::getStoreConfig(Mage_CatalogInventory_Model_Stock_Item::XML_PATH_ITEM . $field);
        }

        if ($this->getStockItem()->getData('use_config_' . $field) == 0) {
            return $this->getStockItem()->getData($field);
        }

        return Mage::getStoreConfig(Mage_CatalogInventory_Model_Stock_Item::XML_PATH_ITEM . $field);
    }

    public function getDefaultConfigValue(string $field): ?string
    {
        return Mage::getStoreConfig(Mage_CatalogInventory_Model_Stock_Item::XML_PATH_ITEM . $field);
    }

    /**
     * Is readonly stock
     *
     * @return bool
     */
    public function isReadonly(): ?bool
    {
        return $this->getProduct()->getInventoryReadonly();
    }

    public function isNew(): bool
    {
        if ($this->getProduct()->getId()) {
            return false;
        }
        return true;
    }

    public function getFieldSuffix(): string
    {
        return 'product';
    }

    /**
     * Check Whether product type can have fractional quantity or not
     */
    public function canUseQtyDecimals(): bool
    {
        return $this->getProduct()->getTypeInstance()->canUseQtyDecimals();
    }

    /**
     * Check if product type is virtual
     */
    public function isVirtual(): bool
    {
        return $this->getProduct()->getTypeInstance()->isVirtual();
    }
}
