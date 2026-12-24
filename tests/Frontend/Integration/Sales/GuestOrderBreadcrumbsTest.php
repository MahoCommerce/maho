<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoFrontendTestCase::class);

/**
 * The guest order page of $action, as the customer gets it. The layout cache is off, because $themeUpdate is not in its key.
 *
 * @param 'form'|'view' $action
 * @param array<string, string> $cookies
 */
function guestBreadcrumbsPage(string $action, string $themeUpdate = '', array $cookies = []): string
{
    $request = new Mage_Core_Controller_Request_Http(
        SymfonyRequest::create("http://localhost/sales/guest/{$action}", cookies: $cookies),
    );
    $request->setRouteName('sales')->setControllerName('guest')->setActionName($action)->setDispatched(true);
    $response = new Mage_Core_Controller_Response_Http();
    Mage::app()->setRequest($request);
    Mage::app()->setResponse($response);
    Mage::app()->getLayout()->getUpdate()->addUpdate($themeUpdate);

    $controller = new Mage_Sales_GuestController($request, $response);
    Mage::app()->getCache()->runWithout('layout', fn() => $controller->{"{$action}Action"}());
    return (string) $response->getBody();
}

it('adds the breadcrumbs of the guest order form', function (): void {
    expect(guestBreadcrumbsPage('form'))->toContain('id="oar_order_id"')
        ->and(array_keys(Mage::app()->getLayout()->getBlock('breadcrumbs')->getCrumbs()))->toBe(['home', 'cms_page']);
});

it('shows the guest order form when the theme removes the breadcrumbs', function (): void {
    expect(guestBreadcrumbsPage('form', '<remove name="breadcrumbs"/>'))->toContain('id="oar_order_id"')
        ->and(Mage::app()->getLayout()->getBlock('breadcrumbs'))->toBeFalse();
});

it('shows the order of a guest when the theme removes the breadcrumbs', function (): void {
    $order = Mage::getModel('sales/order')->setIncrementId('GUEST-VIEW-' . uniqid())->setStoreId(1)->setCustomerIsGuest()->setIsVirtual()
        ->setState(Mage_Sales_Model_Order::STATE_NEW)->setStatus('pending')->setOrderCurrencyCode('USD')->setBaseCurrencyCode('USD');
    $order->setBillingAddress(Mage::getModel('sales/order_address')->setData(['lastname' => 'Guest', 'country_id' => 'US']));
    $order->setPayment(Mage::getModel('sales/order_payment')->setMethod('checkmo'));
    $order->save();
    $cookie = base64_encode($order->getProtectCode() . ':' . $order->getIncrementId());

    expect(guestBreadcrumbsPage('view', '<remove name="breadcrumbs"/>', ['guest-view' => $cookie]))->toContain("Order #{$order->getIncrementId()}");
});
