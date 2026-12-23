<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

uses(Tests\MahoFrontendTestCase::class);

it('adds only the selected parent items of an order to the cart, by item id', function (): void {
    Mage::unregister(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    Mage::register(Mage_Core_Model_Session_Abstract::REGISTRY_KEY, $session);
    // The action only reads the customer id, so no customer record is necessary
    Mage::getSingleton('customer/session')->setData('customer_id', 999999999);

    $spy = new class {
        public string $sql = '';

        public function record(\Maho\Event\Observer $observer): void
        {
            $this->sql = (string) $observer->getData('order_item_collection')->getSelect();
        }
    };
    Mage::register('_singleton/cart_addgroup_spy', $spy);
    (function (): void {
        $this->_events['global']['sales_order_item_collection_load_after'] = ['observers' => [
            'cart_addgroup_spy' => ['type' => 'singleton', 'model' => 'cart_addgroup_spy', 'method' => 'record'],
        ]];
    })->call(Mage::app());

    $request = new Mage_Core_Controller_Request_Http(
        SymfonyRequest::create('/checkout/cart/addgroup', 'POST', ['order_items' => [999999999]]),
    );
    $request->setRouteName('checkout')->setControllerName('cart')->setActionName('addgroup')->setDispatched(true);
    Mage::app()->setRequest($request);

    try {
        new Mage_Checkout_CartController($request, new Mage_Core_Controller_Response_Http())->addgroupAction();

        // A child line has its own price, so it must never go to the cart without its parent
        expect($spy->sql)->toMatch('/parent_item_id\W+IS NULL/i')
            ->toMatch('/ORDER BY\W+(main_table\W+)?item_id\W+ASC/i');
    } finally {
        Mage::getSingleton('checkout/session')->getQuote()->delete();
        // The session data stays for the next test file, and getCustomerId() reads this id first
        Mage::getSingleton('customer/session')->unsetData('customer_id');
    }
});
