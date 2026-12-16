<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Checkout
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * When the customer accounts are per website, the storefront of one website does not know an account of another
 * website. The cart service and the order service keep the cart of a customer in a store view of its own website,
 * for every caller: the storefront, the admin, the API and the CLI.
 */

const CUSTOMER_WEBSITE_CART_CODE = 'cart_customer_website';

function customerWebsiteCartSetSharing(int $scope): void
{
    foreach (Mage::app()->getStores(true) as $store) {
        $store->setConfig(Mage_Customer_Model_Config_Share::XML_PATH_CUSTOMER_ACCOUNT_SHARE, (string) $scope);
    }
}

beforeEach(function (): void {
    $this->previousSharing = (int) Mage::getStoreConfig(Mage_Customer_Model_Config_Share::XML_PATH_CUSTOMER_ACCOUNT_SHARE);
    createPriceWebsite(CUSTOMER_WEBSITE_CART_CODE, 95);
    // The configuration in memory has no node for a store that the test created, as after a store save in the admin
    Mage::getConfig()->reinit();
    Mage::app()->reinitStores();
    $this->store = Mage::app()->getStore(CUSTOMER_WEBSITE_CART_CODE);
    customerWebsiteCartSetSharing(Mage_Customer_Model_Config_Share::SHARE_WEBSITE);
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());

    $this->defaultStoreId = (int) Mage::app()->getDefaultStoreView()->getId();
    $this->service = Mage::getService('checkout/cart');
    $this->customer = Mage::getModel('customer/customer')
        ->setWebsiteId((int) $this->store->getWebsiteId())
        ->setStoreId((int) $this->store->getId())
        ->setGroupId(1)
        ->setFirstname('Website')
        ->setLastname('Cart')
        ->setEmail('website-cart-' . bin2hex(random_bytes(4)) . '@example.com');
    $this->customer->save();
    $this->carts = [];
});

afterEach(function (): void {
    foreach ($this->carts as $cart) {
        $cart->delete();
    }
    $this->customer->delete();
    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
    deletePriceWebsite(CUSTOMER_WEBSITE_CART_CODE);
    customerWebsiteCartSetSharing($this->previousSharing);
});

it('refuses a cart of the customer in a store view of another website', function (): void {
    expect(fn() => $this->service->create((int) $this->customer->getId(), $this->defaultStoreId))
        ->toThrow(Mage_Core_Exception::class, 'This customer account cannot be used in this store.');
});

it('creates the cart of the customer in a store view of its own website', function (): void {
    $this->carts[] = $cart = $this->service->create((int) $this->customer->getId(), (int) $this->store->getId());

    expect((int) $cart->getStoreId())->toBe((int) $this->store->getId())
        ->and((int) $cart->getCustomerId())->toBe((int) $this->customer->getId());
});

it('creates a guest cart in each website', function (): void {
    $this->carts[] = $cart = $this->service->create(null, $this->defaultStoreId);

    expect((int) $cart->getStoreId())->toBe($this->defaultStoreId);
});

it('creates the cart of the customer in each website when one account serves all websites', function (): void {
    customerWebsiteCartSetSharing(Mage_Customer_Model_Config_Share::SHARE_GLOBAL);

    $this->carts[] = $cart = $this->service->create((int) $this->customer->getId(), $this->defaultStoreId);

    expect((int) $cart->getStoreId())->toBe($this->defaultStoreId);
});

it('refuses to give a cart of another website to the customer', function (): void {
    $this->carts[] = $cart = $this->service->create(null, $this->defaultStoreId);

    expect(fn() => $this->service->assignCustomer($cart, $this->customer))
        ->toThrow(Mage_Core_Exception::class, 'This customer account cannot be used in this store.');
});

it('refuses to find or create the cart of the customer in a store view of another website', function (): void {
    expect(fn() => $this->service->getForCustomer((int) $this->customer->getId(), $this->defaultStoreId))
        ->toThrow(Mage_Core_Exception::class, 'This customer account cannot be used in this store.');
});

it('merges a guest cart of the website of the customer into the cart of the customer', function (): void {
    $this->carts[] = $guestCart = $this->service->create(null, (int) $this->store->getId());
    Mage::app()->setCurrentStore($this->store);

    $this->carts[] = $cart = $this->service->merge((string) $guestCart->getData('masked_quote_id'), (int) $this->customer->getId());

    expect((int) $cart->getStoreId())->toBe((int) $this->store->getId())
        ->and((int) $cart->getCustomerId())->toBe((int) $this->customer->getId());
});

it('refuses to merge a guest cart of another website into the cart of the customer', function (): void {
    $this->carts[] = $guestCart = $this->service->create(null, $this->defaultStoreId);
    Mage::app()->setCurrentStore($this->store);

    expect(fn() => $this->service->merge((string) $guestCart->getData('masked_quote_id'), (int) $this->customer->getId()))
        ->toThrow(Mage_Core_Exception_NoSuchEntity::class, 'Guest cart not found');
});

it('gives the default store view of the website of the customer for a store view of another website', function (): void {
    $service = Mage::getService('customer/customer');

    expect($service->getStoreIdFor($this->customer, $this->defaultStoreId))->toBe((int) $this->store->getId())
        ->and($service->getStoreIdFor($this->customer, (int) $this->store->getId()))->toBe((int) $this->store->getId())
        ->and($service->getAccountStoreIds($this->customer))->toBe([(int) $this->store->getId()]);

    customerWebsiteCartSetSharing(Mage_Customer_Model_Config_Share::SHARE_GLOBAL);

    expect($service->getStoreIdFor($this->customer, $this->defaultStoreId))->toBe($this->defaultStoreId)
        ->and($service->getAccountStoreIds($this->customer))->toBeNull();
});

it('refuses the order of a cart whose customer cannot use its store', function (): void {
    // A cart that an older version created before the check
    customerWebsiteCartSetSharing(Mage_Customer_Model_Config_Share::SHARE_GLOBAL);
    $this->carts[] = $cart = $this->service->create((int) $this->customer->getId(), $this->defaultStoreId);
    customerWebsiteCartSetSharing(Mage_Customer_Model_Config_Share::SHARE_WEBSITE);

    $quote = Mage::getModel('sales/quote')->loadByIdWithoutStore((int) $cart->getId());

    expect(fn() => Mage::getService('sales/order')->place($quote))
        ->toThrow(Mage_Core_Exception::class, 'This customer account cannot be used in this store.');
});
