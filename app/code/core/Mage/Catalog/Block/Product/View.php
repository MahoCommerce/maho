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
 * Product View block
 *
 * @package    Mage_Catalog
 *
 * @method bool hasCustomAddToCartUrl()
 * @method bool hasCustomAddToCartPostUrl()
 */
class Mage_Catalog_Block_Product_View extends Mage_Catalog_Block_Product_Abstract
{
    /**
     * Default MAP renderer type
     */
    #[\Override]
    protected string $_mapRenderer = 'msrp_item';

    /**
     * Add meta information from product to head block
     */
    #[\Override]
    protected function _prepareLayout(): static
    {
        $this->getLayout()->createBlock('catalog/breadcrumbs');

        /** @var Mage_Page_Block_Html_Head $headBlock */
        $headBlock = $this->getLayout()->getBlock('head');
        if ($headBlock) {
            $product = $this->getProduct();
            $title = $product->getMetaTitle();
            if ($title) {
                $headBlock->setTitle($title);
            }
            $keyword = $product->getMetaKeyword();
            $currentCategory = Mage::registry('current_category');
            if ($keyword) {
                $headBlock->setKeywords($keyword);
            } elseif ($currentCategory && !$product->getUsesPrimaryCategory()) {
                $headBlock->setKeywords($product->getName());
            }
            $description = $product->getMetaDescription();
            if (!$description) {
                $stringHelper = Mage::helper('core/string');
                $description = $stringHelper->truncate(
                    $stringHelper->htmlToSingleLine((string) $product->getDescription()),
                    255,
                    '…',
                    breakWords: false,
                );
            }
            $headBlock->setDescription($description);

            /** @var Mage_Catalog_Helper_Product $helper */
            $helper = $this->helper('catalog/product');
            if ($helper->canUseCanonicalTag()) {
                /** @var Mage_Core_Helper_Url $urlHelper */
                $urlHelper = $this->helper('core/url');
                $params = ['_ignore_category' => true, '_query' => $urlHelper->getCanonicalStoreQuery()];
                $headBlock->addLinkRel('canonical', $product->getUrlModel()->getUrl($product, $params));
            }
        }

        return parent::_prepareLayout();
    }

    /**
     * Retrieve current product model
     *
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function getProduct(): ?Mage_Catalog_Model_Product
    {
        if (!Mage::registry('product') && $this->getProductId()) {
            $product = Mage::getModel('catalog/product')->load($this->getProductId());
            Mage::register('product', $product);
        }
        return Mage::registry('product');
    }

    /**
     * Retrieve url for direct adding product to cart
     *
     * @param array<string, mixed> $additional
     * @throws Exception
     */
    #[\Override]
    public function getAddToCartUrl(Mage_Catalog_Model_Product $product, array $additional = []): string
    {
        return $this->getAddToCartUrlCustom($product, $additional);
    }

    /**
     * Get JSON encoded configuration array which can be used for JS dynamic
     * price calculation depending on product options
     *
     * @throws Mage_Core_Exception
     */
    public function getJsonConfig(): string
    {
        $config = [];
        if (!$this->hasOptions()) {
            return Mage::helper('core')->jsonEncode($config);
        }

        $product = $this->getProduct();

        /** @var Mage_Catalog_Helper_Product_Type_Composite $compositeProductHelper */
        $compositeProductHelper = $this->helper('catalog/product_type_composite');
        $config = array_merge(
            $compositeProductHelper->prepareJsonGeneralConfig(),
            $compositeProductHelper->prepareJsonProductConfig($product),
        );

        $responseObject = new \Maho\DataObject();
        Mage::dispatchEvent('catalog_product_view_config', ['response_object' => $responseObject]);
        if (is_array($responseObject->getAdditionalOptions())) {
            foreach ($responseObject->getAdditionalOptions() as $option => $value) {
                $config[$option] = $value;
            }
        }

        return Mage::helper('core')->jsonEncode($config);
    }

    /**
     * Return true if product has options
     *
     * @throws Mage_Core_Exception
     */
    public function hasOptions(): bool
    {
        if ($this->getProduct()->getTypeInstance(true)->hasOptions($this->getProduct())) {
            return true;
        }
        return false;
    }

    /**
     * Check if product has required options
     *
     * @throws Mage_Core_Exception
     */
    public function hasRequiredOptions(): bool
    {
        return $this->getProduct()->getTypeInstance(true)->hasRequiredOptions($this->getProduct());
    }

    /**
     * Define if setting of product options must be shown instantly.
     * Used in case when options are usually hidden and shown only when user
     * presses some button or link. In editing mode we better show these options
     * instantly.
     *
     * @throws Mage_Core_Exception
     */
    public function isStartCustomization(): bool
    {
        return $this->getProduct()->getConfigureMode() || Mage::app()->getRequest()->getParam('startcustomization');
    }

    /**
     * Get default qty - either as preconfigured, or as 1.
     * Also restricts it by minimal qty.
     *
     * @throws Mage_Core_Exception
     */
    public function getProductDefaultQty(?Mage_Catalog_Model_Product $product = null): float
    {
        if (!$product) {
            $product = $this->getProduct();
        }

        return $this->getProductHelper()->getDefaultQty($product);
    }

    /**
     * Retrieve block cache tags
     *
     * @return list<string>
     * @throws Mage_Core_Exception
     */
    #[\Override]
    public function getCacheTags(): array
    {
        return array_merge(parent::getCacheTags(), $this->getProduct()->getCacheIdTags());
    }

    /**
     * Retrieve url for direct adding product to cart with or without Form Key
     *
     * @param array<string, mixed> $additional
     * @throws Exception
     */
    #[\Override]
    public function getAddToCartUrlCustom(?Mage_Catalog_Model_Product $product, array $additional = [], bool $addFormKey = true): string
    {
        if (!$addFormKey && $this->hasCustomAddToCartPostUrl()) {
            return $this->getCustomAddToCartPostUrl();
        }
        if ($this->hasCustomAddToCartUrl()) {
            return $this->getCustomAddToCartUrl();
        }

        if ($this->getRequest()->getParam('wishlist_next')) {
            $additional['wishlist_next'] = '1';
        }

        $addUrlValue = Mage::getUrl('*/*/*', ['_use_rewrite' => true, '_current' => true]);
        $additional[Mage_Core_Controller_Front_Action::PARAM_NAME_URL_ENCODED]
            = Mage::helper('core')->urlEncode($addUrlValue);

        /** @var Mage_Checkout_Helper_Cart $helper */
        $helper = $this->helper('checkout/cart');

        if (!$addFormKey) {
            return $helper->getAddUrlCustom($product, $additional, false);
        }
        return $helper->getAddUrl($product, $additional);
    }

    public function getProductId(): ?int
    {
        $value = $this->getData('product_id');
        return $value === null ? null : (int) $value;
    }

    public function setCustomAddToCartUrl(?string $value): static
    {
        return $this->setData('custom_add_to_cart_url', $value);
    }

    public function getCustomAddToCartUrl(): ?string
    {
        $value = $this->getData('custom_add_to_cart_url');
        return $value === null ? null : (string) $value;
    }

    public function getCustomAddToCartPostUrl(): ?string
    {
        $value = $this->getData('custom_add_to_cart_post_url');
        return $value === null ? null : (string) $value;
    }
}
