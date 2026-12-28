<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Security;

use Maho\ApiPlatform\Http\ErrorResponse;
use Maho\ApiPlatform\Http\RequestPath;
use Maho\ApiPlatform\Service\JwtService;
use Maho\ApiPlatform\Service\TokenBlacklist;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;

/**
 * OAuth2 JWT Token Authenticator
 * Validates Bearer tokens from Authorization header
 */
class OAuth2Authenticator extends AbstractAuthenticator
{
    private const string AUTHORIZATION_HEADER = 'Authorization';
    private const string BEARER_PREFIX = 'Bearer ';

    public function __construct(
        private JwtService $jwtService,
        private TokenBlacklist $tokenBlacklist,
        private CustomerUserProvider $customerUserProvider,
        private AdminUserProvider $adminUserProvider,
    ) {}

    /**
     * Check if this authenticator supports the request
     */
    #[\Override]
    public function supports(Request $request): bool
    {
        return $request->headers->has(self::AUTHORIZATION_HEADER)
            && str_starts_with(
                $request->headers->get(self::AUTHORIZATION_HEADER, ''),
                self::BEARER_PREFIX,
            );
    }

    /**
     * Authenticate the request and return a passport
     */
    #[\Override]
    public function authenticate(Request $request): Passport
    {
        $authHeader = $request->headers->get(self::AUTHORIZATION_HEADER, '');
        $token = substr($authHeader, strlen(self::BEARER_PREFIX));

        if (empty($token)) {
            throw new CustomUserMessageAuthenticationException('No API token provided');
        }

        try {
            $payload = $this->jwtService->decodeToken($token);
        } catch (\Lcobucci\JWT\Validation\RequiredConstraintsViolated $e) {
            $message = $e->getMessage();
            if (str_contains($message, 'expired') || str_contains($message, 'used before')) {
                throw new CustomUserMessageAuthenticationException('Token has expired', previous: $e);
            }
            throw new CustomUserMessageAuthenticationException('Invalid or expired token', previous: $e);
        } catch (\Lcobucci\JWT\Token\InvalidTokenStructure|\Lcobucci\JWT\Encoding\CannotDecodeContent $e) {
            throw new CustomUserMessageAuthenticationException('Malformed token', previous: $e);
        } catch (\Exception $e) {
            throw new CustomUserMessageAuthenticationException('Invalid or expired token', previous: $e);
        }

        // Validate required payload fields
        if (!isset($payload->sub)) {
            throw new CustomUserMessageAuthenticationException('Invalid token: missing subject');
        }

        // Every token issued by JwtService carries a jti (identifiedBy). Reject any
        // token missing it so a token without a jti cannot skip the blacklist check.
        if (!isset($payload->jti) || (string) $payload->jti === '') {
            throw new CustomUserMessageAuthenticationException('Invalid token: missing token identifier');
        }

        // Check token blacklist
        if ($this->tokenBlacklist->isRevoked((string) $payload->jti)) {
            throw new CustomUserMessageAuthenticationException('Token has been revoked');
        }

        if (!$this->coversRequestedResource($payload->aud ?? null, $request)) {
            throw new CustomUserMessageAuthenticationException('Token was issued for a different resource');
        }

        // Build user badge with loader callback. The identifier param is unused
        // because the JWT payload carries everything needed to recreate the user.
        $userBadge = new UserBadge(
            (string) $payload->sub,
            fn(): ApiUser => $this->createUserFromPayload($payload),
        );

        return new SelfValidatingPassport($userBadge);
    }

