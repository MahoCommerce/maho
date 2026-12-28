<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

use Tests\Helpers\ApiV2Helper;

/**
 * When the customer accounts are per website, a customer token works only in the store views of the website of the
 * customer, as the storefront does. A guest cart in each website stays available.
 *
 * @group write
 */

const CUSTOMER_SCOPE_WEBSITE_CODE = 'apitest_cws';
const CUSTOMER_SCOPE_STORE_CODE = 'apitest_cws_store';
const CUSTOMER_SCOPE_PASSWORD = 'WebsiteScope1';

function customerScopeStoreId(): int
{
    return (int) $GLOBALS['_cws_store_id'];
}

function customerScopeDefaultStoreId(): int
{
    return (int) $GLOBALS['_cws_default_store_id'];
}

function customerScopeDefaultStoreCode(): string
{
    return (string) $GLOBALS['_cws_default_store_code'];
}

/** A token of the customer of the second website. */
function customerScopeToken(): string
{
    return customerToken((int) $GLOBALS['_cws_customer_id']);
}

function customerScopeSetSharing(int $scope): void
{
    ApiV2Helper::ensureMahoBootstrapped();
    Mage::getModel('core/config')->saveConfig(Mage_Customer_Model_Config_Share::XML_PATH_CUSTOMER_ACCOUNT_SHARE, (string) $scope, 'default', 0);
    Mage::app()->getCache()->cleanType('config');
    Mage::app()->reinitStores();
}

/**
 * @param array{json: array{id?: int, ...}, ...} $response
 */
function customerScopeTrackCart(array $response): void
{
    if (isset($response['json']['id'])) {
        trackCreated('quote', (int) $response['json']['id']);
    }
}

beforeAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();

    $defaultStore = Mage::app()->getDefaultStoreView();
    $GLOBALS['_cws_default_store_id'] = (int) $defaultStore->getId();
    $GLOBALS['_cws_default_store_code'] = (string) $defaultStore->getCode();
    $GLOBALS['_cws_previous_scope'] = (string) Mage::getStoreConfig(Mage_Customer_Model_Config_Share::XML_PATH_CUSTOMER_ACCOUNT_SHARE);

    $store = Mage::getModel('core/store')->load(CUSTOMER_SCOPE_STORE_CODE, 'code');
    if (!$store->getId()) {
        $website = Mage::getModel('core/website')
            ->setCode(CUSTOMER_SCOPE_WEBSITE_CODE)
            ->setName('API Customer Scope Website')
            ->setSortOrder(96)
            ->save();
        $group = Mage::getModel('core/store_group')
            ->setWebsiteId((int) $website->getId())
            ->setName(CUSTOMER_SCOPE_WEBSITE_CODE)
            ->setRootCategoryId($defaultStore->getRootCategoryId())
            ->save();
        $store = Mage::getModel('core/store')
            ->setCode(CUSTOMER_SCOPE_STORE_CODE)
            ->setWebsiteId((int) $website->getId())
            ->setGroupId((int) $group->getId())
            ->setName('API Customer Scope Store')
            ->setIsActive()
            ->setSortOrder(96)
            ->save();
        $website->setDefaultGroupId((int) $group->getId())->save();
        $group->setDefaultStoreId((int) $store->getId())->save();
    }
    $GLOBALS['_cws_store_id'] = (int) $store->getId();
    Mage::app()->reinitStores();

    $customer = Mage::getModel('customer/customer')
        ->setWebsiteId((int) $store->getWebsiteId())
        ->setStoreId((int) $store->getId())
        ->setGroupId(1)
        ->setEmail('website-scope-' . uniqid() . '@example.test')
        ->setFirstname('Website')
        ->setLastname('Scope')
        ->setPassword(CUSTOMER_SCOPE_PASSWORD)
        ->setData('is_active', 1)
        // A new account waits for its confirmation email, and the API refuses its token and its login
        ->setForceConfirmed();
    $customer->save();
    $GLOBALS['_cws_customer_id'] = (int) $customer->getId();
    $GLOBALS['_cws_customer_email'] = (string) $customer->getEmail();

    customerScopeSetSharing(Mage_Customer_Model_Config_Share::SHARE_WEBSITE);
    Mage::app()->cleanCache();
});

