<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Wishlist
 */

abstract class Mage_Wishlist_Block_Abstract extends Mage_Catalog_Block_Product_Abstract
{
    /**
     * Wishlist Product Items Collection
     */
    protected ?Mage_Wishlist_Model_Resource_Item_Collection $_collection = null;

    /**
     * Store wishlist Model
     */
    protected ?Mage_Wishlist_Model_Wishlist $_wishlist = null;

    /**
     * List of block settings to render prices for different product types
     *
     * @var array<string, array{block: string, template: string}>
     */
    protected array $_itemPriceBlockTypes = [];

    /**
     * List of block instances to render prices for different product types
     *
     * @var array<string, Mage_Core_Block_Abstract>
     */
    protected array $_cachedItemPriceBlocks = [];

    /**
     * Internal constructor, that is called from real constructor
     */
    #[\Override]
    protected function _construct(): void
    {
        parent::_construct();
        $this->addItemPriceBlockType('default', 'wishlist/render_item_price', 'wishlist/render/item/price.phtml');
    }

    /**
     * Retrieve Wishlist Data Helper
     */
    protected function _getHelper(): Mage_Wishlist_Helper_Data
    {
        return Mage::helper('wishlist');
    }

    /**
     * Retrieve Customer Session instance
     */
    protected function _getCustomerSession(): Mage_Customer_Model_Session
    {
        return Mage::getSingleton('customer/session');
    }

    /**
     * Retrieve Wishlist model
     */
    protected function _getWishlist(): Mage_Wishlist_Model_Wishlist
    {
        return $this->_getHelper()->getWishlist();
    }

    /**
     * Prepare additional conditions to collection
     *
     * @return $this
     */
    protected function _prepareCollection(Mage_Wishlist_Model_Resource_Item_Collection $collection): static
    {
        return $this;
    }

    /**
     * Create wishlist item collection
     */
    protected function _createWishlistItemCollection(): Mage_Wishlist_Model_Resource_Item_Collection
    {
        return $this->_getWishlist()->getItemsCollection();
    }

    /**
     * Retrieve Wishlist Product Items collection
     *
     * @return Mage_Wishlist_Model_Resource_Item_Collection
     */
    public function getWishlistItems(): ?Mage_Wishlist_Model_Resource_Item_Collection
    {
        if (is_null($this->_collection)) {
            $this->_collection = $this->_createWishlistItemCollection();
            $this->_prepareCollection($this->_collection);
        }

        return $this->_collection;
    }

    /**
     * Retrieve wishlist instance
     */
    public function getWishlistInstance(): Mage_Wishlist_Model_Wishlist
    {
        return $this->_getWishlist();
    }

    /**
     * Retrieve URL for Removing item from wishlist
     */
    public function getItemRemoveUrl(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item): string
    {
        return $this->getItemRemoveUrlCustom($item);
    }

    /**
     * Retrieve Add Item to shopping cart URL
     */
    public function getItemAddToCartUrl(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item|string $item): string
    {
        return $this->getItemAddToCartUrlCustom($item);
    }

    /**
     * Retrieve Add Item to shopping cart URL from shared wishlist
     */
    public function getSharedItemAddToCartUrl(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item|string $item): string
    {
        return $this->_getHelper()->getSharedAddToCartUrl($item);
    }

    /**
     * Retrieve URL for adding Product to wishlist
     *
     * @param Mage_Catalog_Model_Product $product
     */
    #[\Override]
    public function getAddToWishlistUrl($product): string
    {
        return $this->getAddToWishlistUrlCustom($product);
    }

    /**
     * Returns item configure url in wishlist
     *
     * @param Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $product
     */
    public function getItemConfigureUrl(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item|null $product): string
    {
        if ($product instanceof Mage_Catalog_Model_Product) {
            $id = $product->getWishlistItemId();
        } else {
            $id = $product->getId();
        }
        $params = ['id' => $id];

        return $this->getUrl('wishlist/index/configure/', $params);
    }

    /**
     * Retrieve Escaped Description for Wishlist Item
     *
     * @return string
     */
    public function getEscapedDescription(Mage_Wishlist_Model_Item $item): ?string
    {
        if ($item->getDescription()) {
            return $this->escapeHtml($item->getDescription());
        }
        return '&nbsp;';
    }

    /**
     * Check Wishlist item has description
     */
    public function hasDescription(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item): bool
    {
        return trim($item->getDescription() ?? '') != '';
    }

    /**
     * Retrieve formatted Date
     */
    public function getFormatedDate(string $date): string
    {
        return $this->formatDate($date, Mage_Core_Model_Locale::FORMAT_TYPE_MEDIUM);
    }

