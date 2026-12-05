<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_ProductAlert
 */

abstract class Mage_ProductAlert_Block_Email_Abstract extends Mage_Core_Block_Template
{
    /**
     * Product collection array
     *
     * @var array<int, Mage_Catalog_Model_Product>
     */
    protected array $_products = [];

    /**
     * Current Store scope object
     *
     * @var Mage_Core_Model_Store|null
     */
    protected $_store;

    /**
     * Set Store scope
     *
     * @param int|string|Mage_Core_Model_Website|Mage_Core_Model_Store $store
     * @return Mage_ProductAlert_Block_Email_Abstract
     */
    public function setStore($store)
    {
        if ($store instanceof Mage_Core_Model_Website) {
            $store = $store->getDefaultStore();
        }
        if (!$store instanceof Mage_Core_Model_Store) {
            $store = Mage::app()->getStore($store);
        }

        $this->_store = $store;

        return $this;
    }

    /**
     * Retrieve current store object
     *
     * @return Mage_Core_Model_Store
     */
    public function getStore()
    {
        $this->_store ??= Mage::app()->getStore();
        return $this->_store;
    }

    /**
     * Convert price from default currency to current currency
     *
     * @param double $price
     * @param bool $format             Format price to currency format
     * @param bool $includeContainer   Enclose into <span class="price"><span>
     * @return double
     */
    public function formatPrice($price, $format = true, $includeContainer = true)
    {
        return $this->getStore()->convertPrice($price, $format, $includeContainer);
    }

    /**
     * Reset product collection
     */
    public function reset(): void
    {
        $this->_products = [];
    }

    /**
     * Add product to collection
     */
    public function addProduct(Mage_Catalog_Model_Product $product): void
    {
        $this->_products[$product->getId()] = $product;
    }

    /**
     * Retrieve product collection array
     *
     * @return array<int, Mage_Catalog_Model_Product>
     */
    public function getProducts(): array
    {
        return $this->_products;
    }

    /**
     * Get store url params
     *
     * @return array{_store: Mage_Core_Model_Store, _store_to_url: bool}
     */
    protected function _getUrlParams(): array
    {
        return [
            '_store'        => $this->getStore(),
            '_store_to_url' => true,
        ];
    }

    /**
     * Get filtered product short description to be inserted into mail
     *
     * @return string|null
     */
    public function _getFilteredProductShortDescription(Mage_Catalog_Model_Product $product)
    {
        $shortDescription = $product->getShortDescription();
        if ($shortDescription) {
            // No directive-safe filtering here: the alert templates echo this value straight out,
            // and it reaches the transactional email as the already-rendered {{var alertGrid}},
            // which \Maho\Filter\Template does not rescan. Nothing would ever resolve a preserved
            // directive, so it would reach the inbox verbatim and its quotes would break out of
            // the enclosing attribute. Strip the directives, then filter as plain HTML.
            $filter = Mage::getSingleton('core/input_filter_maliciousCode');
            $shortDescription = $filter->filter($filter::stripDirectives($shortDescription));
        }
        return $shortDescription;
    }
}
