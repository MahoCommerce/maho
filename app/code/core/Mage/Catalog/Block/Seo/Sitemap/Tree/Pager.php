<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

/**
 * Html page block
 *
 * @package    Mage_Catalog
 */
class Mage_Catalog_Block_Seo_Sitemap_Tree_Pager extends Mage_Page_Block_Html_Pager
{
    #[\Override]
    protected bool $_showPerPage     = false;
    protected int $_lastPageNumber  = 1;
    protected int $_totalNum        = 0;
    protected int|float $_firstNum        = 0;
    protected int $_lastNum         = 1;

    /**
     * @param int $displacement
     * @return int
     * @throws Exception
     */
    #[\Override]
    public function getCurrentPage($displacement = 0)
    {
        if ($page = (int) $this->getRequest()->getParam($this->getPageVarName()) + $displacement) {
            if ($page > $this->getLastPageNum()) {
                return $this->getLastPageNum();
            }
            return $page;
        }
        return 1;
    }

    /**
     * @return int
     */
    #[\Override]
    public function getLimit()
    {
        $limits = $this->getAvailableLimit();
        $limits = array_keys($limits);
        return $limits[0];
    }

    /**
     * @param \Maho\Data\Collection $collection
     * @return $this
     */
    #[\Override]
    public function setCollection($collection): static
    {
        $this->_collection = $collection;
        return $this;
    }

    /**
     * @return int
     */
    #[\Override]
    public function getFirstNum(): int|float
    {
        return $this->_firstNum + 1;
    }

    /**
     * @param int $firstNum
     * @return $this
     */
    public function setFirstNum($firstNum): static
    {
        $this->_firstNum = $firstNum;
        return $this;
    }

    #[\Override]
    public function getLastNum(): int
    {
        return $this->_lastNum;
    }

    /**
     * @param int $lastNum
     * @return $this
     */
    public function setLastNum($lastNum): static
    {
        $this->_lastNum = $lastNum;
        return $this;
    }

    #[\Override]
    public function getTotalNum(): int
    {
        return $this->_totalNum;
    }

    /**
     * @param int $totalNum
     * @return $this
     */
    public function setTotalNum($totalNum): static
    {
        $this->_totalNum = $totalNum;
        return $this;
    }

    #[\Override]
    public function isFirstPage(): bool
    {
        return $this->getCurrentPage() == 1;
    }

    #[\Override]
    public function getLastPageNum(): int
    {
        return $this->_lastPageNumber;
    }

    /**
     * @param int $lastPageNum
     * @return $this
     */
    public function setLastPageNum($lastPageNum): static
    {
        $this->_lastPageNumber = $lastPageNum;
        return $this;
    }

    #[\Override]
    public function isLastPage(): bool
    {
        return $this->getCurrentPage() >= $this->getLastPageNum();
    }

    /**
     * @return list<int>
     */
    #[\Override]
    public function getPages(): array
    {
        $start = 1;
        $finish = 1;

        if ($this->getLastPageNum() <= $this->_displayPages) {
            $pages = range(1, $this->getLastPageNum());
        } else {
            $half = (int) ceil($this->_displayPages / 2);
            if ($this->getCurrentPage() >= $half && $this->getCurrentPage() <= $this->getLastPageNum() - $half) {
                $start  = ($this->getCurrentPage() - $half) + 1;
                $finish = ($start + $this->_displayPages) - 1;
            } elseif ($this->getCurrentPage() < $half) {
                $finish = $this->_displayPages;
            } elseif ($this->getCurrentPage() > ($this->getLastPageNum() - $half)) {
                $finish = $this->getLastPageNum();
                $start  = $finish - $this->_displayPages + 1;
            }
            $pages = range($start, $finish);
        }

        return $pages;
    }

    #[\Override]
    public function getPreviousPageUrl(): string
    {
        return $this->getPageUrl($this->getCurrentPage(-1));
    }

    #[\Override]
    public function getNextPageUrl(): string
    {
        return $this->getPageUrl($this->getCurrentPage(+1));
    }

    #[\Override]
    public function getLastPageUrl(): string
    {
        return $this->getPageUrl($this->getLastPageNum());
    }
}
