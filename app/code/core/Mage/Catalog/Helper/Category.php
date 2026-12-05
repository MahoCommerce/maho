<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

class Mage_Catalog_Helper_Category extends Mage_Core_Helper_Abstract
{
    public const string XML_PATH_CATEGORY_URL_SUFFIX          = 'catalog/seo/category_url_suffix';
    public const string XML_PATH_USE_CATEGORY_CANONICAL_TAG   = 'catalog/seo/category_canonical_tag';
    public const string XML_PATH_CATEGORY_ROOT_ID             = 'catalog/category/root_id';
    public const string XML_PATH_LN_NOINDEX_FILTERED          = 'catalog/seo/layered_navigation_noindex_filtered';
    public const string XML_PATH_LN_NOINDEX_PAGINATED         = 'catalog/seo/layered_navigation_noindex_paginated';
    public const string XML_PATH_LN_NOFOLLOW_FILTER_LINKS     = 'catalog/seo/layered_navigation_nofollow_filter_links';
    public const string REGISTRY_LN_LANDING_PAGE              = 'layered_navigation_landing_page';

    #[\Override]
    protected $_moduleName = 'Mage_Catalog';

    /**
     * Store categories cache
     *
     * @var array<string, Mage_Catalog_Model_Resource_Category_Collection|\Maho\Data\Tree\Node\Collection> the store categories, by cache key
     */
    protected array $_storeCategories = [];

    /**
     * Cache for category rewrite suffix
     *
     * @var array<int, string> the URL suffixes, by store ID
     */
    protected array $_categoryUrlSuffix = [];

    /**
     * Retrieve current store categories
     *
     * @return ($asCollection is true ? \Maho\Data\Collection : \Maho\Data\Tree\Node\Collection)
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getStoreCategories(bool|string $sorted = false, bool $asCollection = false, bool $toLoad = true): \Maho\Data\Collection|\Maho\Data\Tree\Node\Collection
    {
        $parent     = Mage::app()->getStore()->getRootCategoryId();
        $cacheKey   = sprintf('%d-%d-%d-%d', $parent, (int) $sorted, (int) $asCollection, (int) $toLoad);
        if (isset($this->_storeCategories[$cacheKey])) {
            return $this->_storeCategories[$cacheKey];
        }

        /**
         * Check if parent node of the store still exists
         */
        $category = Mage::getModel('catalog/category');
        /** @var Mage_Catalog_Model_Category $category */
        if (!$category->checkId($parent)) {
            if ($asCollection) {
                return new \Maho\Data\Collection();
            }
            return new \Maho\Data\Tree\Node\Collection(new \Maho\Data\Tree());
        }

        $recursionLevel  = max(0, (int) Mage::app()->getStore()->getConfig('catalog/navigation/max_depth'));
        $storeCategories = $category->getCategories($parent, $recursionLevel, $sorted, $asCollection, $toLoad);

