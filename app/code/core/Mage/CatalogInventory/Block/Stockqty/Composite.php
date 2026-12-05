<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogInventory
 */

declare(strict_types=1);

abstract class Mage_CatalogInventory_Block_Stockqty_Composite extends Mage_CatalogInventory_Block_Stockqty_Default
{
    /**
     * Child products cache
     *
     * @var list<Mage_Catalog_Model_Product>|null
     */
    private ?array $_childProducts = null;

    /**
     * Retrieve child products
     *
     * @return list<Mage_Catalog_Model_Product>
     */
    abstract protected function _getChildProducts(): array;

    /**
     * Retrieve child products (using cache)
     *
     * @return list<Mage_Catalog_Model_Product>
     */
    public function getChildProducts(): array
    {
        $this->_childProducts ??= $this->_getChildProducts();
        return $this->_childProducts;
    }

    /**
     * Retrieve product stock qty
     *
     * @param Mage_Catalog_Model_Product $product
     * @return float
     */
    public function getProductStockQty($product)
    {
        return $product->getStockItem()->getStockQty();
    }

    /**
     * Retrieve id of details table placeholder in template
     *
     * @return string
     */
    public function getDetailsPlaceholderId()
    {
        return $this->getPlaceholderId() . '-details';
    }
}
