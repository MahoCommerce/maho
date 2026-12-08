<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2017-2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

/**
 * The fields of one item of the cart form, as the browser posts them, with these keys.
 * - qty: the quantity that the customer typed. suggestItemsQty() replaces it with the quantity that the stock allows.
 * - before_suggest_qty: the quantity that the customer typed, when suggestItemsQty() replaced it
 * - remove: a non-empty value removes the item
 * - wishlist: a non-empty value moves the item to the wishlist
 * @phpstan-type CartUpdateRow array{qty?: float, before_suggest_qty?: float, remove?: string, wishlist?: string, ...<string, string|array<int|string, string>>}
 */
class Mage_Checkout_Model_Cart extends \Maho\DataObject implements Mage_Checkout_Model_Cart_Interface
{
    /**
     * Shopping cart items summary quantity(s)
     */
    protected ?float $_summaryQty = null;

    /**
     * List of product ids in shopping cart
     *
     * @var array<int, int|null>|null
     */
    protected ?array $_productIds = null;

    /**
     * Get shopping cart resource model
     */
    protected function _getResource(): Mage_Checkout_Model_Resource_Cart
    {
        return Mage::getResourceSingleton('checkout/cart');
    }

    protected function _getService(): Mage_Checkout_Service_Cart
    {
        return Mage::getService('checkout/cart');
    }

    /**
     * Retrieve checkout session model
     */
    public function getCheckoutSession(): Mage_Checkout_Model_Session
    {
        return Mage::getSingleton('checkout/session');
    }

    /**
     * Retrieve customer session model
     */
    public function getCustomerSession(): Mage_Customer_Model_Session
    {
        return Mage::getSingleton('customer/session');
    }

    /**
     * List of shopping cart items
     *
     * @return Mage_Sales_Model_Resource_Quote_Item_Collection|array{}
     */
    public function getItems(): Mage_Sales_Model_Resource_Quote_Item_Collection|array
    {
        if (!$this->getQuote()->getId()) {
            return [];
        }
        return $this->getQuote()->getItemsCollection();
    }

    /**
     * Retrieve array of cart product ids
     *
     * @return array<int|string, int|null>
     */
    public function getQuoteProductIds(): array
    {
        $products = $this->getData('product_ids');
        if (is_null($products)) {
            $products = [];
            foreach ($this->getQuote()->getAllItems() as $item) {
                $productId = $item->getProductId();
                $products[$productId] = $productId;
            }
            $this->setData('product_ids', $products);
        }
        return $products;
    }

    /**
     * Get quote object associated with cart. By default it is current customer session quote
     *
     * @return Mage_Sales_Model_Quote
     */
    #[\Override]
    public function getQuote(): ?Mage_Sales_Model_Quote
    {
        if (!$this->hasData('quote')) {
            $this->setData('quote', $this->getCheckoutSession()->getQuote());
        }
        return $this->_getData('quote');
    }

    /**
     * Set quote object associated with the cart
     *
     * @return $this
     */
    #[\Override]
    public function setQuote(Mage_Sales_Model_Quote $quote): static
    {
        $this->setData('quote', $quote);
        return $this;
    }

    /**
     * Initialize cart quote state to be able use it on cart page
     *
     * @return $this
     */
    public function init(): static
    {
        $quote = $this->getQuote()->setCheckoutMethod('');

        if ($this->getCheckoutSession()->getCheckoutState() !== Mage_Checkout_Model_Session::CHECKOUT_STATE_BEGIN) {
            $quote->removeAllAddresses()->removePayment();
            $this->getCheckoutSession()->resetCheckout();
        }

        if (!$quote->hasItems()) {
            $quote->getShippingAddress()->setCollectShippingRates(false)
                ->removeAllShippingRates();
        }

        return $this;
    }

