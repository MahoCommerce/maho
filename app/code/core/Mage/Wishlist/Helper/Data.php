<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2019-2023 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Wishlist
 */

class Mage_Wishlist_Helper_Data extends Mage_Core_Helper_Abstract
{
    /**
     * Config key 'Display Wishlist Summary'
     */
    public const string XML_PATH_WISHLIST_LINK_USE_QTY = 'wishlist/wishlist_link/use_qty';

    /**
     * Config key 'Display Out of Stock Products'
     */
    public const string XML_PATH_CATALOGINVENTORY_SHOW_OUT_OF_STOCK = 'cataloginventory/options/show_out_of_stock';

    #[\Override]
    protected ?string $_moduleName = 'Mage_Wishlist';

    /**
     * Currently logged in customer
     */
    protected ?Mage_Customer_Model_Customer $_currentCustomer = null;

    /**
     * Customer Wishlist instance
     */
    protected ?Mage_Wishlist_Model_Wishlist $_wishlist = null;

    /**
     * Wishlist Items Collection
     */
    protected ?Mage_Wishlist_Model_Resource_Item_Collection $_wishlistItemCollection = null;

    /**
     * Retrieve customer session
     */
    protected function _getCustomerSession(): Mage_Customer_Model_Session
    {
        return Mage::getSingleton('customer/session');
    }

    /**
     * Retrieve customer login status
     */
    protected function _isCustomerLogIn(): bool
    {
        return $this->_getCustomerSession()->isLoggedIn();
    }

    /**
     * Retrieve logged in customer
     *
     * @return Mage_Customer_Model_Customer
     */
    protected function _getCurrentCustomer(): ?Mage_Customer_Model_Customer
    {
        return $this->getCustomer();
    }

    /**
     * Set current customer
     */
    public function setCustomer(Mage_Customer_Model_Customer $customer): void
    {
        $this->_currentCustomer = $customer;
    }

    /**
     * Retrieve current customer
     */
    public function getCustomer(): ?Mage_Customer_Model_Customer
    {
        if (!$this->_currentCustomer && $this->_getCustomerSession()->isLoggedIn()) {
            $this->_currentCustomer = $this->_getCustomerSession()->getCustomer();
        }
        return $this->_currentCustomer;
    }

    /**
     * Retrieve wishlist by logged in customer
     *
     * @return Mage_Wishlist_Model_Wishlist
     */
    public function getWishlist(): ?Mage_Wishlist_Model_Wishlist
    {
        if (is_null($this->_wishlist)) {
            if (Mage::registry('shared_wishlist')) {
                $this->_wishlist = Mage::registry('shared_wishlist');
            } elseif (Mage::registry('wishlist')) {
                $this->_wishlist = Mage::registry('wishlist');
            } else {
                $this->_wishlist = Mage::getModel('wishlist/wishlist');
                if ($this->getCustomer()) {
                    $this->_wishlist->loadByCustomer($this->getCustomer());
                }
            }
        }
        return $this->_wishlist;
    }

    /**
     * Retrieve wishlist item count (include config settings)
     * Used in top link menu only
     *
     * @return int
     */
    public function getItemCount(): ?int
    {
        $storedDisplayType = $this->_getCustomerSession()->getWishlistDisplayType();
        $currentDisplayType = Mage::getStoreConfig(self::XML_PATH_WISHLIST_LINK_USE_QTY);

        $storedDisplayOutOfStockProducts = $this->_getCustomerSession()->getDisplayOutOfStockProducts();
        $currentDisplayOutOfStockProducts = Mage::getStoreConfig(self::XML_PATH_CATALOGINVENTORY_SHOW_OUT_OF_STOCK);
        if (!$this->_getCustomerSession()->hasWishlistItemCount()
                || ($currentDisplayType != $storedDisplayType)
                || $this->_getCustomerSession()->hasDisplayOutOfStockProducts()
                || ($currentDisplayOutOfStockProducts != $storedDisplayOutOfStockProducts)
        ) {
            $this->calculate();
        }

        return $this->_getCustomerSession()->getWishlistItemCount();
    }

    /**
     * Create wishlist item collection
     */
    protected function _createWishlistItemCollection(): \Mage_Wishlist_Model_Resource_Item_Collection
    {
        return $this->getWishlist()->getItemsCollection();
    }

    /**
     * Retrieve wishlist items collection
     */
    public function getWishlistItemCollection(): Mage_Wishlist_Model_Resource_Item_Collection
    {
        $this->_wishlistItemCollection ??= $this->_createWishlistItemCollection();
        return $this->_wishlistItemCollection;
    }

