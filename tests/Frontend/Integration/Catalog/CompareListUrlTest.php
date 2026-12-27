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

/**
 * @param array<string, int|string> $post
 */
function cmplistController(string $method, string $action, string $query, array $post = []): Mage_Catalog_Product_CompareController
{
    $path = '/catalog/product_compare' . ($action === 'index' ? '' : '/' . $action);
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create($path . $query, $method, $post));
    $request->setPathInfo($path);
    $request->setRouteName('catalog')
        ->setControllerName('product_compare')
        ->setActionName($action)
        ->setControllerModule('Mage_Catalog')
        ->setDispatched(true);
    Mage::app()->setRequest($request);

    $controller = new Mage_Catalog_Product_CompareController($request, new Mage_Core_Controller_Response_Http());
    Mage::dispatchEvent('controller_action_predispatch', ['controller_action' => $controller]);

    return $controller;
}

function cmplistCompareCount(): int
{
    return (int) Mage::getResourceModel('catalog/product_compare_item_collection')
        ->setVisitorId((int) Mage::getSingleton('log/visitor')->getId())
        ->getSize();
}

function cmplistEnabledProductId(): int
{
    return (int) Mage::getModel('catalog/product')->getCollection()
        ->addAttributeToFilter('status', Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setPageSize(1)
        ->getFirstItem()
        ->getId();
}

beforeEach(function (): void {
    // The session models keep their data in $_SESSION, which Mage::reset() does not clear
    $_SESSION = [];
    Mage::unregister(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
    $session = new Session(new MockArraySessionStorage());
    $session->start();
    Mage::register(Mage_Core_Model_Session_Abstract::REGISTRY_KEY, $session);

    Mage::app()->setCurrentStore(Mage::app()->getDefaultStoreView());
    Mage::app()->getStore()->setConfig('catalog/recently_products/enabled_product_compare', '1');
    Mage::app()->getStore()->setConfig('system/log/enable_log', '2');
    Mage::app()->addEventArea('frontend');
    Mage::getSingleton('customer/session')->logout();
    Mage::getSingleton('catalog/session')->getMessages(true);
    Mage::getSingleton('core/session')->getMessages(true);
});

afterEach(function (): void {
    $_SESSION = [];
});

it('does not add the products of the items parameter to the comparison list on GET', function (): void {
    $productId = cmplistEnabledProductId();
    expect($productId)->toBeGreaterThan(0);

    $controller = cmplistController('GET', 'index', '?items=' . $productId);
    $controller->dispatch('index');

    expect(cmplistCompareCount())->toBe(0);
    expect($controller->getResponse()->isRedirect())->toBeFalse();
});

it('builds a comparison list URL without the items parameter', function (): void {
    $productId = cmplistEnabledProductId();
    $add = cmplistController('POST', 'add', '', [
        'product' => $productId,
        'form_key' => Mage::getSingleton('core/session')->getFormKey(),
    ]);
    $add->dispatch('add');
    expect(cmplistCompareCount())->toBeGreaterThan(0);

    $helper = new Mage_Catalog_Helper_Product_Compare();
    $url = $helper->getListUrl();

    expect($url)->toContain('catalog/product_compare');
    expect($url)->not->toMatch('#[/?&]items[/=]#');
});
