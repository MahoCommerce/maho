<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\Routing\ControllerDispatcher;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

uses(Tests\MahoBackendTestCase::class);

/**
 * A route can linger in the compiled matcher after its module is disabled in
 * app/etc/modules/*.xml (the compiled table only refreshes on `composer
 * dump-autoload`). The dispatcher must treat such routes as a miss and let the
 * router fall through to the no-route handler, rather than instantiating a
 * controller whose module config never loaded. See issue #1053.
 */

describe('Disabled module routes do not dispatch', function () {
    it('returns false for a route whose module is not enabled', function () {
        $dispatcher = new ControllerDispatcher();
        $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/'));
        $response = new Mage_Core_Controller_Response_Http();

        // Valid, dispatchable controller + action so the only reason dispatch can
        // fail is the module-enabled guard, not class/action resolution.
        $params = [
            '_maho_controller' => Mage_Cms_IndexController::class,
            '_maho_action' => 'indexAction',
            '_maho_module' => 'Maho_NotInstalledModule',
            '_maho_controller_name' => 'index',
            '_maho_front_name' => 'cms',
            '_maho_area' => 'frontend',
        ];

        expect($dispatcher->dispatch($params, $request, $response))->toBeFalse();
        expect($request->isDispatched())->toBeFalse();
    });
});

/**
 * The legacy path and the forward path resolve the controller from the compiled
 * `controllerLookup`, which names the controller of a module disabled after the
 * last `composer dump-autoload`. Such a path must be a miss too.
 */
function disabledModuleRequest(string $pathInfo): Mage_Core_Controller_Request_Http
{
    $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/'));
    $request->setPathInfo($pathInfo);
    return $request;
}

describe('Disabled module controllers are not resolved from the compiled lookup', function () {
    it('dispatches the legacy path while the module is enabled', function () {
        $request = disabledModuleRequest('/tag/product/nonexistentAction');

        (new ControllerDispatcher())->dispatchLegacyPath($request, new Mage_Core_Controller_Response_Http());

        // The path was resolved to Mage_Tag_ProductController; dispatch bailed at hasAction().
        expect($request->getModuleName())->toBe('tag');
        expect($request->getControllerName())->toBe('product');
    });

    it('dispatches the legacy path of an enabled module while another module is disabled', function () {
        Mage::getConfig()->setNode('modules/Mage_Tag/active', 'false');
        $request = disabledModuleRequest('/catalog/index/nonexistentAction');

        (new ControllerDispatcher())->dispatchLegacyPath($request, new Mage_Core_Controller_Response_Http());

        expect($request->getModuleName())->toBe('catalog');
        expect($request->getControllerName())->toBe('index');
    });

    // Last: without the fix these tests run a real action and start a session.
    it('returns false on the forward path once the module is disabled', function () {
        Mage::getConfig()->setNode('modules/Mage_Tag/active', 'false');
        $request = disabledModuleRequest('/');
        $request->setModuleName('tag');
        $request->setControllerName('product');
        $request->setActionName('list');

        $result = (new ControllerDispatcher())->dispatchForward($request, new Mage_Core_Controller_Response_Http());

        expect($result)->toBeFalse();
        expect($request->isDispatched())->toBeFalse();
    });

    it('returns false on the legacy path once the module is disabled', function () {
        Mage::getConfig()->setNode('modules/Mage_Tag/active', 'false');
        $request = disabledModuleRequest('/tag/product/list');

        $result = (new ControllerDispatcher())->dispatchLegacyPath($request, new Mage_Core_Controller_Response_Http());

        expect($result)->toBeFalse();
        expect($request->getModuleName())->toBeNull();
        expect($request->isDispatched())->toBeFalse();
    });
});