    /**
     * Convert order item to quote item
     *
     * @param Mage_Sales_Model_Order_Item $orderItem
     * @param float|null $qtyFlag if is null set product qty like in order
     * @return $this
     */
    public function addOrderItem(?Mage_Sales_Model_Order_Item $orderItem, ?float $qtyFlag = null): static
    {
        if (is_null($orderItem->getParentItem())) {
            $product = Mage::getModel('catalog/product')
                ->setStoreId(Mage::app()->getStore()->getId())
                ->load($orderItem->getProductId());
            if (!$product->getId()) {
                return $this;
            }

            $info = $orderItem->getProductOptionByCode('info_buyRequest');
            $info = new \Maho\DataObject($info);
            if (is_null($qtyFlag)) {
                $info->setQty($orderItem->getQtyOrdered());
            } else {
                $info->setQty(1);
            }

            $this->addProduct($product, $info);
        }
        return $this;
    }

    /**
     * Get product object based on requested product information
     */
    protected function _getProduct(int|Mage_Catalog_Model_Product $productInfo): Mage_Catalog_Model_Product
    {
        if ($productInfo instanceof Mage_Catalog_Model_Product) {
            return $productInfo;
        }
        return $this->_getService()->getProductById((int) $productInfo, (int) Mage::app()->getStore()->getId());
    }

    /**
     * Get request for product add to cart procedure
     * @param \Maho\DataObject|array<string, mixed>|float|int|string|null $requestInfo
     */
    protected function _getProductRequest(\Maho\DataObject|array|float|int|string|null $requestInfo): \Maho\DataObject
    {
        if ($requestInfo instanceof \Maho\DataObject) {
            $request = $requestInfo;
        } elseif (is_numeric($requestInfo)) {
            $request = new \Maho\DataObject(['qty' => $requestInfo]);
        } else {
            $request = new \Maho\DataObject($requestInfo);
        }

        return $request;
    }

    /**
     * Add a product to the cart of the session. PHP code calls it for a product that it selects by itself, so it
     * adds the product as it is, also a product that the storefront does not show (a gift, a fee). For a product
     * that the shopper names, use addRequestedProduct().
     *
     * @param   \Maho\DataObject|array<string, mixed>|int|float|numeric-string|null $requestInfo
     */
    #[\Override]
    public function addProduct(Mage_Catalog_Model_Product|int $productInfo, Maho\DataObject|array|string|int|float|null $requestInfo = null): static
    {
        $product = $this->_getProduct($productInfo);
        $request = $this->_getProductRequest($requestInfo);

        try {
            // The caller saves the cart with save()
            $this->_getService()->addProductUnchecked($this->getQuote(), $product, $request, false);
        } catch (Mage_Core_Exception $e) {
            // A message on the exception means that the product refused the buy request: the shopper fixes it on the product page
            if ($e->getMessages()) {
                $this->getCheckoutSession()->setRedirectUrl($product->hasOptionsValidationFail()
                    ? $product->getUrlModel()->getUrl($product, ['_query' => ['startcustomization' => 1]])
                    : $product->getProductUrl());
                if (!$e->getMessages(Mage_Core_Model_Message::NOTICE)) {
                    $this->getCheckoutSession()->setUseNotice(false);
                } elseif ($this->getCheckoutSession()->getUseNotice() === null) {
                    $this->getCheckoutSession()->setUseNotice();
                }
            }
            throw $e;
        }

        $this->getCheckoutSession()->setLastAddedProductId($product->getId());
        return $this;
    }

    /**
     * Add the product that the shopper names to the cart of the session, with the checks of
     * Mage_Checkout_Service_Cart::getRequestedProduct(). A variant goes to the cart as its configurable parent.
     *
     * @param array<mixed>|null $requestInfo
     * @throws Mage_Core_Exception
     */
    public function addRequestedProduct(int|Mage_Catalog_Model_Product $productInfo, ?array $requestInfo = null): static
    {
        $request = $this->_getProductRequest($requestInfo);
        $product = $this->_getService()->getRequestedProduct($this->getQuote(), $this->_getProduct($productInfo), $request);

        $this->addProduct($product, $request);

        return $this;
    }

