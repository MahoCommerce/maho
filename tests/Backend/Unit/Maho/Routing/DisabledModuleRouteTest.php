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

    it('resolves no controller on the forward path once the module is disabled', function () {
        Mage::getConfig()->setNode('modules/Mage_Tag/active', 'false');
        $request = disabledModuleRequest('/');
        $request->setModuleName('tag');
        $request->setControllerName('product');
        $request->setActionName('nonexistentAction');

        $resolve = new ReflectionMethod(ControllerDispatcher::class, 'resolveControllerClass');
        expect($resolve->invoke(new ControllerDispatcher(), 'tag', 'product'))->toBeNull();

        $result = (new ControllerDispatcher())->dispatchForward($request, new Mage_Core_Controller_Response_Http());

        expect($result)->toBeFalse();
        expect($request->isDispatched())->toBeFalse();
    });

    it('resolves no controller for a route owner of a disabled module, even when it extends an enabled controller', function () {
        if (!class_exists('Fixture_DisabledOwner_CartController', false)) {
            eval('class Fixture_DisabledOwner_CartController extends Mage_Checkout_CartController {}');
        }
        Mage::getConfig()->setNode('modules/Fixture_DisabledOwner/active', 'false');

        $property = new ReflectionProperty(Maho::class, 'compiledAttributes');
        $original = $property->getValue();
        $compiled = Maho::getCompiledAttributes();
        $compiled['controllerLookup']['checkout/cart'] = 'Fixture_DisabledOwner_CartController';
        $compiled['routes']['fixture.owner.cart'] = ['class' => 'Fixture_DisabledOwner_CartController'];
        $property->setValue(null, $compiled);

        try {
            $resolve = new ReflectionMethod(ControllerDispatcher::class, 'resolveControllerClass');
            expect($resolve->invoke(new ControllerDispatcher(), 'checkout', 'cart'))->toBeNull();
        } finally {
            $property->setValue(null, $original);
        }
    });

    it('falls back to the overridden controller when the override comes from a disabled module', function () {
        if (!class_exists('Fixture_DisabledOverride_CartController', false)) {
            eval('class Fixture_DisabledOverride_CartController extends Mage_Checkout_CartController {}');
        }
        Mage::getConfig()->setNode('modules/Fixture_DisabledOverride/active', 'false');

        $property = new ReflectionProperty(Maho::class, 'compiledAttributes');
        $original = $property->getValue();
        $compiled = Maho::getCompiledAttributes();
        $compiled['controllerLookup']['checkout/cart'] = 'Fixture_DisabledOverride_CartController';
        $property->setValue(null, $compiled);

        try {
            $resolve = new ReflectionMethod(ControllerDispatcher::class, 'resolveControllerClass');
            expect($resolve->invoke(new ControllerDispatcher(), 'checkout', 'cart'))->toBe(Mage_Checkout_CartController::class);
        } finally {
            $property->setValue(null, $original);
        }
    });

    it('leaves the controllers of enabled modules resolvable', function () {
        Mage::getConfig()->setNode('modules/Mage_Tag/active', 'false');

        $resolve = new ReflectionMethod(ControllerDispatcher::class, 'resolveControllerClass');
        expect($resolve->invoke(new ControllerDispatcher(), 'catalog', 'index'))->toBe(Mage_Catalog_IndexController::class);
    });

    // Last: without the fix this test runs a real action and starts a session.
    it('returns false on the legacy path once the module is disabled', function () {
        Mage::getConfig()->setNode('modules/Mage_Tag/active', 'false');
        $request = disabledModuleRequest('/tag/product/list');

        $result = (new ControllerDispatcher())->dispatchLegacyPath($request, new Mage_Core_Controller_Response_Http());

        expect($result)->toBeFalse();
        expect($request->getModuleName())->toBeNull();
        expect($request->isDispatched())->toBeFalse();
    });
});
