<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Tag
 */

declare(strict_types=1);

class Mage_Tag_Block_Product_List extends Mage_Core_Block_Template
{
    protected ?Mage_Tag_Model_Resource_Tag_Collection $_collection = null;

    /**
     * Unique Html Id
     */
    protected ?string $_uniqueHtmlId = null;

    /**
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getCount(): int
    {
        return count($this->getTags());
    }

    /**
     * @return array<int|string, Mage_Core_Model_Abstract>
     * @throws Mage_Core_Model_Store_Exception
     */
    public function getTags(): array
    {
        return $this->_getCollection()->getItems();
    }

    public function getProductId(): ?int
    {
        if ($product = Mage::registry('current_product')) {
            return (int) $product->getId();
        }
        return null;
    }

    /**
     * @throws Mage_Core_Model_Store_Exception
     */
    protected function _getCollection(): ?\Mage_Tag_Model_Resource_Tag_Collection
    {
        if (!$this->_collection && $this->getProductId()) {
            $model = Mage::getModel('tag/tag');
            $this->_collection = $model->getResourceCollection()
                ->addPopularity()
                ->addStatusFilter($model->getApprovedStatus())
                ->addProductFilter($this->getProductId())
                ->setFlag('relation', true)
                ->addStoreFilter(Mage::app()->getStore()->getId())
                ->setActiveFilter()
                ->load();
        }
        return $this->_collection;
    }

    #[\Override]
    protected function _beforeToHtml(): static
    {
        if (!$this->getProductId()) {
            return $this;
        }

        return parent::_beforeToHtml();
    }

    public function getFormAction(): string
    {
        return Mage::getUrl('tag/index/save', [
            'product' => $this->getProductId(),
            Mage_Core_Controller_Front_Action::PARAM_NAME_URL_ENCODED => Mage::helper('core/url')->getEncodedUrl(),
            '_secure' => $this->_isSecure(),
        ]);
    }

    /**
     * Render tags by specified pattern and implode them by specified 'glue' string
     *
     * @throws Mage_Core_Model_Store_Exception
     */
    public function renderTags(string $pattern, string $glue = ' '): string
    {
        $out = [];
        foreach ($this->getTags() as $tag) {
            $out[] = sprintf(
                $pattern,
                $tag->getTaggedProductsUrl(),
                $this->escapeHtml($tag->getName()),
                $tag->getProducts(),
            );
        }
        return implode($glue, $out);
    }

    /**
     * Generate unique html id
     */
    public function getUniqueHtmlId(string $prefix = ''): string
    {
        $this->_uniqueHtmlId ??= Mage::helper('core/data')->uniqHash($prefix);
        return $this->_uniqueHtmlId;
    }

    #[\Override]
    public function renderView(): string
    {
        $helper = $this->helper('tag');
        if ($this->getCount() === 0 && $helper->isAddingTagsEnabledOnFrontend() === false) {
            return '';
        }

        return parent::renderView();
    }
}
