<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Sales
 */

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoFrontendTestCase::class);

it('shows the guest order form when the theme removes the breadcrumbs', function (): void {
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('http://localhost/sales/guest/form'));
    $request->setRouteName('sales')->setControllerName('guest')->setActionName('form')->setDispatched(true);
    $response = new Mage_Core_Controller_Response_Http();
    Mage::app()->setRequest($request);
    Mage::app()->setResponse($response);
    Mage::app()->getLayout()->getUpdate()->addUpdate('<remove name="breadcrumbs"/>');

    // The layout cache key does not include the added update.
    $controller = new Mage_Sales_GuestController($request, $response);
    Mage::app()->getCache()->runWithout('layout', fn() => $controller->formAction());

    expect((string) $response->getBody())->toContain('id="oar_order_id"')
        ->and(Mage::app()->getLayout()->getBlock('breadcrumbs'))->toBeFalse();
});
