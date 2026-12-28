<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Tests\Helpers\ApiV2Helper;

/**
 * A store view that is not active is not published. A guest or a customer that names it
 * with ?store=, X-Store-Code or a storeId in the body gets the answer of an unknown store.
 * A backend token keeps access to it, to prepare the store view before its launch.
 *
 * Runs against a temporary store view that is not active.
 *
 * @group write
 */

const INACTIVE_STORE_CODE = 'apitest_inactive';
const UNKNOWN_STORE_CODE = 'apitest_does_not_exist';

function inactiveStoreId(): int
{
    return (int) ($GLOBALS['_inactive_store_id'] ?? 0);
}

/**
 * @param array{status: int, json: array{error?: string, message?: string, ...}, ...} $response
 * @return array{status: int, error: ?string, message: string}
 */
function inactiveStoreAnswer(array $response, string $storeCode): array
{
    return [
        'status' => $response['status'],
        'error' => $response['json']['error'] ?? null,
        'message' => str_replace($storeCode, '<code>', (string) ($response['json']['message'] ?? '')),
    ];
}

beforeAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();

    $store = Mage::getModel('core/store')->load(INACTIVE_STORE_CODE, 'code');
    if (!$store->getId()) {
        $website = Mage::app()->getWebsite(1);
        $store->setCode(INACTIVE_STORE_CODE)
            ->setWebsiteId((int) $website->getId())
            ->setGroupId((int) $website->getDefaultGroupId())
            ->setName('API Inactive Test Store')
            ->setSortOrder(97);
    }
    $store->setIsActive(false)->save();
    $GLOBALS['_inactive_store_id'] = (int) $store->getId();

    // The API server bootstraps per request off the shared cache; flush so it sees the new store.
    Mage::app()->cleanCache();
});

afterAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();
    $store = Mage::getModel('core/store')->load(INACTIVE_STORE_CODE, 'code');
    if ($store->getId()) {
        Mage::register('isSecureArea', true);
        try {
            $store->delete();
        } finally {
            Mage::unregister('isSecureArea');
        }
    }
    Mage::app()->cleanCache();
    cleanupTestData();
});

