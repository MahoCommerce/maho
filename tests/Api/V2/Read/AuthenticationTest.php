<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * API v2 Authentication Tests
 *
 * Tests JWT token authentication for REST API endpoints.
 * All tests are READ-ONLY (safe for synced database).
 */

describe('API v2 Authentication', function (): void {

    describe('without token', function (): void {

        it('returns proper error message for missing token', function (): void {
            $response = apiGet('/api/rest/v2/customers/me');

            expect($response['status'])->toBe(401);
            expect($response['json'])->toBe([
                'error' => 'unauthorized',
                'message' => 'Authentication required',
                'code' => 401,
            ]);
        });

        // Each operation sets its own security expression, so each protected path needs its own check.
        it('rejects a protected endpoint without token', function (string $path): void {
            expect(apiGet($path)['status'])->toBeUnauthorized();
        })->with([
            'my addresses' => ['/api/rest/v2/customers/me/addresses'],
            'cart' => ['/api/rest/v2/carts/1'],
            'order invoices' => ['/api/rest/v2/orders/1/invoices'],
            'my order invoices' => ['/api/rest/v2/customers/me/orders/1/invoices'],
            'invoice pdf' => ['/api/rest/v2/orders/1/invoices/1/pdf'],
            'my invoice pdf' => ['/api/rest/v2/customers/me/orders/1/invoices/1/pdf'],
            'orders' => ['/api/rest/v2/orders'],
            'my orders' => ['/api/rest/v2/customers/me/orders'],
            'my reviews' => ['/api/rest/v2/customers/me/reviews'],
            'my wishlist' => ['/api/rest/v2/customers/me/wishlist'],
            'customer' => ['/api/rest/v2/customers/1'],
            'customers' => ['/api/rest/v2/customers'],
            'gift card' => ['/api/rest/v2/giftcards/1'],
            'my revocation requests' => ['/api/rest/v2/customers/me/revocation-requests'],
            'revocation requests' => ['/api/rest/v2/revocation-requests'],
            'revocation request' => ['/api/rest/v2/revocation-requests/1'],
        ]);

    });

    describe('with invalid token', function (): void {

        it('rejects requests with malformed token', function (): void {
            $response = apiGet('/api/rest/v2/customers/me', 'not-a-valid-jwt-token');

            expect($response['status'])->toBeUnauthorized();
            expect($response['json'])->toBe([
                'error' => 'unauthorized',
                'message' => 'Malformed token',
                'code' => 401,
            ]);
        });

        it('rejects requests with token signed by wrong secret', function (): void {
            $response = apiGet('/api/rest/v2/customers/me', invalidToken());

            expect($response['status'])->toBeUnauthorized();
        });

        it('rejects a forged admin token signed with the wrong secret', function (): void {
            // Valid claims (admin_id, type, roles) but a bad signature. The JWT
            // signature MUST be verified, otherwise anyone could mint a
            // super-admin token. This guards the SignedWith constraint.
            $forged = \Tests\Helpers\ApiV2Helper::generateToken([
                'sub' => 'admin_1',
                'admin_id' => 1,
                'email' => 'admin@example.com',
                'type' => 'admin',
                'roles' => ['ROLE_ADMIN'],
                '_secret' => 'attacker-supplied-secret-not-the-server-key',
            ]);

            $response = apiGet('/api/rest/v2/orders', $forged);

            expect($response['status'])->toBeUnauthorized();
        });

    });

    describe('with expired token', function (): void {

        it('rejects requests with expired token', function (): void {
            $response = apiGet('/api/rest/v2/customers/me', expiredToken());

            expect($response['status'])->toBeUnauthorized();
            expect($response['json']['message'] ?? '')->toContain('expired');
        });

    });

    describe('with valid customer token', function (): void {

        it('can access product list', function (): void {
            $response = apiGet('/api/rest/v2/products', customerToken());

            expect($response['status'])->toBe(200);
            // API Platform returns hydra format or JSON-LD
            expect($response['json'])->toBeArray();
        });

    });

    describe('with valid admin token', function (): void {

        it('accepts requests with valid admin token', function (): void {
            $response = apiGet('/api/rest/v2/products', adminToken());

            expect($response['status'])->toBeSuccessful();
        });

    });

    describe('token payload validation', function (): void {

        it('rejects token without subject claim', function (): void {
            // Generate token without 'sub' claim
            $token = \Tests\Helpers\ApiV2Helper::generateToken([
                'sub' => null,
                'type' => 'customer',
            ]);

            $response = apiGet('/api/rest/v2/customers/me', $token);

            // Should fail validation
            expect($response['status'])->toBeUnauthorized();
        });

    });

});

describe('API v2 Public Endpoints', function (): void {

    it('allows access to API documentation without auth', function (): void {
        $response = apiGet('/api/docs');

        // Docs should be publicly accessible
        expect($response['status'])->toBeSuccessful();
    });

});