    /**
     * Adding products to cart by ids
     *
     * @param list<int|string> $productIds
     * @return $this
     */
    public function addProductsByIds(array $productIds): static
    {
        $allAvailable = true;
        $allAdded     = true;

        if (!empty($productIds)) {
            foreach ($productIds as $productId) {
                $productId = (int) $productId;
                if (!$productId) {
                    continue;
                }
                $product = $this->_getProduct($productId);
                if ($product->isVisibleInCatalog()) {
                    try {
                        $this->_getService()->addProduct($this->getQuote(), $product, new \Maho\DataObject());
                    } catch (Exception) {
                        $allAdded = false;
                    }
                } else {
                    $allAvailable = false;
                }
            }

            if (!$allAvailable) {
                $this->getCheckoutSession()->addError(
                    Mage::helper('checkout')->__('Some of the requested products are unavailable.'),
                );
            }
            if (!$allAdded) {
                $this->getCheckoutSession()->addError(
                    Mage::helper('checkout')->__('Some of the requested products are not available in the desired quantity.'),
                );
            }
        }
        return $this;
    }

    /**
     * Returns suggested quantities for items.
     * Can be used to automatically fix user entered quantities before updating cart
     * so that cart contains valid qty values
     *
     * $data is an array of ($quoteItemId => (item info array with 'qty' key), ...)
     *
     * @param array<int, CartUpdateRow> $data the rows of the cart form by quote item ID
     * @return array<int, CartUpdateRow> the rows of $data with the suggested quantities
     */
    public function suggestItemsQty(array $data): array
    {
        foreach ($data as $itemId => $itemInfo) {
            if (!isset($itemInfo['qty'])) {
                continue;
            }
            $qty = (float) $itemInfo['qty'];
            if ($qty <= 0) {
                continue;
            }

            $quoteItem = $this->getQuote()->getVisibleItemById((int) $itemId);
            if (!$quoteItem) {
                continue;
            }

            $product = $quoteItem->getProduct();
            if (!$product) {
                continue;
            }

            $stockItem = $product->getStockItem();
            if (!$stockItem) {
                continue;
            }

            $data[$itemId]['before_suggest_qty'] = $qty;
            $data[$itemId]['qty'] = (float) $stockItem->suggestQty($qty);
        }

        return $data;
    }

    /**
     * Update cart items information
     *
     * @param array<int, CartUpdateRow> $data the rows of the cart form by quote item ID
     * @return $this
     */
    public function updateItems(array $data): static
    {
        Mage::dispatchEvent('checkout_cart_update_items_before', ['cart' => $this, 'info' => $data]);

        $messageFactory = Mage::getSingleton('core/message');
        $session = $this->getCheckoutSession();
        $qtyRecalculatedFlag = false;
        $qtyByItemId = [];
        foreach ($data as $itemId => $itemInfo) {
            $item = $this->getQuote()->getVisibleItemById((int) $itemId);
            if (!$item) {
                continue;
            }

            if (!empty($itemInfo['remove']) || (isset($itemInfo['qty']) && $itemInfo['qty'] == '0')) {
                $this->removeItem($itemId);
                continue;
            }

            $qty = isset($itemInfo['qty']) ? (float) $itemInfo['qty'] : 0;
            if ($qty > 0) {
                $qtyByItemId[(int) $itemId] = $qty;
                if (isset($itemInfo['before_suggest_qty']) && ($itemInfo['before_suggest_qty'] != $qty)) {
                    $qtyRecalculatedFlag = true;
                    $message = $messageFactory->notice(Mage::helper('checkout')->__('Quantity was recalculated from %d to %d', $itemInfo['before_suggest_qty'], $qty));
                    $session->addQuoteItemMessage((int) $item->getId(), $message);
                }
            }
        }
        if ($qtyByItemId) {
            $this->_getService()->updateItems($this->getQuote(), $qtyByItemId);
        }

        if ($qtyRecalculatedFlag) {
            $session->addNotice(
                Mage::helper('checkout')->__('Some products quantities were recalculated because of quantity increment mismatch'),
            );
        }

        Mage::dispatchEvent('checkout_cart_update_items_after', ['cart' => $this, 'info' => $data]);
        return $this;
    }

    /**
     * Remove item from cart
     */
    public function removeItem(int $itemId): static
    {
        try {
            $this->_getService()->removeItem($this->getQuote(), (int) $itemId);
        } catch (Mage_Core_Exception_NoSuchEntity|Mage_Core_Exception_Input) {
            // The cart has no such line, so the outcome is the same
        }
        return $this;
    }

