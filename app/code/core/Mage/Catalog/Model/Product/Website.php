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
 * @method Mage_Catalog_Model_Resource_Product_Website _getResource()
 * @method Mage_Catalog_Model_Resource_Product_Website getResource()
 */
class Mage_Catalog_Model_Product_Website extends Mage_Core_Model_Abstract
{
    /**
     * Initialize resource model
     */
    #[\Override]
    protected function _construct()
    {
        $this->_init('catalog/product_website');
    }

    /**
     * Removes products from websites
     *
     * @param list<int|string> $websiteIds
     * @param list<int|string> $productIds
     * @return $this
     */
    public function removeProducts(array $websiteIds, array $productIds): static
    {
        try {
            $this->_getResource()->removeProducts($websiteIds, $productIds);
        } catch (Exception) {
            Mage::throwException(
                Mage::helper('catalog')->__('An error occurred while removing products from websites.'),
            );
        }
        return $this;
    }

    /**
     * Add products to websites
     *
     * @param list<int|string> $websiteIds
     * @param list<int|string> $productIds
     * @return $this
     */
    public function addProducts(array $websiteIds, array $productIds): static
    {
        try {
            $this->_getResource()->addProducts($websiteIds, $productIds);
        } catch (Exception) {
            Mage::throwException(
                Mage::helper('catalog')->__('An error occurred while adding products to websites.'),
            );
        }
        return $this;
    }

    /**
     * Retrieve product websites
     * Return array with key as product ID and value array of websites
     *
     * @param int|string|array<int|string> $productIds
     * @return array<int, list<int>>
     */
    public function getWebsites(int|string|array $productIds): array
    {
        return $this->_getResource()->getWebsites($productIds);
    }

    public function getWebsiteId(): ?int
    {
        $value = $this->getData('website_id');
        return $value === null ? null : (int) $value;
    }

    public function setWebsiteId(?int $value): static
    {
        return $this->setData('website_id', $value);
    }

}