    /**
     * The MCP specification requires a resource server to reject a token that
     * was not issued for it, so a token minted for one endpoint cannot be
     * replayed against another.
     *
     * A known origin covers the whole API surface on it. A narrower resource URI
     * covers only the path it names, which is how an MCP-scoped token is kept
     * away from the rest of the API.
     */
    private function coversRequestedResource(mixed $audience, Request $request): bool
    {
        $audiences = is_array($audience) ? $audience : [$audience];
        $path = '/' . ltrim(RequestPath::of($request), '/');

        /** @var \Maho_ApiPlatform_Helper_Data $helper */
        $helper = \Mage::helper('apiplatform');
        $roots = $helper->getKnownRoots();

        foreach ($audiences as $one) {
            $one = rtrim((string) $one, '/');

            if (in_array($one, $roots, true)) {
                return true;
            }

            foreach ($roots as $root) {
                if (!str_starts_with($one, $root . '/')) {
                    continue;
                }

                $resourcePath = substr($one, strlen($root));
                if ($path === $resourcePath || str_starts_with($path, $resourcePath . '/')) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Handle successful authentication
     */
    #[\Override]
    public function onAuthenticationSuccess(Request $request, #[\SensitiveParameter]
        TokenInterface $token, string $firewallName): ?Response
    {
        // Return null to allow the request to continue
        return null;
    }

    /**
     * Handle authentication failure
     */
    #[\Override]
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        // The MCP endpoint is its own protected resource, so its challenge names its own metadata document
        $mcpPath = \Maho_ApiPlatform_Helper_Data::MCP_PATH;
        $resourcePath = str_starts_with(RequestPath::of($request), $mcpPath) ? $mcpPath : '';

        return new ErrorResponse(
            Response::HTTP_UNAUTHORIZED,
            'unauthorized',
            strtr($exception->getMessageKey(), $exception->getMessageData()),
            ['WWW-Authenticate' => \Mage::helper('apiplatform')->getBearerChallenge($resourcePath)],
        );
    }

    /**
     * Create ApiUser from JWT payload.
     *
     * Customer/admin tokens are re-validated against the DB on every request via
     * the matching UserProvider, so deactivation takes effect immediately rather
     * than waiting for the JWT to expire. API-user tokens are also re-validated
     * (see the api_user branch below).
     */
    private function createUserFromPayload(object $payload): ApiUser
    {
        $type = $payload->type ?? 'customer';
        $allowedStoreIds = null;
        if (isset($payload->allowed_store_ids) && is_array($payload->allowed_store_ids)) {
            $allowedStoreIds = array_map(intval(...), $payload->allowed_store_ids);
        }

        if ($type === 'admin' && isset($payload->admin_id)) {
            $adminId = (int) $payload->admin_id;
            try {
                /** @var ApiUser $base */
                $base = $this->adminUserProvider->loadUserByIdentifier('admin_' . $adminId);
            } catch (\Symfony\Component\Security\Core\Exception\UserNotFoundException $e) {
                throw new CustomUserMessageAuthenticationException('Admin account is inactive or not found', previous: $e);
            }

            // Hydrate Mage's admin session with the authenticated admin user
            // and load their ACL. Without this, every Maho ACL check (both the
            // AdminAclListener below and any inline isAllowed() calls in
            // providers/processors) sees an unauthenticated session and denies
            // by default. Mirrors AdminBridgeListener for the JWT path.
            $admin = \Mage::getModel('admin/user')->load($adminId);
            if ($admin->getId()) {
                $session = \Mage::getSingleton('admin/session');
                $session->setUser($admin);
                $session->setAcl(\Mage::getResourceModel('admin/acl')->loadAcl());
            }

            return new ApiUser(
                identifier: (string) $payload->sub,
                roles: $base->getRoles(),
                adminId: $adminId,
                allowedStoreIds: $allowedStoreIds,
            );
        }

        if ($type === 'api_user' && isset($payload->api_user_id)) {
            $apiUserId = (int) $payload->api_user_id;
            $apiUser = \Mage::getModel('apiplatform/user')->load($apiUserId);
            if (!$apiUser->getId() || !$apiUser->getIsActive()) {
                throw new CustomUserMessageAuthenticationException('API user account is inactive or not found');
            }
            // Re-read store scope from the DB rather than trusting the token's
            // allowed_store_ids claim, so changes to the user's store restriction
            // take effect immediately instead of waiting for the JWT to expire
            // (mirrors the live permission re-read above). [] means unrestricted.
            $apiUserStoreIds = $apiUser->getAllowedStoreIds();
            return new ApiUser(
                identifier: (string) $payload->sub,
                // No role: service accounts are authorized by their granular
                // `resource/op` permissions (via ApiUserVoter, keyed off
                // apiUserId), not by a role matched in any security expression.
                roles: [],
                apiUserId: $apiUserId,
                permissions: $this->jwtService->loadApiUserPermissions($apiUser),
                allowedStoreIds: $apiUserStoreIds === [] ? null : $apiUserStoreIds,
            );
        }

        // Default: customer token
        if (!isset($payload->customer_id)) {
            throw new CustomUserMessageAuthenticationException('Invalid token: missing customer subject');
        }
        $customerId = (int) $payload->customer_id;
        try {
            /** @var ApiUser $base */
            $base = $this->customerUserProvider->loadUserByIdentifier('customer_' . $customerId);
        } catch (\Symfony\Component\Security\Core\Exception\UserNotFoundException $e) {
            throw new CustomUserMessageAuthenticationException('Customer account is inactive or not found', previous: $e);
        }

        // The store views come from the account, not from the token: see CustomerUserProvider
        return new ApiUser(
            identifier: (string) $payload->sub,
            roles: $base->getRoles(),
            customerId: $customerId,
            allowedStoreIds: $base->getAllowedStoreIds(),
        );
    }

}
