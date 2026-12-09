<?php

/**
 * SPDX-FileCopyrightText: 2024-2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2020-2024 The OpenMage Contributors <https://openmage.org>
 * SPDX-FileCopyrightText: 2006-2020 Magento, Inc. <https://magento.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Wishlist
 */

declare(strict_types=1);

class Mage_Wishlist_SharedController extends Mage_Wishlist_Controller_Abstract
{
    /**
     * Retrieve wishlist instance by requested code
     *
     * @return Mage_Wishlist_Model_Wishlist|false
     */
    #[\Override]
    protected function _getWishlist(): Mage_Wishlist_Model_Wishlist|false
    {
        $code = (string) $this->getRequest()->getParam('code');
        try {
            $wishlist = Mage::getService('wishlist/wishlist')->getByCode($code, (int) Mage::app()->getStore()->getId());
        } catch (Mage_Core_Exception_NoSuchEntity) {
            return false;
        }

        Mage::getSingleton('checkout/session')->setSharedWishlist($code);

        return $wishlist;
    }

    /**
     * Shared wishlist view page
     */
    #[Maho\Config\Route('/wishlist/shared', name: 'wishlist.shared.index', methods: ['GET'])]
    public function indexAction(): void
    {
        $wishlist   = $this->_getWishlist();
        if (!$wishlist) {
            $this->norouteAction();
            return;
        }
        $customerId = Mage::getSingleton('customer/session')->getCustomerId();

        if ($wishlist->getCustomerId() && $wishlist->getCustomerId() == $customerId) {
            $this->_redirectUrl(Mage::helper('wishlist')->getListUrl($wishlist->getId() === null ? null : (int) $wishlist->getId()));
            return;
        }

        Mage::register('shared_wishlist', $wishlist);

        $this->loadLayout();
        $this->_initLayoutMessages('checkout/session');
        $this->_initLayoutMessages('wishlist/session');
        $this->renderLayout();
    }

    /**
     * Add every shared wishlist item to the shopping cart
     */
    #[\Override]
    #[Maho\Config\Route('/wishlist/shared/allcart', name: 'wishlist.shared.allcart', methods: ['POST'])]
    public function allcartAction(): void
    {
        parent::allcartAction();
    }

    /**
     * Add shared wishlist item to shopping cart
     *
     * If Product has required options - redirect
     * to product view page with message about needed defined required options
     */
    #[Maho\Config\Route('/wishlist/shared/cart', name: 'wishlist.shared.cart', methods: ['POST'])]
    public function cartAction(): static
    {
        $itemId = (int) $this->getRequest()->getParam('item');
        $code = $this->getRequest()->getParam('code');
        $redirectUrl = Mage::getUrl('*/*/index', ['code' => $code]);

        $service = Mage::getService('wishlist/wishlist');
        try {
            $wishlist = $service->getByCode((string) $code, (int) Mage::app()->getStore()->getId());
            $item = $service->getItem($wishlist, $itemId);
        } catch (Mage_Core_Exception_NoSuchEntity) {
            return $this->_redirectUrl($redirectUrl);
        }

        /** @var Mage_Wishlist_Model_Session $session */
        $session    = Mage::getSingleton('wishlist/session');
        $cart       = Mage::getSingleton('checkout/cart');

        try {
            $service->moveToCart($wishlist, $item, $cart->getQuote(), keepItem: true);
            $cart->save();
            Mage::getSingleton('checkout/session')->setLastAddedProductId((int) $item->getProductId());

            if (Mage::helper('checkout/cart')->getShouldRedirectToCart()) {
                $redirectUrl = Mage::helper('checkout/cart')->getCartUrl();
            }
        } catch (Mage_Core_Exception $e) {
            if ($e->getCode() == Mage_Wishlist_Model_Item::EXCEPTION_CODE_NOT_SPECIFIED_PRODUCT) {
                if (!$wishlist->getItemsCount()) {
                    $redirectUrl = Mage::helper('checkout/cart')->getCartUrl();
                    $session = Mage::getSingleton('catalog/session');
                }
                $message = Mage::helper('wishlist')->__('Cannot add the selected product to shopping cart because the product was removed from the wishlist');
                $session->addNotice($message);
            } elseif ($e->getMessages(Mage_Core_Model_Message::NOTICE)) {
                // A notice asks for an option that the shopper chooses on the product page
                Mage::getSingleton('catalog/session')->addNotice($e->getMessage());
                $redirectUrl = $item->getProductUrl();
            } else {
                $session->addError($e->getMessage());
            }
        } catch (Exception $e) {
            $session->addException($e, Mage::helper('wishlist')->__('Cannot add item to shopping cart'));
        }

        return $this->_redirectUrl($redirectUrl);
    }
}
