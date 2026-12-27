<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

uses(Tests\MahoFrontendTestCase::class);

function wlfkCreateCustomer(): Mage_Customer_Model_Customer
{
    $customer = Mage::getModel('customer/customer')
        ->setWebsiteId(Mage::app()->getStore()->getWebsiteId())
        ->setStore(Mage::app()->getStore())
        ->setEmail('wishlist-' . uniqid() . '@example.com')
        ->setFirstname('Wishlist')
        ->setLastname('Tester')
        ->setForceConfirmed()
        ->setPassword('SomePassword123!');
    $customer->save();
    return $customer;
}

function wlfkRequest(string $controller, string $action, array $post): Mage_Core_Controller_Request_Http
{
    $request = new Mage_Core_Controller_Request_Http(
        SymfonyRequest::create('/wishlist/' . $controller . '/' . $action, 'POST', $post),
    );
    $request->setRouteName('wishlist')
        ->setControllerName($controller)
        ->setActionName($action)
        ->setDispatched(true);
    Mage::app()->setRequest($request);
    return $request;
}

function wlfkMessageCount(): int
{
    return Mage::getSingleton('checkout/session')->getMessages()->count()
        + Mage::getSingleton('customer/session')->getMessages()->count()
        + Mage::getSingleton('wishlist/session')->getMessages()->count()
        + Mage::getSingleton('catalog/session')->getMessages()->count();
}

beforeEach(function (): void {
    Mage::unregister(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    Mage::register(Mage_Core_Model_Session_Abstract::REGISTRY_KEY, $session);
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
    Mage::getSingleton('customer/session')->logout();
    $this->customer = wlfkCreateCustomer();
    $this->otherCustomer = null;
    Mage::getSingleton('customer/session')->setCustomer($this->customer);
    foreach (['core/session', 'checkout/session', 'customer/session', 'wishlist/session', 'catalog/session'] as $type) {
        Mage::getSingleton($type)->getMessages(true);
    }
});

afterEach(function (): void {
    Mage::register('isSecureArea', true, true);
    $this->otherCustomer?->delete();
    $this->customer->delete();
    Mage::unregister('isSecureArea');
    Mage::getSingleton('customer/session')->logout();
});

it('refuses to move a cart item to the wishlist without a form key', function (): void {
    $request = wlfkRequest('index', 'fromcart', ['item' => 999999]);
    $controller = new Mage_Wishlist_IndexController($request, new Mage_Core_Controller_Response_Http());

    $controller->dispatch('fromcart');

    expect($controller->getResponse()->isRedirect())->toBeTrue();
    expect(wlfkMessageCount())->toBe(0);
});

it('refuses to update wishlist item options without a form key', function (): void {
    $request = wlfkRequest('index', 'updateItemOptions', ['product' => 999999, 'id' => 999999]);
    $controller = new Mage_Wishlist_IndexController($request, new Mage_Core_Controller_Response_Http());

    $controller->dispatch('updateItemOptions');

    expect($controller->getResponse()->isRedirect())->toBeTrue();
    expect(wlfkMessageCount())->toBe(0);
});

it('refuses to add a shared wishlist item to the cart without a form key', function (): void {
    $request = wlfkRequest('shared', 'cart', ['item' => 999999, 'code' => 'nope']);
    $controller = new Mage_Wishlist_SharedController($request, new Mage_Core_Controller_Response_Http());

    $controller->dispatch('cart');

    expect($controller->getResponse()->isRedirect())->toBeTrue();
    expect(wlfkMessageCount())->toBe(0);
    expect(Mage::getSingleton('core/session')->getMessages()->getLastAddedMessage()?->getText())
        ->toBe('Invalid form key. Please refresh the page.');
});

it('refuses to add an item that belongs to another wishlist than the shared one', function (): void {
    $product = Mage::getModel('catalog/product')->getCollection()
        ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setPageSize(1)
        ->getFirstItem();
    $ownerWishlist = Mage::getModel('wishlist/wishlist')->loadByCustomer($this->customer, true);
    $item = $ownerWishlist->addNewItem($product);
    $ownerWishlist->setShared()->save();

    $this->otherCustomer = wlfkCreateCustomer();
    $sharedWishlist = Mage::getModel('wishlist/wishlist')->loadByCustomer($this->otherCustomer, true);
    $sharedWishlist->setShared()->save();

    Mage::getSingleton('customer/session')->logout();
    $request = wlfkRequest('shared', 'cart', [
        'item' => $item->getId(),
        'code' => $sharedWishlist->getSharingCode(),
        'form_key' => Mage::getSingleton('core/session')->getFormKey(),
    ]);
    $controller = new Mage_Wishlist_SharedController($request, new Mage_Core_Controller_Response_Http());

    $controller->dispatch('cart');

    expect($controller->getResponse()->isRedirect())->toBeTrue();
    expect((int) Mage::getSingleton('checkout/session')->getQuote()->getItemsCount())->toBe(0);
});

it('refuses to add every shared wishlist item to the cart without a form key', function (): void {
    $request = wlfkRequest('shared', 'allcart', ['code' => 'nope']);
    $controller = new Mage_Wishlist_SharedController($request, new Mage_Core_Controller_Response_Http());

    $controller->dispatch('allcart');

    expect($controller->getResponse()->isRedirect())->toBeTrue();
    expect(wlfkMessageCount())->toBe(0);
});