        $this->_storeCategories[$cacheKey] = $storeCategories;
        return $storeCategories;
    }

    /**
     * Retrieve category url
     */
    public function getCategoryUrl(\Maho\DataObject $category): string
    {
        if ($category instanceof Mage_Catalog_Model_Category) {
            return $category->getUrl();
        }
        return Mage::getModel('catalog/category')
            ->setData($category->getData())
            ->getUrl();
    }

    /**
     * Check if a category can be shown
     *
     * @param  Mage_Catalog_Model_Category|int $category
     * @return bool
     */
    public function canShow($category)
    {
        if (is_int($category)) {
            $category = Mage::getModel('catalog/category')->load($category);
        }

        // The root category of the store has no page
        $store = Mage::app()->getStore();
        if ((int) $category->getId() === (int) $store->getRootCategoryId()) {
            return false;
        }

        /** @var Mage_Catalog_Service_Category $service */
        $service = Mage::getService('catalog/category');
        return $service->isVisibleInStore($category, (int) $store->getId());
    }

    /**
     * Retrieve category rewrite sufix for store
     *
     * @param int $storeId
     * @return string
     */
    public function getCategoryUrlSuffix($storeId = null)
    {
        $storeId ??= Mage::app()->getStore()->getId();

        $this->_categoryUrlSuffix[$storeId] ??= (string) Mage::getStoreConfig(self::XML_PATH_CATEGORY_URL_SUFFIX, $storeId);
        return $this->_categoryUrlSuffix[$storeId];
    }

    /**
     * Retrieve clear url for category as parent
     *
     * @param string $urlPath
     * @param bool $slash
     * @param int $storeId
     *
     * @return string
     */
    public function getCategoryUrlPath($urlPath, $slash = false, $storeId = null)
    {
        if (!$this->getCategoryUrlSuffix($storeId)) {
            return $urlPath;
        }

        if ($slash) {
            $regexp     = '#(' . preg_quote($this->getCategoryUrlSuffix($storeId), '#') . ')/$#i';
            $replace    = '/';
        } else {
            $regexp     = '#(' . preg_quote($this->getCategoryUrlSuffix($storeId), '#') . ')$#i';
            $replace    = '';
        }

        return preg_replace($regexp, $replace, (string) $urlPath);
    }

    /**
     * Check if <link rel="canonical"> can be used for category
     *
     * @param null|string|bool|int|Mage_Core_Model_Store $store
     * @return bool
     */
    public function canUseCanonicalTag($store = null)
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_USE_CATEGORY_CANONICAL_TAG, $store);
    }

    /**
     * Check if filtered layered-navigation pages should be marked NOINDEX,FOLLOW
     *
     * @param null|string|bool|int|Mage_Core_Model_Store $store
     */
    public function canUseNoindexForFilteredPages($store = null): bool
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_LN_NOINDEX_FILTERED, $store);
    }

    /**
     * Check if paginated category pages (p > 1) should be marked NOINDEX,FOLLOW
     *
     * @param null|string|bool|int|Mage_Core_Model_Store $store
     */
    public function canUseNoindexForPaginatedPages($store = null): bool
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_LN_NOINDEX_PAGINATED, $store);
    }

    /**
     * Check if layered-navigation filter links should carry rel="nofollow"
     *
     * @param null|string|bool|int|Mage_Core_Model_Store $store
     */
    public function canUseNofollowForFilterLinks($store = null): bool
    {
        return Mage::getStoreConfigFlag(self::XML_PATH_LN_NOFOLLOW_FILTER_LINKS, $store);
    }

    /**
     * Tell if a filtered category page gets NOINDEX,FOLLOW on the current page.
     */
    public function shouldAddNoindexToFilteredPages(): bool
    {
        return $this->canUseNoindexForFilteredPages() && !$this->isLayeredNavigationLandingPage();
    }

    /**
     * Tell if a category page after the first one gets NOINDEX,FOLLOW on the current page.
     */
    public function shouldAddNoindexToPaginatedPages(): bool
    {
        return $this->canUseNoindexForPaginatedPages() && !$this->isLayeredNavigationLandingPage();
    }

    /**
     * Tell if an indexable category page gets <link rel="canonical"> on the current page.
     */
    public function shouldAddCanonicalTagToCategoryPages(): bool
    {
        return $this->canUseCanonicalTag() && !$this->isLayeredNavigationLandingPage();
    }

    /**
     * Tell if a layered-navigation template adds rel="nofollow" to its filter links on the current page.
     */
    public function shouldAddNofollowToFilterLinks(): bool
    {
        return $this->canUseNofollowForFilterLinks() && !$this->isLayeredNavigationLandingPage();
    }

    /**
     * Whether the current request is being served as an indexable facet landing
     * page. A future facet-landing-page feature (see discussion #971) registers
     * REGISTRY_LN_LANDING_PAGE to opt the view out of the layered-navigation
     * crawl controls (NOINDEX, canonical-to-base, nofollow filter links).
     */
    public function isLayeredNavigationLandingPage(): bool
    {
        return (bool) Mage::registry(self::REGISTRY_LN_LANDING_PAGE);
    }
}