afterAll(function (): void {
    ApiV2Helper::ensureMahoBootstrapped();
    customerScopeSetSharing((int) ($GLOBALS['_cws_previous_scope'] ?? Mage_Customer_Model_Config_Share::SHARE_WEBSITE));
    cleanupTestData();

    Mage::register('isSecureArea', true);
    try {
        $resource = Mage::getSingleton('core/resource');
        $resource->getConnection('core_write')->delete(
            $resource->getTableName('sales/quote'),
            ['customer_id = ?' => (int) ($GLOBALS['_cws_customer_id'] ?? 0)],
        );
        $customer = Mage::getModel('customer/customer')->load((int) ($GLOBALS['_cws_customer_id'] ?? 0));
        if ($customer->getId()) {
            $customer->delete();
        }
        foreach (['core/store' => CUSTOMER_SCOPE_STORE_CODE, 'core/website' => CUSTOMER_SCOPE_WEBSITE_CODE] as $model => $code) {
            $entity = Mage::getModel($model)->load($code, 'code');
            if ($entity->getId()) {
                $entity->delete();
            }
        }
        $group = Mage::getModel('core/store_group')->load(CUSTOMER_SCOPE_WEBSITE_CODE, 'name');
        if ($group->getId()) {
            $group->delete();
        }
    } catch (\Throwable) {
        // Ignore cleanup errors
    } finally {
        Mage::unregister('isSecureArea');
    }
    Mage::app()->cleanCache();
});

