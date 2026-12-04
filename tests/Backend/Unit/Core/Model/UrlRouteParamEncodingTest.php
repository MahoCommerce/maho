<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Mage_Adminhtml_Helper_Data as AdminhtmlHelper;
use Maho\Routing\RouteCollectionBuilder;

uses(Tests\MahoBackendTestCase::class);

const ROUTE_PARAM_PAYLOADS = [
    'character reference' => '&apos;);alert(1);x',
    'quotes and tag' => '"\'><img src=x onerror=alert(1)>',
    'query' => 'a?b=c',
    'backslash and backtick' => 'a\\b`c',
    'whitespace' => "a b\tc\nd",
];

function routeParamUrlPath(string $url): string
{
    return substr($url, strlen(rtrim(Mage::getBaseUrl(), '/')));
}

function assertSafeRouteParamUrl(string $url): void
{
    expect($url)->not->toMatch('/[\x00-\x20"\'<>\\\\`]/')
        ->and($url)->not->toContain('&');
}

function resetAdminFrontNameCacheForRouteParams(): void
{
    new ReflectionProperty(RouteCollectionBuilder::class, 'adminFrontName')->setValue(null, null);
}

describe('route parameters in a legacy path', function () {
    it('encodes a value so that the router decodes it back', function (string $value) {
        $url = Mage::getUrl('paypaluk/express/start', ['code' => $value]);

        assertSafeRouteParamUrl($url);
        $segment = explode('/', routeParamUrlPath($url))[5];
        expect(urldecode($segment))->toBe($value);
    })->with(ROUTE_PARAM_PAYLOADS);

    it('encodes a key', function () {
        $url = Mage::getUrl('paypaluk/express/start', ['&apos;-x' => '1']);

        expect(routeParamUrlPath($url))->toBe('/paypaluk/express/start/%26apos;-x/1/');
    });

    it('encodes the request parameters that _current copies', function (string $value) {
        $_GET = [];
        $request = new Mage_Core_Controller_Request_Http(new \Symfony\Component\HttpFoundation\Request());
        $request->setRouteName('wishlist')->setControllerName('shared')->setActionName('index');
        $request->setParam('code', $value);
        $request->setParam($value, 'y');

        $model = Mage::getModel('core/url');
        $model->setRequest($request);
        $url = $model->getUrl('*/*/allcart', ['_current' => true]);

        assertSafeRouteParamUrl($url);
        expect(routeParamUrlPath($url))->toStartWith('/wishlist/shared/allcart/');
    })->with([...ROUTE_PARAM_PAYLOADS, 'numeric character reference' => '&#39;);alert(1);x']);

    it('keeps normal values byte for byte', function () {
        $uenc = Mage::helper('core')->urlEncode('https://example.com/a?b=1&c=2');
        $params = [
            'id' => 14,
            Mage_Core_Controller_Front_Action::PARAM_NAME_URL_ENCODED => $uenc,
            'key' => 'b5c8e2a9f0d14c3e8a7b6c5d4e3f2a1b',
            'q' => 'a%26b+c',
            'name' => "caf\u{e9}",
        ];
        $expected = '/paypaluk/express/start';
        foreach ($params as $key => $value) {
            $expected .= '/' . $key . '/' . $value;
        }

        expect(routeParamUrlPath(Mage::getUrl('paypaluk/express/start', $params)))->toBe($expected . '/');
    });
});

describe('route parameters in an admin path', function () {
    beforeEach(function () {
        resetAdminFrontNameCacheForRouteParams();
        Mage::getConfig()->setNode(AdminhtmlHelper::XML_PATH_USE_CUSTOM_ADMIN_PATH, '0');
        Mage::getConfig()->setNode(AdminhtmlHelper::XML_PATH_CUSTOM_ADMIN_PATH, '');
    });
    afterEach(fn() => resetAdminFrontNameCacheForRouteParams());

    it('encodes a value so that the router decodes it back', function (string $value) {
        $url = Mage::getUrl('adminhtml/dashboard', ['store' => $value]);

        assertSafeRouteParamUrl($url);
        expect(routeParamUrlPath($url))->toStartWith('/admin/dashboard/index/store/');
        // The matcher decodes the path, then ControllerDispatcher::parseUrlParams() decodes each segment
        $segment = explode('/', routeParamUrlPath($url))[5];
        expect(urldecode(rawurldecode($segment)))->toBe($value);
    })->with(ROUTE_PARAM_PAYLOADS);

    it('keeps normal values byte for byte', function () {
        $uenc = Mage::helper('core')->urlEncode('https://example.com/admin/sales_order/');

        expect(routeParamUrlPath(Mage::getUrl('adminhtml/dashboard', ['store' => 1, 'uenc' => $uenc])))
            ->toBe('/admin/dashboard/index/store/1/uenc/' . $uenc . '/');
    });
});