    /**
     * Check is the wishlist has a salable product(s)
     */
    public function isSaleable(): bool
    {
        foreach ($this->getWishlistItems() as $item) {
            if ($item->getProduct()->isSaleable()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retrieve wishlist loaded items count
     */
    public function getWishlistItemsCount(): int
    {
        return $this->_getWishlist()->getItemsCount();
    }

    /**
     * Retrieve Qty from item
     */
    public function getQty(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item): float
    {
        $qty = $item->getQty() * 1;
        if (!$qty) {
            $qty = 1;
        }
        return $qty;
    }

    /**
     * Check is the wishlist has items
     */
    public function hasWishlistItems(): bool
    {
        return $this->getWishlistItemsCount() > 0;
    }

    /**
     * Adds special block to render price for item with specific product type
     */
    public function addItemPriceBlockType(string $type, string $block = '', string $template = ''): void
    {
        if ($type) {
            $this->_itemPriceBlockTypes[$type] = [
                'block' => $block,
                'template' => $template,
            ];
        }
    }

    /**
     * Returns block to render item with some product type
     */
    protected function _getItemPriceBlock(string $productType): Mage_Core_Block_Abstract
    {
        if (!isset($this->_itemPriceBlockTypes[$productType])) {
            $productType = 'default';
        }

        if (!isset($this->_cachedItemPriceBlocks[$productType])) {
            $blockType = $this->_itemPriceBlockTypes[$productType]['block'];
            $template = $this->_itemPriceBlockTypes[$productType]['template'];
            $block = $this->getLayout()->createBlock($blockType)
                ->setTemplate($template);
            $this->_cachedItemPriceBlocks[$productType] = $block;
        }
        return $this->_cachedItemPriceBlocks[$productType];
    }

    /**
     * Returns product price block html
     * Overwrites parent price html return to be ready to show configured, partially configured and
     * non-configured products
     *
     * @param Mage_Catalog_Model_Product|null $product
     * @param bool $displayMinimalPrice
     * @param string $idSuffix
     */
    #[\Override]
    public function getPriceHtml($product, $displayMinimalPrice = false, $idSuffix = ''): string
    {
        $typeId = $product->getTypeId();
        if (Mage::helper('catalog')->canApplyMsrp($product)) {
            $realPriceHtml = $this->_preparePriceRenderer($typeId)
                ->setProduct($product)
                ->setDisplayMinimalPrice($displayMinimalPrice)
                ->setIdSuffix($idSuffix)
                ->setIsEmulateMode(true)
                ->toHtml();
            $product->setAddToCartUrl($this->getAddToCartUrl($product));
            $product->setRealPriceHtml($realPriceHtml);
            $typeId = $this->_mapRenderer;
        }

        return $this->_preparePriceRenderer($typeId)
            ->setProduct($product)
            ->setDisplayMinimalPrice($displayMinimalPrice)
            ->setIdSuffix($idSuffix)
            ->toHtml();
    }

    /**
     * Retrieve URL to item Product
     *
     * @param  Mage_Wishlist_Model_Item|Mage_Catalog_Model_Product $item
     * @param  array<mixed> $additional
     */
    #[\Override]
    public function getProductUrl($item, $additional = []): string
    {
        if ($item instanceof Mage_Catalog_Model_Product) {
            $product = $item;
        } else {
            $product = $item->getProduct();
        }
        $buyRequest = $item->getBuyRequest();
        if (is_object($buyRequest)) {
            $config = $buyRequest->getSuperProductConfig();
            if ($config && !empty($config['product_id'])) {
                $product = Mage::getModel('catalog/product')
                    ->setStoreId(Mage::app()->getStore()->getStoreId())
                    ->load($config['product_id']);
            }
        }
        return parent::getProductUrl($product, $additional);
    }

    /**
     * Retrieve URL for adding Product to wishlist with or without Form Key
     *
     * @param Mage_Catalog_Model_Product|null $product
     * @param bool $addFormKey
     * @return string
     */
    #[\Override]
    public function getAddToWishlistUrlCustom($product, $addFormKey = true): false|string
    {
        if (!$addFormKey) {
            return $this->_getHelper()->getAddUrlWithCustomParams($product, [], false);
        }
        return $this->_getHelper()->getAddUrl($product);
    }

    /**
     * Retrieve URL for Removing item from wishlist with or without Form Key
     *
     * @param Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item
     */
    public function getItemRemoveUrlCustom(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item|null $item, bool $addFormKey = true): string
    {
        if (!$addFormKey) {
            return $this->_getHelper()->getRemoveUrlCustom($item, false);
        }
        return $this->_getHelper()->getRemoveUrl($item);
    }

    /**
     * Retrieve Add Item to shopping cart URL with or without Form Key
     */
    public function getItemAddToCartUrlCustom(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item|string $item, bool $addFormKey = true): string
    {
        if (!$addFormKey) {
            return $this->_getHelper()->getAddToCartUrlCustom($item, false);
        }
        return $this->_getHelper()->getAddToCartUrl($item);
    }
}
