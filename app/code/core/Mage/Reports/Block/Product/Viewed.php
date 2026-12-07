<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Reports
 */

declare(strict_types=1);

class Mage_Reports_Block_Product_Viewed extends Mage_Reports_Block_Product_Abstract
{
    public const string XML_PATH_RECENTLY_VIEWED_COUNT    = 'catalog/recently_products/viewed_count';

    /**
     * Viewed Product Index model name
     */
    #[\Override]
    protected ?string $_indexName       = 'reports/product_index_viewed';

    /**
     * Retrieve page size (count)
     *
     * @return int|array<mixed>
     */
    #[\Override]
    public function getPageSize(): array|int|string|null
    {
        if ($this->hasData('page_size')) {
            return $this->getData('page_size');
        }
        return Mage::getStoreConfig(self::XML_PATH_RECENTLY_VIEWED_COUNT);
    }

    /**
     * Added predefined ids support
     */
    #[\Override]
    public function getCount(): int
    {
        $ids = $this->getProductIds();
        if (!empty($ids)) {
            return count($ids);
        }
        return parent::getCount();
    }

    /**
     * Prepare to html
     * check has viewed products
     */
    #[\Override]
    protected function _toHtml(): string
    {
        if (!Mage::helper('reports')->isRecentlyViewedEnabled()) {
            return '';
        }
        if (!$this->getCount()) {
            return '';
        }
        $this->setRecentlyViewedProducts($this->getItemsCollection());
        return parent::_toHtml();
    }

    /**
     * Retrieve block cache tags
     *
     * @return list<string>
     */
    #[\Override]
    public function getCacheTags(): array
    {
        return array_merge(
            parent::getCacheTags(),
            $this->getItemsTags($this->getItemsCollection()),
        );
    }

    public function setRecentlyViewedProducts(?Mage_Reports_Model_Resource_Product_Index_Collection_Abstract $value): static
    {
        return $this->setData('recently_viewed_products', $value);
    }

    public function getRecentlyViewedProducts(): ?Mage_Reports_Model_Resource_Product_Index_Collection_Abstract
    {
        return $this->getData('recently_viewed_products');
    }
}
