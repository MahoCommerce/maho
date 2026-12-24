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
 * The guest order form, as the page that the customer gets.
 */
function guestBreadcrumbsForm(string $themeUpdate = ''): string
{
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('http://localhost/sales/guest/form'));
    $request->setRouteName('sales')->setControllerName('guest')->setActionName('form')->setDispatched(true);
    $response = new Mage_Core_Controller_Response_Http();
    Mage::app()->setRequest($request);
    Mage::app()->setResponse($response);
    Mage::app()->getLayout()->getUpdate()->addUpdate($themeUpdate);

    new Mage_Sales_GuestController($request, $response)->formAction();
    return (string) $response->getBody();
}

it('adds the breadcrumbs of the guest order form', function (): void {
    expect(guestBreadcrumbsForm())->toContain('id="oar_order_id"')
        ->and(array_keys(Mage::app()->getLayout()->getBlock('breadcrumbs')->getCrumbs()))->toBe(['home', 'cms_page']);
});

it('shows the guest order form when the theme removes the breadcrumbs', function (): void {
    expect(guestBreadcrumbsForm('<remove name="breadcrumbs"/>'))->toContain('id="oar_order_id"')
        ->and(Mage::app()->getLayout()->getBlock('breadcrumbs'))->toBeFalse();
});
