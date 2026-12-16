<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * @deprecated since 26.7 Use Maho_ApiPlatform instead.
 */
abstract class Mage_Catalog_Model_Api2_Product_Category_Rest extends Mage_Catalog_Model_Api2_Product_Rest
{
    /**
     * Product category assign is not available
     */
    #[\Override]
    protected function _create(array $data)
    {
        $this->_critical(self::RESOURCE_METHOD_NOT_ALLOWED);
    }

    /**
     * Product category update is not available
     */
    #[\Override]
    protected function _update(array $data)
    {
        $this->_critical(self::RESOURCE_METHOD_NOT_ALLOWED);
    }

    /**
     * Retrieve product data
     *
     * @return array
     */
    #[\Override]
    protected function _retrieveCollection()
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
    protected function _delete()
    {
        $this->_critical(self::RESOURCE_METHOD_NOT_ALLOWED);
    }

    /**
     * Load category by id
     *
     * @param int $categoryId
     * @return Mage_Catalog_Model_Category
     */
    #[\Override]
    protected function _getCategoryById($categoryId)
    {
        /** @var Mage_Catalog_Model_Category $category */
        $category = Mage::getModel('catalog/category')->setStoreId(0)->load($categoryId);
        if (!$category->getId()) {
            $this->_critical('Category not found', Mage_Api2_Model_Server::HTTP_NOT_FOUND);
        }

        return $category;
    }

    /**
<<<<<<< HEAD
     * Get assigned categories ids
     *
     * @return array
=======
     * Return the IDs of the categories of the product that the storefront of the store view shows
     *
     * @return list<int>
>>>>>>> efbd565f (Fixed REST guests and customers reading products, categories and blog posts that the storefront does not show (#2153))
     */
    protected function _getCategoryIds()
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