describe('Customer token of another website', function (): void {

    it('refuses a cart in a store view of another website named in X-Store-Code', function (): void {
        $response = apiPost('/api/rest/v2/carts', [], customerScopeToken(), ['X-Store-Code' => customerScopeDefaultStoreCode()]);
        customerScopeTrackCart($response);

        expect($response['status'])->toBe(403);
    });

    it('refuses a cart in a store view of another website named in ?store=', function (): void {
        $response = apiPost('/api/rest/v2/carts?store=' . customerScopeDefaultStoreCode(), [], customerScopeToken());
        customerScopeTrackCart($response);

        expect($response['status'])->toBe(403);
    });

    it('refuses a cart in a store view of another website named in the body', function (): void {
        $response = apiPost('/api/rest/v2/carts?store=' . CUSTOMER_SCOPE_STORE_CODE, [
            'storeId' => customerScopeDefaultStoreId(),
        ], customerScopeToken());
        customerScopeTrackCart($response);

        expect($response['status'])->toBe(403);
    });

    it('refuses a cart in a store view of another website named in a GraphQL variable', function (): void {
        $response = gqlQuery(
            'mutation ($storeId: Int) { createCart(input: {storeId: $storeId}) { cart { _id storeId } } }',
            ['storeId' => customerScopeDefaultStoreId()],
            customerScopeToken(),
        );
        if (isset($response['json']['data']['createCart']['cart']['_id'])) {
            trackCreated('quote', (int) $response['json']['data']['createCart']['cart']['_id']);
        }

        expect($response['json']['errors'][0]['extensions']['status'] ?? null)->toBe(403);
    });

    it('creates the cart in the default store view of its own website when the request names no store', function (): void {
        $response = apiPost('/api/rest/v2/carts', [], customerScopeToken());
        customerScopeTrackCart($response);

        expect($response['status'])->toBeIn([200, 201])
            ->and((int) $response['json']['storeId'])->toBe(customerScopeStoreId());
    });

    it('creates the cart in a store view of its own website', function (): void {
        $response = apiPost('/api/rest/v2/carts', [], customerScopeToken(), ['X-Store-Code' => CUSTOMER_SCOPE_STORE_CODE]);
        customerScopeTrackCart($response);

        expect($response['status'])->toBeIn([200, 201])
            ->and((int) $response['json']['storeId'])->toBe(customerScopeStoreId());
    });

    it('refuses a switch to a store view of another website', function (): void {
        $response = apiPost(
            '/api/rest/v2/stores/switch/' . customerScopeDefaultStoreCode() . '?store=' . CUSTOMER_SCOPE_STORE_CODE,
            [],
            customerScopeToken(),
        );

        expect($response['status'])->toBe(403);
    });

    it('refuses a newsletter subscription in a store view of another website', function (): void {
        $response = apiPost('/api/rest/v2/newsletter/subscribe?store=' . CUSTOMER_SCOPE_STORE_CODE, [
            'storeId' => customerScopeDefaultStoreId(),
        ], customerScopeToken());

        expect($response['status'])->toBe(403);
    });

    it('refuses the wishlist in a store view of another website', function (): void {
        $response = apiGet('/api/rest/v2/customers/me/wishlist', customerScopeToken(), ['X-Store-Code' => customerScopeDefaultStoreCode()]);

        expect($response['status'])->toBe(403);
    });

    it('keeps a guest cart available in each website', function (): void {
        foreach ([customerScopeDefaultStoreCode() => customerScopeDefaultStoreId(), CUSTOMER_SCOPE_STORE_CODE => customerScopeStoreId()] as $code => $storeId) {
            $response = apiPost('/api/rest/v2/guest-carts', [], null, ['X-Store-Code' => $code]);
            customerScopeTrackCart($response);

            expect($response['status'])->toBe(201)
                ->and((int) $response['json']['storeId'])->toBe($storeId);
        }
    });

    it('refuses a login to a website that does not know the account', function (): void {
        $login = apiPost('/api/rest/v2/auth/token', [
            'grant_type' => 'customer',
            'email' => $GLOBALS['_cws_customer_email'],
            'password' => CUSTOMER_SCOPE_PASSWORD,
        ], null, ['X-Store-Code' => customerScopeDefaultStoreCode()]);

        expect($login['status'])->toBe(401)
            ->and($login['json']['error'] ?? null)->toBe('invalid_credentials');
    });

    it('checks a login without a store in the website of the default store view only', function (): void {
        $login = apiPost('/api/rest/v2/auth/token', [
            'grant_type' => 'customer',
            'email' => $GLOBALS['_cws_customer_email'],
            'password' => CUSTOMER_SCOPE_PASSWORD,
        ]);

        expect($login['status'])->toBe(401)
            ->and($login['json']['error'] ?? null)->toBe('invalid_credentials');
    });

    it('accepts a login to the website of the account', function (): void {
        $login = apiPost('/api/rest/v2/auth/token', [
            'grant_type' => 'customer',
            'email' => $GLOBALS['_cws_customer_email'],
            'password' => CUSTOMER_SCOPE_PASSWORD,
        ], null, ['X-Store-Code' => CUSTOMER_SCOPE_STORE_CODE]);

        expect($login['status'])->toBeIn([200, 201]);
    });

    it('merges the guest cart at login into a cart of the website of the customer', function (): void {
        $guest = apiPost('/api/rest/v2/guest-carts', [], null, ['X-Store-Code' => CUSTOMER_SCOPE_STORE_CODE]);
        customerScopeTrackCart($guest);
        expect($guest['status'])->toBe(201);

        $login = apiPost('/api/rest/v2/auth/token', [
            'grant_type' => 'customer',
            'email' => $GLOBALS['_cws_customer_email'],
            'password' => CUSTOMER_SCOPE_PASSWORD,
            'maskedId' => $guest['json']['maskedId'],
        ], null, ['X-Store-Code' => CUSTOMER_SCOPE_STORE_CODE]);

        expect($login['status'])->toBeIn([200, 201])
            ->and($login['json']['cartId'] ?? null)->not->toBeNull();
        trackCreated('quote', (int) $login['json']['cartId']);

        $cart = Mage::getModel('sales/quote')->loadByIdWithoutStore((int) $login['json']['cartId']);
        expect((int) $cart->getStoreId())->toBe(customerScopeStoreId());
    });

    it('reads the sharing setting on each request', function (): void {
        $token = customerScopeToken();

        try {
            customerScopeSetSharing(Mage_Customer_Model_Config_Share::SHARE_GLOBAL);
            $global = apiPost('/api/rest/v2/carts', [], $token, ['X-Store-Code' => customerScopeDefaultStoreCode()]);
            customerScopeTrackCart($global);
        } finally {
            customerScopeSetSharing(Mage_Customer_Model_Config_Share::SHARE_WEBSITE);
        }
        $perWebsite = apiPost('/api/rest/v2/carts', [], $token, ['X-Store-Code' => customerScopeDefaultStoreCode()]);
        customerScopeTrackCart($perWebsite);

        expect($global['status'])->toBeIn([200, 201])
            ->and((int) $global['json']['storeId'])->toBe(customerScopeDefaultStoreId())
            ->and($perWebsite['status'])->toBe(403);
    });

});
