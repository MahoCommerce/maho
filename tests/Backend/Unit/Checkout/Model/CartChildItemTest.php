<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The cart shows only top-level items. The child items of a bundle or a configurable product are in the quote
 * too, and no cart path changes, removes or moves them alone.
 */
beforeEach(function (): void {
    $this->quote = $this->getMockBuilder(Mage_Sales_Model_Quote::class)
        ->onlyMethods(['getItemById', 'removeItem'])
        ->getMock();
    // Super mode skips the stock check observer, which loads the products
    $this->quote->setIsSuperMode(true)->setCustomerId(5);

    $item = function (int $itemId): Mage_Sales_Model_Quote_Item {
        $item = Mage::getModel('sales/quote_item')->setQuote($this->quote);
        $item->setId($itemId)->setProductId(10 + $itemId)->setData('qty', 1)
            ->setData('product', Mage::getModel('catalog/product'));
        return $item;
    };
    // The parent declares no qty for the child, so only the cart decides whether the qty changes
    $this->parent = $item(1);
    $this->child = $item(2);
    $this->child->setParentItem($this->parent)->setParentItemId(1);

    $items = [1 => $this->parent, 2 => $this->child];
    $this->quote->method('getItemById')->willReturnCallback(fn(?int $id) => $items[(int) $id] ?? null);

    $this->cart = Mage::getModel('checkout/cart')->setQuote($this->quote);
});

describe('Mage_Checkout_Model_Cart', function () {
    it('returns only top-level items as cart lines', function (): void {
        expect($this->cart->getVisibleItemById(1))->toBe($this->parent)
            ->and($this->cart->getVisibleItemById('1'))->toBe($this->parent)
            ->and($this->cart->getVisibleItemById(2))->toBeNull()
            ->and($this->cart->getVisibleItemById('2x'))->toBeNull()
            ->and($this->cart->getVisibleItemById(99))->toBeNull()
            ->and($this->quote->getVisibleItemById(2))->toBeNull();
    });

    it('ignores the qty of a child item in the cart form', function (): void {
        $this->cart->updateItems($this->cart->suggestItemsQty([2 => ['qty' => '50']]));

        expect($this->child->getQty())->toBe(1.0);
    });

    it('does not remove a child item alone', function (): void {
        $this->quote->expects($this->never())->method('removeItem');

        $this->cart->updateItems([2 => ['remove' => '1']]);
        $this->cart->updateItems([2 => ['qty' => '0']]);
        $this->cart->removeItem(2);
    });

    it('refuses to reconfigure a child item', function (): void {
        expect(fn() => $this->cart->updateItem(2, ['qty' => 50]))
            ->toThrow(Mage_Core_Exception::class, Mage::helper('checkout')->__('Quote item does not exist.'));
    });
});

describe('Mage_Checkout_Service_Cart', function () {
    it('refuses a child item', function (Closure $call): void {
        expect(fn() => $call(Mage::getService('checkout/cart'), $this->quote))->toThrow(Mage_Core_Exception_NoSuchEntity::class);
        expect($this->child->getQty())->toBe(1.0);
    })->with([
        'updateItem' => [fn(Mage_Checkout_Service_Cart $service, Mage_Sales_Model_Quote $quote) => $service->updateItem($quote, 2, 50.0)],
        'updateItems' => [fn(Mage_Checkout_Service_Cart $service, Mage_Sales_Model_Quote $quote) => $service->updateItems($quote, [2 => 50.0])],
        'removeItem' => [fn(Mage_Checkout_Service_Cart $service, Mage_Sales_Model_Quote $quote) => $service->removeItem($quote, 2)],
        'setCustomPrice' => [fn(Mage_Checkout_Service_Cart $service, Mage_Sales_Model_Quote $quote) => $service->setCustomPrice($quote, 2, 1.0, Mage_Checkout_Model_Actor::Staff)],
        'reconfigureItem' => [fn(Mage_Checkout_Service_Cart $service, Mage_Sales_Model_Quote $quote) => $service->reconfigureItem($quote, 2, new \Maho\DataObject(['qty' => 1]))],
    ]);
});

describe('Move to wishlist', function () {
    it('does not move a child item from the cart form', function (): void {
        $this->quote->expects($this->never())->method('removeItem');
        $wishlist = $this->getMockBuilder(Mage_Wishlist_Model_Wishlist::class)
            ->onlyMethods(['addNewItem', 'save'])
            ->getMock();
        $wishlist->expects($this->never())->method('addNewItem');
        $wishlist->expects($this->never())->method('save');

        $subject = $this->getMockBuilder(Mage_Wishlist_Model_Observer::class)
            ->onlyMethods(['_getWishlist'])
            ->getMock();
        $subject->method('_getWishlist')->willReturn($wishlist);

        $event = new \Maho\Event(['cart' => $this->cart, 'info' => [2 => ['wishlist' => '1', 'qty' => '5'], '2x' => ['wishlist' => '1']]]);
        $observer = new \Maho\Event\Observer();
        $observer->setEvent($event);

        expect($subject->processCartUpdateBefore($observer))->toBe($subject);
    });

    it('does not move a child item with the wishlist service', function (): void {
        $this->quote->expects($this->never())->method('removeItem');
        $wishlist = $this->getMockBuilder(Mage_Wishlist_Model_Wishlist::class)
            ->onlyMethods(['addNewItem', 'save'])
            ->getMock();
        $wishlist->expects($this->never())->method('addNewItem');

        expect(fn() => Mage::getService('wishlist/wishlist')->moveFromCart($wishlist, $this->quote, 2))
            ->toThrow(Mage_Core_Exception_NoSuchEntity::class);
    });
});
