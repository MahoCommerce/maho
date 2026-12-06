<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

class Mage_Catalog_Block_Product_List_Related extends Mage_Catalog_Block_Product_Abstract
{
    /**
     * Default MAP renderer type
     *
     * @var string
     */
    #[\Override]
    protected $_mapRenderer = 'msrp_noform';

    protected ?Mage_Catalog_Model_Resource_Product_Link_Product_Collection $_itemCollection = null;

    /**
     * @return $this
     */
    protected function _prepareData(): static
    {
        $product = Mage::registry('product');
        /** @var Mage_Catalog_Model_Product $product */

        /** @var Mage_Catalog_Service_Product_Link $service */
        $service = Mage::getService('catalog/product_link');
        $this->_itemCollection = $service->getVisibleLinkCollection($product, Mage_Catalog_Service_Product_Link::TYPE_RELATED, (int) Mage::app()->getStore()->getId())
            ->addAttributeToSelect('required_options')
            ->setPositionOrder();

        if ($this->isModuleEnabled('Mage_Checkout', 'catalog')) {
            Mage::getResourceSingleton('checkout/cart')->addExcludeProductFilter(
                $this->_itemCollection,
                Mage::getSingleton('checkout/session')->getQuoteId(),
            );
            $this->_addProductAttributesAndPrices($this->_itemCollection);
        }

        $this->_itemCollection->load();

        foreach ($this->_itemCollection as $product) {
            $product->setDoNotUseCategoryId(true);
        }

        return $this;
    }

    /**
     * @return $this
     */
    #[\Override]
    protected function _beforeToHtml(): static
    {
        $this->_prepareData();
        return parent::_beforeToHtml();
    }

    public function getItems(): ?\Mage_Catalog_Model_Resource_Product_Link_Product_Collection
    {
        return $this->_itemCollection;
    }

    /**
     * Get tags array for saving cache
     *
     * @return list<string>
     */
    #[\Override]
    public function getCacheTags(): array
    {
        return array_merge(parent::getCacheTags(), $this->getItemsTags($this->getItems()));
    }
}