    /**
     * Save cart
     *
     * @return $this
     */
    public function save(): static
    {
        Mage::dispatchEvent('checkout_cart_save_before', ['cart' => $this]);

        $this->getQuote()->getShippingAddress()->setCollectShippingRates();
        $this->_getService()->collectAndSave($this->getQuote());
        $this->getCheckoutSession()->setQuoteId($this->getQuote()->getId());
        /**
         * Cart save usually called after changes with cart items.
         */
        Mage::dispatchEvent('checkout_cart_save_after', ['cart' => $this]);
        return $this;
    }

    /**
     * Save cart (implement interface method)
     */
    #[\Override]
    public function saveQuote(): static
    {
        $this->save();
        return $this;
    }

    /**
     * Mark all quote items as deleted (empty shopping cart)
     *
     * @return $this
     */
    public function truncate(): static
    {
        $this->_getService()->truncate($this->getQuote());
        return $this;
    }

    /**
     * @return array<int, int|null>
     */
    public function getProductIds(): array
    {
        if ($this->_productIds === null) {
            $this->_productIds = [];
            if ($this->getSummaryQty() > 0) {
                foreach ($this->getQuote()->getAllItems() as $item) {
                    $this->_productIds[] = $item->getProductId();
                }
            }
            $this->_productIds = array_unique($this->_productIds);
        }
        return $this->_productIds;
    }

    /**
     * Get shopping cart items summary (includes config settings)
     */
    public function getSummaryQty(): float
    {
        $quoteId = Mage::getSingleton('checkout/session')->getQuoteId();

        //If there is no quote id in session trying to load quote
        //and get new quote id. This is done for cases when quote was created
        //not by customer (from backend for example).
        if (!$quoteId && Mage::getSingleton('customer/session')->isLoggedIn()) {
            Mage::getSingleton('checkout/session')->getQuote();
            $quoteId = Mage::getSingleton('checkout/session')->getQuoteId();
        }

        if ($quoteId && $this->_summaryQty === null) {
            if (Mage::getStoreConfig('checkout/cart_link/use_qty')) {
                $this->_summaryQty = (float) $this->getItemsQty();
            } else {
                $this->_summaryQty = (float) $this->getItemsCount();
            }
        }
        return (float) $this->_summaryQty;
    }

    /**
     * Get shopping cart items count
     *
     * @return int
     */
    public function getItemsCount(): int|float
    {
        return $this->getQuote()->getItemsCount() * 1;
    }

    /**
     * Get shopping cart summary qty
     */
    public function getItemsQty(): int|float
    {
        return $this->getQuote()->getItemsQty() * 1;
    }

    /**
     * Update item in shopping cart (quote)
     * $requestInfo - either qty (int) or buyRequest in form of array or \Maho\DataObject
     * $updatingParams - information on how to perform update, passed to Quote->updateItem() method
     *
     * @param int|float|numeric-string|array<string, mixed>|\Maho\DataObject|null $requestInfo
     * @param array<string, mixed>|\Maho\DataObject|null $updatingParams
     *
     * @see Mage_Sales_Model_Quote::updateItem()
     */
    public function updateItem(
        int $itemId,
        int|float|string|array|\Maho\DataObject|null $requestInfo = null,
        array|\Maho\DataObject|null $updatingParams = null,
    ): Mage_Sales_Model_Quote_Item {
        $item = $this->getQuote()->getVisibleItemById($itemId);
        if (!$item) {
            $this->getCheckoutSession()->setUseNotice(false);
            Mage::throwException(Mage::helper('checkout')->__('Quote item does not exist.'));
        }
        $productId = $item->getProduct()->getId();

        try {
            $result = $this->_getService()->reconfigureItem(
                $this->getQuote(),
                $itemId,
                $this->_getProductRequest($requestInfo),
                Mage_Checkout_Model_Actor::Customer,
                $updatingParams,
            );
        } catch (Mage_Core_Exception $e) {
            $this->getCheckoutSession()->setUseNotice(false);
            throw $e;
        }

        $this->getCheckoutSession()->setLastAddedProductId($productId);
        return $result;
    }
}
