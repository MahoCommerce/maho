<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\ApiPlatform\EventListener\ProtocolToggleListener;
use Maho\ApiPlatform\Http\RequestPath;
use Maho_ApiPlatform_Helper_Data as Helper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

uses(Tests\MahoBackendTestCase::class);

const PROTOCOL_TOGGLE_PROTOCOLS = [
    Helper::PROTOCOL_REST_V2,
    Helper::PROTOCOL_GRAPHQL,
    Helper::PROTOCOL_ADMIN_GRAPHQL,
    Helper::PROTOCOL_MCP,
];

function dispatchProtocolToggle(string $uri): ?Response
{
    $kernel = new class implements HttpKernelInterface {
        public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
        {
            return new Response();
        }
    };

    $event = new RequestEvent($kernel, Request::create($uri, 'POST'), HttpKernelInterface::MAIN_REQUEST);
    new ProtocolToggleListener()($event);

    return $event->getResponse();
}

describe('ProtocolToggleListener', function (): void {

    beforeEach(function (): void {
        $this->store = Mage::app()->getStore();
        $this->previous = [];
        foreach (PROTOCOL_TOGGLE_PROTOCOLS as $protocol) {
            $path = Helper::XML_PATH_PROTOCOL_PREFIX . $protocol;
            $this->previous[$path] = $this->store->getConfig($path);
            $this->store->setConfig($path, '0');
        }
    });

    afterEach(function (): void {
        foreach ($this->previous as $path => $value) {
            $this->store->setConfig($path, $value);
        }
    });

    it('answers 404 for a disabled protocol, also when the path is percent-encoded', function (string $uri): void {
        expect(dispatchProtocolToggle($uri)?->getStatusCode())->toBe(404);
    })->with([
        '/api/graphql',
        '/api/%67raphql',
        '/api/admin/graphql',
        '/api/admin/%67raphql',
        '/api/%61dmin/graphql',
        '/api/mcp',
        '/api/%6Dcp',
        '/api/%6dcp',
        '/api/docs.json',
        '/api/%64ocs.json',
        '/api/rest/v2/products',
        '/api/rest/%762/products',
    ]);

    it('gives the documented error body for a disabled protocol', function (): void {
        $body = (string) dispatchProtocolToggle('/api/rest/v2/products')?->getContent();

        expect(Mage::helper('core')->jsonDecode($body))->toBe([
            'error' => 'protocol_disabled',
            'message' => 'This API protocol is not enabled on this Maho instance.',
            'code' => 404,
        ]);
    });

    it('lets a path of another protocol through', function (): void {
        expect(dispatchProtocolToggle('/api/rest/products'))->toBeNull();
    });
});

describe('RequestPath', function (): void {

    it('decodes the path once, as the router does', function (): void {
        expect(RequestPath::of(Request::create('/api/%67raphql')))->toBe('/api/graphql');
        expect(RequestPath::of(Request::create('/api/%2567raphql')))->toBe('/api/%67raphql');
    });
});