describe('Inactive store view in the store parameter', function (): void {

    it('gives a guest the answer of an unknown store for ?store=', function (): void {
        $unknown = apiGet('/api/rest/v2/products?pageSize=1&store=' . UNKNOWN_STORE_CODE);
        $inactive = apiGet('/api/rest/v2/products?pageSize=1&store=' . INACTIVE_STORE_CODE);

        expect($unknown['status'])->toBe(400);
        expect(inactiveStoreAnswer($inactive, INACTIVE_STORE_CODE))
            ->toBe(inactiveStoreAnswer($unknown, UNKNOWN_STORE_CODE));
    });

    it('gives a guest the answer of an unknown store for the store ID', function (): void {
        $response = apiGet('/api/rest/v2/products?pageSize=1&store=' . inactiveStoreId());

        expect($response['status'])->toBe(400);
        expect($response['json']['message'] ?? null)->toBe('Unknown store: ' . inactiveStoreId());
    });

    it('gives a guest the answer of an unknown store for X-Store-Code', function (): void {
        $unknown = apiGet('/api/rest/v2/cms-pages', null, ['X-Store-Code' => UNKNOWN_STORE_CODE]);
        $inactive = apiGet('/api/rest/v2/cms-pages', null, ['X-Store-Code' => INACTIVE_STORE_CODE]);

        expect($unknown['status'])->toBe(400);
        expect(inactiveStoreAnswer($inactive, INACTIVE_STORE_CODE))
            ->toBe(inactiveStoreAnswer($unknown, UNKNOWN_STORE_CODE));
    });

    it('gives a guest the answer of an unknown store whatever X-Currency-Code says', function (string $currency): void {
        $unknown = apiGet('/api/rest/v2/products?pageSize=1&store=' . UNKNOWN_STORE_CODE, null, ['X-Currency-Code' => $currency]);
        $inactive = apiGet('/api/rest/v2/products?pageSize=1&store=' . INACTIVE_STORE_CODE, null, ['X-Currency-Code' => $currency]);

        expect($unknown['status'])->toBe(400);
        expect(inactiveStoreAnswer($inactive, INACTIVE_STORE_CODE))
            ->toBe(inactiveStoreAnswer($unknown, UNKNOWN_STORE_CODE));
    })->with(['a currency of the store' => 'USD', 'a currency that no store has' => 'XXX']);

    it('gives a customer the answer of an unknown store', function (): void {
        $token = customerToken();
        $unknown = apiGet('/api/rest/v2/categories?store=' . UNKNOWN_STORE_CODE, $token);
        $inactive = apiGet('/api/rest/v2/categories?store=' . INACTIVE_STORE_CODE, $token);

        expect($unknown['status'])->toBe(400);
        expect(inactiveStoreAnswer($inactive, INACTIVE_STORE_CODE))
            ->toBe(inactiveStoreAnswer($unknown, UNKNOWN_STORE_CODE));
    });

    it('gives a GraphQL guest the answer of an unknown store', function (): void {
        $query = ['query' => '{ __typename }'];
        $unknown = apiPost('/api/graphql?store=' . UNKNOWN_STORE_CODE, $query);
        $inactive = apiPost('/api/graphql?store=' . INACTIVE_STORE_CODE, $query);

        expect($unknown['status'])->toBe(400);
        expect(inactiveStoreAnswer($inactive, INACTIVE_STORE_CODE))
            ->toBe(inactiveStoreAnswer($unknown, UNKNOWN_STORE_CODE));
    });

    it('gives an MCP customer the answer of an unknown store', function (): void {
        if (!mcpPackagesInstalled()) {
            $this->markTestSkipped('The MCP packages are not installed.');
        }
        $token = customerToken();
        $session = mcpSession($token);
        expect($session)->not->toBeNull();

        $call = fn(string $code): array => ApiV2Helper::mcp(
            ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list', 'params' => []],
            $token,
            $session,
            ['X-Store-Code' => $code],
        );
        $unknown = $call(UNKNOWN_STORE_CODE);
        $inactive = $call(INACTIVE_STORE_CODE);

        expect($unknown['status'])->toBe(400);
        expect(inactiveStoreAnswer($inactive, INACTIVE_STORE_CODE))
            ->toBe(inactiveStoreAnswer($unknown, UNKNOWN_STORE_CODE));
    });

    it('lets a service token read the store view', function (): void {
        $response = apiGet(
            '/api/rest/v2/products?pageSize=1&store=' . INACTIVE_STORE_CODE,
            serviceToken(['products/read']),
        );

        expect($response['status'])->toBe(200);
    });

    it('lets an admin token read the store view', function (): void {
        $response = apiGet('/api/rest/v2/cms-pages', adminToken(), ['X-Store-Code' => INACTIVE_STORE_CODE]);

        expect($response['status'])->toBe(200);
    });

    it('still gives a guest an active store view', function (): void {
        $code = (string) Mage::app()->getDefaultStoreView()->getCode();
        $response = apiGet('/api/rest/v2/products?pageSize=1&store=' . $code);

        expect($response['status'])->toBe(200);
    });

});

describe('Inactive store view in a newsletter body', function (): void {

    it('gives a guest the answer of an unknown store ID', function (): void {
        $unknown = apiPost('/api/rest/v2/newsletter/subscribe', [
            'email' => 'inactive+' . uniqid() . '@example.com',
            'storeId' => 999999,
        ]);
        $inactive = apiPost('/api/rest/v2/newsletter/subscribe', [
            'email' => 'inactive+' . uniqid() . '@example.com',
            'storeId' => inactiveStoreId(),
        ]);

        expect($unknown['status'])->toBe(422);
        expect($inactive['status'])->toBe(422);
        expect($inactive['json']['message'] ?? null)->toBe('Unknown store ID: ' . inactiveStoreId());
    });

});
