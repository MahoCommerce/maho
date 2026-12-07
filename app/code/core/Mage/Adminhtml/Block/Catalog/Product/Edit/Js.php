<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2022-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Adminhtml
 */

class Mage_Adminhtml_Block_Catalog_Product_Edit_Js extends Mage_Adminhtml_Block_Template
{
    /**
     * Get currently edited product
     *
     * @return Mage_Catalog_Model_Product
     */
    public function getProduct(): ?Mage_Catalog_Model_Product
    {
        return Mage::registry('current_product');
    }

    /**
     * Get store object of currently edited product
     *
     * @return Mage_Core_Model_Store
     */
    public function getStore(): ?Mage_Core_Model_Store
    {
        $product = $this->getProduct();
        if ($product) {
            return Mage::app()->getStore($product->getStoreId());
        }
        return Mage::app()->getStore();
    }
}
