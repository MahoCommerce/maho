<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_CatalogSearch
 */

class Mage_CatalogSearch_Block_Term extends Mage_Core_Block_Template
{
    /**
     * @var array<string, Mage_CatalogSearch_Model_Query>|null
     */
    protected ?array $_terms = null;
    protected ?int $_minPopularity = null;
    protected ?int $_maxPopularity = null;

    /**
     * Load terms and try to sort it by names
     *
     * @return $this
     */
    protected function _loadTerms(): static
    {
        if (empty($this->_terms)) {
            $this->_terms = [];
            $terms = Mage::getResourceModel('catalogsearch/query_collection')
                ->setPopularQueryFilter([(int) Mage::app()->getStore()->getId()])
                ->setPageSize(100)
                ->load()
                ->getItems();

            if (count($terms) == 0) {
                return $this;
            }

            $this->_maxPopularity = reset($terms)->getPopularity();
            $this->_minPopularity = end($terms)->getPopularity();
            $range = $this->_maxPopularity - $this->_minPopularity;
            $range = ($range == 0) ? 1 : $range;
            $temp = [];
            $termKeys = [];
            /** @var Mage_CatalogSearch_Model_Query $term */
            foreach ($terms as $term) {
                if (!$term->getPopularity()) {
                    continue;
                }
                $term->setRatio(($term->getPopularity() - $this->_minPopularity) / $range);
                $temp[$term->getName()] = $term;
                $termKeys[] = $term->getName();
            }

            natcasesort($termKeys);
            foreach ($termKeys as $termKey) {
                $this->_terms[$termKey] = $temp[$termKey];
            }
        }
        return $this;
    }

    /**
     * @return array<string, Mage_CatalogSearch_Model_Query>
     */
    public function getTerms(): array
    {
        $this->_loadTerms();
        return $this->_terms;
    }

    /**
     * @param \Maho\DataObject $obj
     * @return string
     */
    public function getSearchUrl($obj)
    {
        $url = Mage::getModel('core/url');
        /*
        * url encoding will be done in Url.php http_build_query
        * so no need to explicitly called urlencode for the text
        */
        $url->setQueryParam('q', $obj->getName());
        return $url->getUrl('catalogsearch/result');
    }

    /**
     * @return int
     */
    public function getMaxPopularity(): ?int
    {
        return $this->_maxPopularity;
    }

    /**
     * @return int
     */
    public function getMinPopularity(): ?int
    {
        return $this->_minPopularity;
    }
}
