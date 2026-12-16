<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Maho\ApiPlatform\EventListener\IdempotencyListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

uses(Tests\MahoBackendTestCase::class);

it('stores the path as the client sent it, so a decoded byte that the database refuses never reaches it', function (string $uri): void {
    $path = new ReflectionMethod(IdempotencyListener::class, 'idempotencyPath')
        ->invoke(new IdempotencyListener(new TokenStorage()), Request::create($uri, 'PATCH'));

    expect($path)->toBe($uri);
})->with(['/api/rest/v2/products/%FF', '/api/rest/v2/products/%00']);
