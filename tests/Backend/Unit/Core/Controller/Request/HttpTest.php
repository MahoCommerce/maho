<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

use Symfony\Component\HttpFoundation\Request as SymfonyRequest;

describe('Mage_Core_Controller_Request_Http', function () {
    beforeEach(function () {
        // Create a Symfony Request with test data
        $this->symfonyRequest = SymfonyRequest::create(
            '/test/path',
            'GET',
            ['query_param' => 'query_value'],
            ['COOKIE_NAME' => 'cookie_value'],
            [],
            [
                'SERVER_NAME' => 'test.example.com',
                'SERVER_PORT' => 80,
                'HTTP_HOST' => 'test.example.com',
                'REQUEST_URI' => '/test/path?query_param=query_value',
                'HTTP_X_FORWARDED_FOR' => '192.168.1.1',
            ],
            'request body content',
        );

        // Add POST data
        $this->symfonyRequest->request->set('post_param', 'post_value');

        // Create Maho Request wrapper
        $this->request = new Mage_Core_Controller_Request_Http($this->symfonyRequest);
    });

    describe('Parameter Handling', function () {
        it('retrieves parameters from internal params first', function () {
            $this->request->setParam('test_key', 'internal_value');
            $this->symfonyRequest->query->set('test_key', 'query_value');

            expect($this->request->getParam('test_key'))->toBe('internal_value');
        });

        it('falls back to POST parameters when internal param not found', function () {
            expect($this->request->getParam('post_param'))->toBe('post_value');
        });

        it('falls back to GET parameters when internal and POST params not found', function () {
            expect($this->request->getParam('query_param'))->toBe('query_value');
        });

        it('returns default value when parameter not found anywhere', function () {
            expect($this->request->getParam('nonexistent', 'default'))->toBe('default');
        });

        it('handles null keys gracefully', function () {
            expect($this->request->getParam(null, 'default'))->toBe('default');
        });

        it('handles integer keys properly', function () {
            $this->request->setParam(123, 'numeric_value');
            expect($this->request->getParam(123))->toBe('numeric_value');
        });

        it('getUserParam only returns internal params', function () {
            $this->request->setParam('internal', 'internal_value');
            $this->symfonyRequest->query->set('external', 'external_value');

            expect($this->request->getUserParam('internal'))->toBe('internal_value');
            expect($this->request->getUserParam('external', 'default'))->toBe('default');
        });

        it('getUserParams returns all internal params', function () {
            $this->request->setParam('param1', 'value1');
            $this->request->setParam('param2', 'value2');

            $params = $this->request->getUserParams();
            expect($params)->toHaveKey('param1');
            expect($params)->toHaveKey('param2');
            expect($params['param1'])->toBe('value1');
            expect($params['param2'])->toBe('value2');
        });

        it('setParams merges parameters correctly', function () {
            $this->request->setParam('existing', 'old');
            $this->request->setParams(['new' => 'value', 'existing' => 'updated']);

            expect($this->request->getUserParam('existing'))->toBe('old'); // existing not overwritten
            expect($this->request->getUserParam('new'))->toBe('value');
        });

        it('handles array parameters from POST data', function () {
            // Simulate complex form data with nested arrays (like customer account data)
            $this->symfonyRequest->request->set('account', [
                'firstname' => 'John',
                'lastname' => 'Doe',
                'email' => 'john@example.com',
                'group_id' => '1',
                'addresses' => [
                    ['street' => '123 Main St', 'city' => 'New York'],
                    ['street' => '456 Oak Ave', 'city' => 'Boston'],
                ],
            ]);

            $accountData = $this->request->getParam('account');
            expect($accountData)->toBeArray();
            expect($accountData['firstname'])->toBe('John');
            expect($accountData['lastname'])->toBe('Doe');
            expect($accountData['email'])->toBe('john@example.com');
            expect($accountData['addresses'])->toBeArray();
            expect($accountData['addresses'])->toHaveCount(2);
            expect($accountData['addresses'][0]['city'])->toBe('New York');
        });

        it('handles array parameters from GET data', function () {
            // Simulate array parameters in query string (like filters)
            $this->symfonyRequest->query->set('filters', [
                'status' => 'active',
                'category' => ['electronics', 'books'],
                'price' => ['min' => '10', 'max' => '100'],
            ]);

            $filters = $this->request->getParam('filters');
            expect($filters)->toBeArray();
            expect($filters['status'])->toBe('active');
            expect($filters['category'])->toBeArray();
            expect($filters['category'])->toContain('electronics');
            expect($filters['price']['min'])->toBe('10');
        });

        it('handles empty arrays correctly', function () {
            $this->symfonyRequest->request->set('empty_array', []);

            $result = $this->request->getParam('empty_array');
            expect($result)->toBeArray();
            expect($result)->toBe([]);
        });
    });

    describe('Symfony Request Compatibility', function () {
        it('forwards method calls to Symfony Request', function () {
            expect($this->request->getMethod())->toBe('GET');
            expect($this->request->getRequestUri())->toBe('/test/path?query_param=query_value');
            expect($this->request->getHost())->toBe('test.example.com');
        });

        it('reads the client IP from the connection, not from an untrusted X-Forwarded-For header', function () {
            expect($this->request->getClientIp())->toBe('127.0.0.1');
        });

        it('handles secure request detection', function () {
            expect($this->request->isSecure())->toBeFalse();

            // Test with HTTPS
            $httpsRequest = SymfonyRequest::create('https://test.com/');
            $secureRequest = new Mage_Core_Controller_Request_Http($httpsRequest);
            expect($secureRequest->isSecure())->toBeTrue();
        });

        it('handles request body retrieval', function () {
            expect($this->request->getRawBody())->toBe('request body content');
        });
    });

    describe('Path and URL Management', function () {
        it('handles path info correctly', function () {
            $this->request->setPathInfo('/custom/path');
            expect($this->request->getPathInfo())->toBe('/custom/path');
        });

        it('handles base URL correctly', function () {
            $this->request->setBaseUrl('/base');
            expect($this->request->getBaseUrl())->toContain('/base');
        });

        it('handles base path correctly', function () {
            $this->request->setBasePath('/base/path');
            expect($this->request->getBasePath())->toContain('/base/path');
        });

        it('handles request URI correctly', function () {
            $this->request->setRequestUri('/new/uri');
            expect($this->request->getRequestUri())->toBe('/new/uri');
        });

        it('handles original path info', function () {
            $this->request->setOriginalPathInfo('/original/path');
            expect($this->request->getOriginalPathInfo())->toBe('/original/path');
        });
    });

    describe('MVC Components', function () {
        it('handles module name', function () {
            $this->request->setModuleName('test_module');
            expect($this->request->getModuleName())->toBe('test_module');
        });

        it('handles controller name', function () {
            $this->request->setControllerName('test_controller');
            expect($this->request->getControllerName())->toBe('test_controller');
        });

        it('handles action name', function () {
            $this->request->setActionName('test_action');
            expect($this->request->getActionName())->toBe('test_action');
        });

        it('handles routing info', function () {
            $this->request->setRoutingInfo(['requested_route' => 'info']);
            expect($this->request->getRoutingInfo())->toBe(['requested_route' => 'info'])
                ->and($this->request->getRequestedRouteName())->toBe('info');
        });

        it('handles route name', function () {
            $this->request->setRouteName('test_route');
            expect($this->request->getRouteName())->toBe('test_route');
        });
    });

    describe('Request State Management', function () {
        it('handles dispatched flag', function () {
            expect($this->request->isDispatched())->toBeFalse();
            $this->request->setDispatched(true);
            expect($this->request->isDispatched())->toBeTrue();
        });

        it('handles straight request flag', function () {
            expect($this->request->isStraight())->toBeFalse();
            $this->request->setIsStraight(true);
            expect($this->request->isStraight())->toBeTrue();
        });

        it('handles internal forwarding', function () {
            expect($this->request->getInternallyForwarded())->toBeFalse();
            $this->request->setInternallyForwarded(true);
            expect($this->request->getInternallyForwarded())->toBeTrue();
        });

        it('handles before forward info', function () {
            $info = ['module_name' => 'old', 'controller_name' => 'old'];
            $this->request->setBeforeForwardInfo($info);
            expect($this->request->getBeforeForwardInfo('module_name'))->toBe('old');
            expect($this->request->getBeforeForwardInfo())->toBe($info);
        });
    });

    describe('Header Management', function () {
        it('retrieves headers from Symfony Request', function () {
            $this->symfonyRequest->headers->set('X-Custom-Header', 'test-value');
            expect($this->request->getHeader('X-Custom-Header'))->toBe('test-value');
        });

        it('handles non-existent headers', function () {
            expect($this->request->getHeader('Non-Existent-Header'))->toBeFalse();
        });

        it('retrieves all headers', function () {
            $headers = $this->request->getHeaders();
            expect($headers)->toBeArray();
            expect($headers)->toHaveKey('host');
        });
    });

    describe('Cookie Management', function () {
        it('retrieves cookies from Symfony Request', function () {
            expect($this->request->getCookie('COOKIE_NAME'))->toBe('cookie_value');
        });

        it('returns default for non-existent cookies', function () {
            expect($this->request->getCookie('non_existent', 'default'))->toBe('default');
        });
    });

    describe('AJAX Detection', function () {
        it('detects AJAX requests correctly', function () {
            expect($this->request->isAjax())->toBeFalse();

            // Simulate AJAX request
            $ajaxRequest = SymfonyRequest::create('/test', 'GET', [], [], [], [
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]);
            $ajaxReq = new Mage_Core_Controller_Request_Http($ajaxRequest);
            expect($ajaxReq->isAjax())->toBeTrue();
        });
    });

    describe('Aliases', function () {
        it('handles alias setting and retrieval', function () {
            $this->request->setAlias('myAlias', 'targetValue');
            expect($this->request->getAlias('myAlias'))->toBe('targetValue');
        });

        it('returns null for non-existent aliases', function () {
            expect($this->request->getAlias('nonExistent'))->toBeNull();
        });

        it('retrieves all aliases', function () {
            $this->request->setAlias('alias1', 'value1');
            $this->request->setAlias('alias2', 'value2');

            $aliases = $this->request->getAliases();
            expect($aliases)->toHaveKey('alias1');
            expect($aliases)->toHaveKey('alias2');
        });
    });

    describe('Store Code Management', function () {
        it('handles store code setting and retrieval', function () {
            $this->request->setStoreCodeFromPath('en_us');
            expect($this->request->getStoreCodeFromPath())->toBe('en_us');
        });
    });

    describe('Direct Front Names', function () {
        it('reads the direct front names from the configuration', function () {
            expect($this->request->getDirectFrontNames())->toHaveKey('api')
                ->and($this->request->isDirectAccessFrontendName('api'))->toBeTrue()
                ->and($this->request->isDirectAccessFrontendName('test'))->toBeFalse();
        });
    });

    describe('HTTP Method Detection', function () {
        it('detects the method of the request', function (string $method, string $predicate) {
            $request = new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/test', $method));

            expect($request->$predicate())->toBeTrue();
        })->with([
            'GET' => ['GET', 'isGet'],
            'POST' => ['POST', 'isPost'],
            'PUT' => ['PUT', 'isPut'],
            'DELETE' => ['DELETE', 'isDelete'],
            'HEAD' => ['HEAD', 'isHead'],
        ]);

        it('does not take a GET request for a POST request, or the reverse', function () {
            expect(new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/test', 'GET'))->isPost())->toBeFalse()
                ->and(new Mage_Core_Controller_Request_Http(SymfonyRequest::create('/test', 'POST'))->isGet())->toBeFalse();
        });
    });

    describe('Mass Action Support', function () {
        it('syncs setPost with getParam for array values', function () {
            $_POST = [];
            $req = new Mage_Core_Controller_Request_Http();

            // Simulate mass action observer setting array after request creation
            $req->setPost('product', ['1', '2', '3']);

            // getParam should now return the array
            expect($req->getParam('product'))->toBe(['1', '2', '3']);
        });

        it('syncs setQuery with getParam for array values', function () {
            $_GET = [];
            $req = new Mage_Core_Controller_Request_Http();

            // Set array via setQuery
            $req->setQuery('filter', ['status' => '1', 'type' => 'simple']);

            // getParam should return the array
            expect($req->getParam('filter'))->toBe(['status' => '1', 'type' => 'simple']);
        });
    });
});
