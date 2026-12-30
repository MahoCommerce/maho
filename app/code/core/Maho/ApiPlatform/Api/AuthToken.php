<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Api;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use Symfony\Component\Serializer\Attribute\SerializedName;

#[ApiResource(
    shortName: 'AuthToken',
    description: 'Authentication token management',
    operations: [
        new Post(
            uriTemplate: '/auth/token',
            name: 'get_token',
            status: 200,
            security: 'true',
            description: 'Authenticate and get JWT token (grant types: customer, client_credentials, api_user)',
        ),
        new Post(
            uriTemplate: '/auth/refresh',
            name: 'refresh_token',
            status: 200,
            security: 'true',
            description: 'Refresh a customer JWT token',
        ),
        new Post(
            uriTemplate: '/auth/logout',
            name: 'logout',
            status: 200,
            security: 'true',
            description: 'Revoke the current token',
        ),
    ],
    security: "is_granted('ROLE_ADMIN')",
    processor: AuthTokenProcessor::class,
    // No MCP tools: a client already holds a token to reach /api/mcp, and logout
    // would let an agent revoke its own credential mid-session.
    mcp: [],
)]
class AuthToken extends \Maho\ApiPlatform\Resource
{
    #[ApiProperty(identifier: true)]
    public ?string $id = 'auth';

    #[ApiProperty(description: 'JWT token')]
    public ?string $token = null;

    // OAuth2 token responses use snake_case field names (RFC 6749 §5.1).
    #[ApiProperty(description: 'Token type (Bearer)')]
    #[SerializedName('token_type')]
    public ?string $tokenType = null;

    #[ApiProperty(description: 'Token expiry in seconds')]
    #[SerializedName('expires_in')]
    public ?int $expiresIn = null;

    /** @var array{id: int, email: string|null, firstName: string|null, lastName: string|null}|null */
    #[ApiProperty(description: 'Authenticated customer info')]
    public ?array $customer = null;

    /** @var array{id: int, username: string|null}|null */
    #[ApiProperty(description: 'API user info (for client_credentials/api_user grants)')]
    public ?array $apiUser = null;

    #[ApiProperty(description: 'Customer cart ID')]
    public int|string|null $cartId = null;

    #[ApiProperty(description: 'Customer cart masked ID')]
    public ?string $cartMaskedId = null;

    #[ApiProperty(description: 'Customer cart items quantity')]
    public ?float $cartItemsQty = null;

    /** @var list<string>|null */
    #[ApiProperty(description: 'API user permissions')]
    public ?array $permissions = null;

    #[ApiProperty(description: 'Whether the operation was successful')]
    public ?bool $success = null;

    #[ApiProperty(description: 'Response message')]
    public ?string $message = null;
}