    /**
     * Retrieve Item Store for URL
     *
     * @param Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item
     * @return Mage_Core_Model_Store
     */
    protected function _getUrlStore(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item|string $item): ?Mage_Core_Model_Store
    {
        $storeId = null;
        $product = null;
        if ($item instanceof Mage_Wishlist_Model_Item) {
            $product = $item->getProduct();
        } elseif ($item instanceof Mage_Catalog_Model_Product) {
            $product = $item;
        }
        if ($product) {
            if ($product->isVisibleInSiteVisibility()) {
                $storeId = $product->getStoreId();
            } elseif ($product->hasUrlDataObject()) {
                $storeId = $product->getUrlDataObject()->getStoreId();
            }
        }
        return Mage::app()->getStore($storeId);
    }

    /**
     * Retrieve URL for removing item from wishlist
     */
    public function getRemoveUrl(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item): string
    {
        return $this->getRemoveUrlCustom($item);
    }

    /**
     * Retrieve URL for removing item from wishlist
     */
    public function getConfigureUrl(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item): string
    {
        return $this->_getUrl('wishlist/index/configure', [
            'item' => $item->getWishlistItemId(),
        ]);
    }

    /**
     * Retrieve url for adding product to wishlist
     */
    public function getAddUrl(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item): string|false
    {
        return $this->getAddUrlWithParams($item);
    }

    /**
     * Retrieve url for adding product to wishlist
     *
     * @param int $itemId
     */
    public function getMoveFromCartUrl(int|string|null $itemId): string
    {
        return $this->_getUrl('wishlist/index/fromcart', ['item' => $itemId]);
    }

    /**
     * Retrieve url for updating product in wishlist
     *
     * @param Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item
     */
    public function getUpdateUrl(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item|null $item): string|false
    {
        $itemId = null;
        if ($item instanceof Mage_Catalog_Model_Product) {
            $itemId = $item->getWishlistItemId();
        }
        if ($item instanceof Mage_Wishlist_Model_Item) {
            $itemId = $item->getId();
        }

        if ($itemId) {
            return $this->_getUrl('wishlist/index/updateItemOptions', ['id' => $itemId]);
        }

        return false;
    }

    /**
     * Retrieve url for adding product to wishlist with params
     *
     * @param array<string, int|string> $params
     */
    public function getAddUrlWithParams(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item, array $params = []): string|false
    {
        return $this->getAddUrlWithCustomParams($item, $params);
    }

    /**
     * Retrieve URL for adding item to shopping cart
     */
    public function getAddToCartUrl(string|Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item): string
    {
        return $this->getAddToCartUrlCustom($item);
    }

    /**
     * Retrieve URL for adding item to shoping cart from shared wishlist
     */
    public function getSharedAddToCartUrl(string|Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item): string
    {
        $continueUrl  = Mage::helper('core')->urlEncode(Mage::getUrl('*/*/*', [
            '_current'      => true,
            '_use_rewrite'  => true,
            '_store_to_url' => true,
        ]));

        $params = [
            'item' => is_string($item) ? $item : $item->getWishlistItemId(),
            'code' => $this->getWishlist()->getSharingCode(),
            Mage_Core_Controller_Front_Action::PARAM_NAME_URL_ENCODED => $continueUrl,
        ];
        return $this->_getUrlStore($item)->getUrl('wishlist/shared/cart', $params);
    }

    /**
     * Retrieve URL of the shared wishlist page holding the given item
     */
    public function getSharedWishlistUrl(string|Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item): string
    {
        return $this->_getUrlStore($item)->getUrl('wishlist/shared/index', [
            'code' => $this->getWishlist()->getSharingCode(),
        ]);
    }

    /**
     * Retrieve customer wishlist url
     */
    public function getListUrl(?int $wishlistId = null): string
    {
        $params = [];
        if ($wishlistId) {
            $params['wishlist_id'] = $wishlistId;
        }
        return $this->_getUrl('wishlist', $params);
    }

    /**
     * Check is allow wishlist module
     */
    public function isAllow(): bool
    {
        return $this->isModuleOutputEnabled()
            && Mage::getService('wishlist/wishlist')->isEnabled((int) Mage::app()->getStore()->getId());
    }

    /**
     * Check is allow wishlist action in shopping cart
     */
    public function isAllowInCart(): bool
    {
        return $this->isAllow() && $this->getCustomer();
    }

    /**
     * Retrieve customer name
     */
    public function getCustomerName(): ?string
    {
        $customer = $this->_getCurrentCustomer();
        if ($customer) {
            return $customer->getName();
        }
        return null;
    }

