<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogInventory
 */

class Mage_CatalogInventory_Helper_Data extends Mage_Core_Helper_Abstract
{
    public const string XML_PATH_SHOW_OUT_OF_STOCK    = 'cataloginventory/options/show_out_of_stock';
    public const string XML_PATH_ITEM_AUTO_RETURN     = 'cataloginventory/item_options/auto_return';
    /**
     * Path to configuration option 'Display product stock status'
     */
    public const string XML_PATH_DISPLAY_PRODUCT_STOCK_STATUS = 'cataloginventory/options/display_product_stock_status';
    public const string XML_PATH_STOCK_THRESHOLD_QTY = 'cataloginventory/options/stock_threshold_qty';

    /**
     * Error codes, that Catalog Inventory module can set to quote or quote items
     */
    public const int ERROR_QTY =               1;
    public const int ERROR_QTY_INCREMENTS =    2;

    #[\Override]
    protected $_moduleName = 'Mage_CatalogInventory';

    /**
     * All product types registry in scope of quantity availability
     *
     * @var array<string, bool>|null
     */
    protected static ?array $_isQtyTypeIds = null;

    /**
     * Check if quantity defined for specified product type
     *
     * @param string $productTypeId
     * @return bool
     */
    public function isQty($productTypeId)
    {
        $this->getIsQtyTypeIds();
        return self::$_isQtyTypeIds[$productTypeId] ?? false;
    }

    /**
     * Get all registered product type ids and if quantity is defined for them
     *
     * @return array<string, bool>
     */
    public function getIsQtyTypeIds(?bool $filter = null): array
    {
        if (self::$_isQtyTypeIds === null) {
            self::$_isQtyTypeIds = [];
            $productTypesXml = Mage::getConfig()->getNode('global/catalog/product/type');
            foreach ($productTypesXml->children() as $typeId => $configXml) {
                self::$_isQtyTypeIds[$typeId] = (bool) $configXml->is_qty;
            }
        }
        if ($filter === null) {
            return self::$_isQtyTypeIds;
        }
        $result = self::$_isQtyTypeIds;
        foreach ($result as $key => $value) {
            if ($value !== $filter) {
                unset($result[$key]);
            }
        }
        return $result;
    }

    /**
     * Retrieve inventory item options (used in config)
     *
     * @return list<string>
     */
    public function getConfigItemOptions(): array
    {
        return [
            'min_qty',
            'backorders',
            'min_sale_qty',
            'max_sale_qty',
            'notify_stock_qty',
            'manage_stock',
            'enable_qty_increments',
            'qty_increments',
            'is_decimal_divided',
        ];
    }

    /**
     * Display out of stock products option
     *
     * @return bool
     */
    public function isShowOutOfStock()
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_SHOW_OUT_OF_STOCK);
    }

    /**
     * Check if creditmemo items auto return option is enabled
     * @return bool
     */
    public function isAutoReturnEnabled()
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_ITEM_AUTO_RETURN);
    }

    /**
     * Get 'Display product stock status' option value
     * Shows if it is necessary to show product stock status ('in stock'/'out of stock')
     *
     * @return bool
     */
    public function isDisplayProductStockStatus()
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_DISPLAY_PRODUCT_STOCK_STATUS);
    }

    /**
     * Quantity of the stock item that the storefront shows, or null when the storefront hides it.
     * The storefront shows a quantity above 0 and at or below the "Only X Left" threshold.
     */
    public function getVisibleQty(Mage_CatalogInventory_Model_Stock_Item $stockItem): ?float
    {
        if (!$stockItem->getManageStock() || !$stockItem->getIsInStock()) {
            return null;
        }
        $qty = (float) $stockItem->getQty();
        return $qty > 0 && $qty <= Mage::getStoreConfigAsFloat(self::XML_PATH_STOCK_THRESHOLD_QTY) ? $qty : null;
    }

    /**
     * Whether the storefront shows the product as in stock in the website of the product store.
     * The Stock Status index decides, so a composite product with no child in stock is out of stock,
     * and so is a disabled product. Without an index row, such as in the admin store, the
     * Stock Availability of the product decides.
     */
    public function isInStock(
        Mage_Catalog_Model_Product $product,
        ?Mage_CatalogInventory_Model_Stock_Item $stockItem = null,
    ): bool {
        if (!$product->hasData('is_salable') && $product->getId() && $product->getStore()->getWebsiteId()) {
            Mage::getSingleton('cataloginventory/stock_status')->assignProduct($product);
        }
        $indexed = $product->getData('is_salable');
        if ($indexed !== null) {
            return (bool) $indexed;
        }

        $stockItem ??= $product->getStockItem()
            ?? Mage::getModel('cataloginventory/stock_item')->loadByProduct($product);
        return (bool) $stockItem->getIsInStock();
    }
}
