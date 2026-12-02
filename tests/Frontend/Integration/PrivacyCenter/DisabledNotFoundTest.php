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

/**
 * Send a GET request for $path through the dispatch loop of the front controller and return the response.
 */
function privacyCenterDispatch(string $path): Mage_Core_Controller_Response_Http
{
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create($path, 'GET'));
    $response = new Mage_Core_Controller_Response_Http();
    Mage::app()->setRequest($request);
    Mage::app()->setResponse($response);
    $request->setPathInfo()->setDispatched(false);

    $front = Mage::app()->getFrontController();
    (fn() => $this->_runDispatchLoop($request))->call($front);

    return $response;
}

describe('Privacy Center pages when the module is off', function () {
    beforeEach(function () {
        // The session models would otherwise name a PHP session that another suite already started in this process
        Mage::unregister(Mage_Core_Model_Session_Abstract::REGISTRY_KEY);
        $session = new Session(new MockArraySessionStorage());
        $session->start();
        Mage::register(Mage_Core_Model_Session_Abstract::REGISTRY_KEY, $session);

        $this->store = Mage::app()->getStore();
        $this->before = $this->store->getConfig('privacy/general/enabled');
        $this->store->setConfig('privacy/general/enabled', '0');
        $this->previousRequest = Mage::app()->getRequest();
        $this->previousResponse = Mage::app()->getResponse();
    });

    afterEach(function () {
        $this->store->setConfig('privacy/general/enabled', $this->before);
        Mage::app()->setRequest($this->previousRequest);
        Mage::app()->setResponse($this->previousResponse);
        Mage::app()->getFrontController()->setAction(null);
    });

    it('answers the request form with the page not found', function () {
        expect(privacyCenterDispatch('/privacy/request')->getHttpResponseCode())->toBe(404);
    });

    it('answers the account pages with the page not found', function () {
        expect(privacyCenterDispatch('/privacy/account')->getHttpResponseCode())->toBe(404);
    });
});
