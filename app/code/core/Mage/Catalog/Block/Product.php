<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

class Mage_Catalog_Block_Product extends Mage_Core_Block_Template
{
    /**
     * @var array<int, float> the final prices by product ID
     */
    protected array $_finalPrice = [];

    public function getProduct(): ?Mage_Catalog_Model_Product
    {
        $product = $this->getData('product');
        if (!$product instanceof Mage_Catalog_Model_Product && $product instanceof Maho\DataObject && $product->getProductId()) {
            $product = Mage::getModel('catalog/product')->load($product->getProductId());
            $this->setProduct($product);
        }
        return $product instanceof Mage_Catalog_Model_Product ? $product : null;
    }

    public function getPrice(): ?float
    {
        return $this->getProduct()->getPrice();
    }

    public function getFinalPrice(): ?float
    {
        $this->_finalPrice[$this->getProduct()->getId()] ??= $this->getProduct()->getFinalPrice();
        return $this->_finalPrice[$this->getProduct()->getId()];
    }

    public function getPriceHtml(Mage_Catalog_Model_Product $product): string
    {
        $this->setTemplate('catalog/product/price.phtml');
        $this->setProduct($product);
        return $this->toHtml();
    }
}