    /**
     * Retrieve RSS URL
     */
    public function getRssUrl(?int $wishlistId = null): string
    {
        $params = [];
        $customer = $this->_getCurrentCustomer();
        if ($customer) {
            $key = $customer->getId() . ',' . $customer->getEmail();
            $params = [
                'data' => Mage::helper('core')->urlEncode($key),
                '_secure' => false,
            ];
        }
        if ($wishlistId) {
            $params['wishlist_id'] = $wishlistId;
        }
        return $this->_getUrl(
            'rss/index/wishlist',
            $params,
        );
    }

    /**
     * Is allow RSS
     */
    public function isRssAllow(): bool
    {
        return Mage::getStoreConfigFlag('rss/wishlist/active');
    }

    /**
     * Retrieve default empty comment message
     */
    public function defaultCommentString(): string
    {
        return $this->__('Please, enter your comments...');
    }

    /**
     * Retrieve default empty comment message
     */
    public function getDefaultWishlistName(): string
    {
        return $this->__('Wishlist');
    }

    /**
     * Calculate count of wishlist items and put value to customer session.
     * Method called after wishlist modifications and trigger 'wishlist_items_renewed' event.
     * Depends from configuration.
     *
     * @return $this
     */
    public function calculate(): static
    {
        $session = $this->_getCustomerSession();
        $count = 0;
        if ($this->getCustomer()) {
            $collection = $this->getWishlistItemCollection()->setInStockFilter(true);
            if (Mage::getStoreConfig(self::XML_PATH_WISHLIST_LINK_USE_QTY)) {
                $count = $collection->getItemsQty();
            } else {
                $count = $collection->getSize();
            }
            $session->setWishlistDisplayType(Mage::getStoreConfig(self::XML_PATH_WISHLIST_LINK_USE_QTY));
            $session->setDisplayOutOfStockProducts(
                Mage::getStoreConfig(self::XML_PATH_CATALOGINVENTORY_SHOW_OUT_OF_STOCK),
            );
        }
        $session->setWishlistItemCount($count);
        Mage::dispatchEvent('wishlist_items_renewed');
        return $this;
    }

    /**
     * Should display item quantities in my wishlist link
     *
     * @return bool|array<mixed>
     */
    public function isDisplayQty(): array|bool|string|null
    {
        return Mage::getStoreConfig(self::XML_PATH_WISHLIST_LINK_USE_QTY);
    }

    /**
     * Retrieve url for adding product to wishlist with params with or without Form Key
     *
     * @param array<string, int|string> $params
     */
    public function getAddUrlWithCustomParams(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item, array $params = [], bool $addFormKey = true): string|false
    {
        if ($item instanceof Mage_Catalog_Model_Product) {
            $productId = $item->getEntityId();
        } else {
            $productId = $item->getProductId();
        }

        if ($productId) {
            $params['product'] = $productId;
            if ($addFormKey) {
                $params[Mage_Core_Model_Url::FORM_KEY] = Mage::getSingleton('core/session')->getFormKey();
            }
            return $this->_getUrlStore($item)->getUrl('wishlist/index/add', $params);
        }

        return false;
    }

    /**
     * Retrieve URL for removing item from wishlist with params with or without Form Key
     */
    public function getRemoveUrlCustom(Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item, bool $addFormKey = true): string
    {
        $params = [
            'item' => $item->getWishlistItemId(),
        ];
        if ($addFormKey) {
            $params[Mage_Core_Model_Url::FORM_KEY] = Mage::getSingleton('core/session')->getFormKey();
        }

        return $this->_getUrl('wishlist/index/remove', $params);
    }

    /**
     * Retrieve URL for adding item to shopping cart with or without Form Key
     */
    public function getAddToCartUrlCustom(string|Mage_Catalog_Model_Product|Mage_Wishlist_Model_Item $item, bool $addFormKey = true): string
    {
        $continueUrl  = Mage::helper('core')->urlEncode(
            $this->_getUrl('*/*/*', [
                '_current'      => true,
                '_use_rewrite'  => true,
                '_store_to_url' => true,
            ]),
        );
        $params = [
            'item' => is_string($item) ? $item : $item->getWishlistItemId(),
            Mage_Core_Controller_Front_Action::PARAM_NAME_URL_ENCODED => $continueUrl,
        ];
        if ($addFormKey) {
            $params[Mage_Core_Model_Url::FORM_KEY] = Mage::getSingleton('core/session')->getFormKey();
        }
        return $this->_getUrlStore($item)->getUrl('wishlist/index/cart', $params);
    }
}
