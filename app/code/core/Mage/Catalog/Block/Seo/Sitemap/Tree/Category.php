<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Block_Seo_Sitemap_Tree_Category extends Mage_Catalog_Block_Seo_Sitemap_Category
{
    public const string XML_PATH_LINES_PER_PAGE = 'catalog/sitemap/lines_perpage';

    protected ?string $_storeRootCategoryPath = '';
    protected int $_storeRootCategoryLevel = 0;
    protected int $_total = 0;
    protected int|float $_from = 0;
    protected int $_to = 0;
    protected int $_currentPage = 0;
    /**
     * @var array<int, array<int, array{path: ?string, children_count: int}>> the categories of each page, by page number and category ID
     */
    protected array $_categoriesToPages = [];
    /**
     * Initialize categories collection
     *
     * @return $this
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        $parent = Mage::getModel('catalog/category')
            ->setStoreId(Mage::app()->getStore()->getId())
            ->load(Mage::app()->getStore()->getRootCategoryId());
        $this->_storeRootCategoryPath = $parent->getPath();
        $this->_storeRootCategoryLevel = $parent->getLevel();
        $this->prepareCategoriesToPages();
        $collection = $this->getTreeCollection();
        $this->setCollection($collection);
        return $this;
    }

    /**
     * Init pager
     */
    #[\Override]
    public function bindPager(string $pagerName): void
    {
        $pager = $this->getLayout()->getBlock($pagerName);
        /** @var Mage_Catalog_Block_Seo_Sitemap_Tree_Pager $pager */
        if ($pager) {
            $pager->setAvailableLimit([50 => 50]);
            $pager->setTotalNum($this->_total);
            $pager->setLastPageNum(count($this->_categoriesToPages));
            if (!$this->_currentPage) {
                $this->_currentPage = $pager->getCurrentPage();
                $this->_prepareCollection();
            }
            $pager->setFirstNum($this->_from);
            $pager->setLastNum($this->_to);
            $pager->setCollection($this->getCollection());
            $pager->setShowPerPage(false);
        }
    }

    /**
     * Prepare array of categories separated into pages
     *
     * @return $this
     */
    public function prepareCategoriesToPages(): static
    {
        $linesPerPage = Mage::getStoreConfig(self::XML_PATH_LINES_PER_PAGE);
        $tmpCollection = Mage::getModel('catalog/category')->getCollection()
            ->addIsActiveFilter()
            ->addPathsFilter($this->_storeRootCategoryPath . '/')
            ->addLevelFilter($this->_storeRootCategoryLevel + 1)
            ->addOrderField('path');
        $count = 0;
        $page = 1;
        $categories = [];
        foreach ($tmpCollection as $item) {
            $children = $item->getChildrenCount() + 1;
            $this->_total += $children;
            if (($children + $count) >= $linesPerPage) {
                $categories[$page][(int) $item->getId()] = [
                    'path' => $item->getPath(),
                    'children_count' => $this->_total,
                ];
                $page++;
                $count = 0;
                continue;
            }
            $categories[$page][(int) $item->getId()] = [
                'path' => $item->getPath(),
                'children_count' => $this->_total,
            ];
            $count += $children;
        }
        $this->_categoriesToPages = $categories;
        return $this;
    }

    /**
     * Return collection of categories
     *
     * @return Mage_Catalog_Model_Resource_Category_Collection
     */
    public function getTreeCollection()
    {
        return Mage::getModel('catalog/category')->getCollection()
            ->addNameToResult()
            ->addUrlRewriteToResult()
            ->addIsActiveFilter()
            ->addOrderField('path');
    }

    /**
     * Prepare collection filtered by paths
     *
     * @return $this
     */
    protected function _prepareCollection(): static
    {
        $_to = 0;
        $pathFilter = [];
        if (isset($this->_categoriesToPages[$this->_currentPage])) {
            foreach ($this->_categoriesToPages[$this->_currentPage] as $_categoryId => $_categoryInfo) {
                $pathFilter[] = $_categoryInfo['path'];
                $_to = max($_to, $_categoryInfo['children_count']);
            }
        }
        if (empty($pathFilter)) {
            $pathFilter = $this->_storeRootCategoryPath . '/';
        }
        $collection = $this->getCollection();
        $collection->addPathsFilter($pathFilter);
        $this->_to = $_to;
        $this->_from = $_to - $collection->count();
        return $this;
    }

    /**
     * Return level of indent
     *
     * @param Mage_Catalog_Model_Category $item
     * @param int $delta
     * @return int
     */
    public function getLevel($item, $delta = 1): int|float
    {
        return (int) ($item->getLevel() - $this->_storeRootCategoryLevel - 1) * $delta;
    }
}
