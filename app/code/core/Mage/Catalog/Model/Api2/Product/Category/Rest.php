<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
abstract class Mage_Catalog_Model_Api2_Product_Category_Rest extends Mage_Catalog_Model_Api2_Product_Rest
{
    /**
     * Product category assign is not available
     */
    #[\Override]
    protected function _create(array $data): ?string
    {
        $this->_critical(self::RESOURCE_METHOD_NOT_ALLOWED);
        return null;
    }

    /**
     * Product category update is not available
     */
    #[\Override]
    protected function _update(array $data): void
    {
        $this->_critical(self::RESOURCE_METHOD_NOT_ALLOWED);
    }

    /**
     * Retrieve product data
     */
    #[\Override]
    protected function _retrieveCollection(): array
    {
        $return = [];

        foreach ($this->_getCategoryIds() as $categoryId) {
            $return[] = ['category_id' => $categoryId];
        }
        return $return;
    }

    /**
     * Only admin have permissions for product category unassign
     */
    #[\Override]
    protected function _delete(): ?bool
    {
        $this->_critical(self::RESOURCE_METHOD_NOT_ALLOWED);
        return null;
    }

    /**
     * Load category by id
     */
    #[\Override]
    protected function _getCategoryById(int $categoryId): Mage_Catalog_Model_Category
    {
        /** @var Mage_Catalog_Model_Category $category */
        $category = Mage::getModel('catalog/category')->setStoreId(0)->load($categoryId);
        if (!$category->getId()) {
            $this->_critical('Category not found', Mage_Api2_Model_Server::HTTP_NOT_FOUND);
        }

        return $category;
    }

    /**
     * Return the IDs of the categories of the product that the storefront of the store view shows
     *
     * @return list<int>
     */
    protected function _getCategoryIds(): array
    {
        $store = $this->_getStore();
        $rootIds = [(int) $store->getRootCategoryId()];
        $service = Mage::getService('catalog/category');
        $ids = [];
        foreach ($this->_getProduct()->getCategoryCollection()->setStoreId($store->getId())->addIsActiveFilter() as $category) {
            if ($service->isInTrees($category, $rootIds)) {
                $ids[] = (int) $category->getId();
            }
        }
        return $ids;
    }
}
