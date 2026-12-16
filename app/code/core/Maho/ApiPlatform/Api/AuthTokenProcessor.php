<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Api;

use ApiPlatform\Metadata\Operation;
use Maho\ApiPlatform\Service\JwtService;
use Maho\ApiPlatform\Service\StoreContext;
use Maho\ApiPlatform\Service\TokenBlacklist;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

class AuthTokenProcessor extends \Maho\ApiPlatform\Processor
{
    private readonly \Mage_Checkout_Service_Cart $cartService;

    public function __construct(
        Security $security,
        private JwtService $jwtService,
        private TokenBlacklist $tokenBlacklist,
    ) {
        parent::__construct($security);
        $this->cartService = \Mage::getService('checkout/cart');
    }

    #[\Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AuthToken
    {
        $operationName = $operation->getName();

        return match ($operationName) {
            'get_token', '_api_AuthToken_get_token' => $this->handleGetToken($context),
            'refresh_token', '_api_AuthToken_refresh_token' => $this->handleRefreshToken($context),
            'logout', '_api_AuthToken_logout' => $this->handleLogout($context),
            default => throw new BadRequestHttpException('Unknown operation'),
        };
    }

    private function handleGetToken(array $context): AuthToken
    {
        StoreContext::ensureStore();

        $request = $context['request'] ?? null;
        if ($request === null) {
            $body = [];
        } else {
            try {
                $body = (array) \Mage::helper('core')->jsonDecode($request->getContent() ?: '[]');
            } catch (\JsonException) {
                $body = [];
            }
        }

        $this->checkRateLimitByIp('auth_token', 'auth_token_ip', 60);

        $grantType = $body['grant_type'] ?? 'customer';

        return match ($grantType) {
            'customer' => $this->handleCustomerGrant($body),
            'client_credentials' => $this->handleClientCredentialsGrant($body),
            'api_user' => $this->handleApiUserGrant($body),
            default => throw new BadRequestHttpException('Unsupported grant type. Use: customer, client_credentials, api_user', null, 0, ['X-Api-Error-Code' => 'unsupported_grant_type']),
        };
    }

    private function handleCustomerGrant(array $data): AuthToken
    {
        $email = $data['email'] ?? $data['username'] ?? '';
        $password = $data['password'] ?? '';

        $coreHelper = \Mage::helper('core');

        if (!$coreHelper->isValidNotBlank($email) || !$coreHelper->isValidNotBlank($password)) {
            throw new BadRequestHttpException('Email and password are required', null, 0, ['X-Api-Error-Code' => 'invalid_request']);
        }

        if (!$coreHelper->isValidEmail($email)) {
            throw new BadRequestHttpException('Invalid email format', null, 0, ['X-Api-Error-Code' => 'invalid_request']);
        }

        $this->checkRateLimit('auth_token:email:' . strtolower($email), 'customer_login', 60);

        // Scalar, not string: clients routinely send a TOTP code as a JSON number
        $rawTwofaCode = $data['twofa_code'] ?? null;
        $twofaCode = is_scalar($rawTwofaCode) ? trim((string) $rawTwofaCode) : null;

        try {
            $customer = $this->authenticateCustomerAcrossWebsites($email, $password, $twofaCode);

            $token = $this->jwtService->generateCustomerToken($customer);

            $guestCartMaskedId = $data['maskedId'] ?? $data['cartId'] ?? $data['guestCartId'] ?? null;
            $cartId = null;
            $customerCart = null;

            if ($this->cartService->isValidMaskedId($guestCartMaskedId)) {
                try {
                    // Delegate to \Mage_Checkout_Service_Cart::merge, which enforces the full
                    // guest-cart ownership guard (rejecting a masked ID resolving
                    // to another customer's cart), re-collects totals correctly
                    // (setTotalsCollectedFlag(false) before collectTotals), and
                    // deactivates the guest cart atomically.
                    $customerCart = $this->cartService->merge($guestCartMaskedId, (int) $customer->getId());
                    $cartId = (int) $customerCart->getId();
                } catch (\Exception $e) {
                    \Mage::log('Cart merge failed: ' . $e->getMessage(), \Mage::LOG_WARNING);
                }
            }

            if (!$cartId) {
                $customerCart = \Mage::getModel('sales/quote')
                    ->setSharedStoreIds([\Mage::app()->getStore()->getId()])
                    ->loadByCustomer((int) $customer->getId());
                $cartId = $customerCart->getId() ? (int) $customerCart->getId() : null;
            }

            $dto = new AuthToken();
            $dto->token = $token;
            $dto->tokenType = 'Bearer';
            $dto->expiresIn = $this->jwtService->getTokenExpiry();
            $dto->customer = [
                'id' => (int) $customer->getId(),
                'email' => $customer->getEmail(),
                'firstName' => $customer->getFirstname(),
                'lastName' => $customer->getLastname(),
            ];
            $dto->cartId = $cartId;
            $dto->cartMaskedId = $customerCart?->getData('masked_quote_id');
            $dto->cartItemsQty = $customerCart ? (float) $customerCart->getItemsQty() : 0;

            return $dto;
        } catch (UnauthorizedHttpException|HttpException|\Mage_Core_Exception_Forbidden $e) {
            throw $e;
        } catch (\Exception $e) {
            \Mage::logException($e);
            throw new HttpException(500, 'An error occurred during authentication');
        }
    }

    /**
<<<<<<< HEAD
     * Authenticate a customer in a way that works in single- and multi-website
     * setups without requiring the client to send X-Store-Code.
     *
     * - When customer accounts are GLOBAL: a global account is the same in
     *   each website, so only the website of the request store is tried, and
     *   its rules decide.
     * - When customer accounts are PER-WEBSITE: try the request store's
     *   resolved website first; on a miss with EMAIL_NOT_CONFIRMED, propagate
     *   the confirmation error. On any other miss we still try the other
     *   websites that take a password (the email is unique per website, so
     *   trying the rest is cheap and covers clients that didn't send
     *   X-Store-Code).
     *
     * @throws UnauthorizedHttpException for invalid credentials, or when 2FA is
     *         enabled and the twofa_code is missing or wrong (only after the
     *         password itself was proven correct)
     * @throws HttpException 403 when the matched account isn't confirmed
     * @throws \Mage_Core_Exception_Forbidden when the website of the request
     *         store takes a magic link only
=======
     * Check the login with the customer service, in the website of the store of the request, as the storefront of
     * that website does. A wrong email, password or 2FA code is a 401 with an error code.
>>>>>>> efbd565f (Fixed REST guests and customers reading products, categories and blog posts that the storefront does not show (#2153))
     */
    private function authenticateCustomerAcrossWebsites(#[\SensitiveParameter]
        string $email, #[\SensitiveParameter]
        string $password, #[\SensitiveParameter]
        ?string $twofaCode = null): \Mage_Customer_Model_Customer
    {
        $customerService = \Mage::getService('customer/customer');
        $primaryWebsiteId = (int) \Mage::app()->getStore()->getWebsiteId();
        // Before the password: the answer must not tell whether the password is right
        $customerService->assertPasswordAccepted($primaryWebsiteId);
        $websiteIds = [$primaryWebsiteId];
        if (!\Mage::getSingleton('customer/config_share')->isGlobalScope()) {
            foreach (\Mage::app()->getWebsites() as $website) {
                $wid = (int) $website->getId();
                // That website refuses every password, so it would only replace the 401 of a wrong password
                if ($wid !== $primaryWebsiteId && !$customerService->isPasswordless($wid)) {
                    $websiteIds[] = $wid;
                }
            }
        }

<<<<<<< HEAD
        $confirmation = null;
        foreach ($websiteIds as $websiteId) {
            $customer = \Mage::getModel('customer/customer')->setWebsiteId($websiteId);
            try {
                $customer->authenticate($email, $password, $twofaCode);
                return $customer;
            } catch (\Mage_Core_Exception $e) {
                if ($e->getCode() === \Mage_Customer_Model_Customer::EXCEPTION_EMAIL_NOT_CONFIRMED) {
                    // Save and keep trying, another website may have a confirmed account.
                    $confirmation ??= $e;
                } elseif ($e->getCode() === \Mage_Customer_Model_Customer::EXCEPTION_2FA_INVALID) {
                    // The password was correct on this website, so the miss is
                    // purely the second factor; disclosing that is standard
                    // (mfa_required) and lets the client prompt for a code.
                    throw $twofaCode === null || $twofaCode === ''
                        ? new UnauthorizedHttpException('Bearer', 'Two-factor authentication code is required', null, 0, ['X-Api-Error-Code' => 'twofa_required'])
                        : new UnauthorizedHttpException('Bearer', 'Two-factor authentication code is invalid', null, 0, ['X-Api-Error-Code' => 'twofa_invalid']);
                }
            }
        }

        if ($confirmation !== null) {
            throw new HttpException(403, 'This account is not confirmed. Please check your email for the confirmation link.');
        }
        throw new UnauthorizedHttpException('Bearer', 'Invalid email or password', null, 0, ['X-Api-Error-Code' => 'invalid_credentials']);
=======
        return $service->authenticate($email, $password, (int) \Mage::app()->getStore()->getWebsiteId(), $twofaCode);
>>>>>>> efbd565f (Fixed REST guests and customers reading products, categories and blog posts that the storefront does not show (#2153))
    }

    private function handleClientCredentialsGrant(array $data): AuthToken
    {
        $clientId = $data['client_id'] ?? '';
        $clientSecret = $data['client_secret'] ?? '';

        if (empty($clientId) || empty($clientSecret)) {
            throw new BadRequestHttpException('client_id and client_secret are required', null, 0, ['X-Api-Error-Code' => 'invalid_request']);
        }

        // Per-client cap mirrors the customer/api_user grants so an attacker
        // who's identified or guessed a client_id can't brute-force the
        // matching secret faster than the per-client bucket allows, even when
        // rotating IPs to dodge the IP-level limit applied in handleGetToken().
        $this->checkRateLimit('auth_token:client:' . $clientId, 'customer_login', 60);

        try {
            $apiUser = \Mage::getModel('apiplatform/user')->loadByClientId($clientId);

            // Always run password_verify (constant cost) even when the client_id
            // is unknown, using a dummy hash. This keeps the timing and the error
            // message identical whether the row is missing or the secret is wrong,
            // so a valid client_id can't be enumerated via response differences.
            $secretValid = $apiUser->getId()
                ? $apiUser->verifyClientSecret($clientSecret)
                : password_verify($clientSecret, '$2y$12$RlGJvrrS3GC1gKQvcwvjHedpfOFOSifqxMHE5umNj0nelSZsQqdYO');

            if (!$apiUser->getId() || !$secretValid) {
                throw new UnauthorizedHttpException('Bearer', 'Invalid client credentials', null, 0, ['X-Api-Error-Code' => 'invalid_client']);
            }

            // Only disclose account state once the secret is proven correct.
            if (!$apiUser->getIsActive()) {
                throw new UnauthorizedHttpException('Bearer', 'API user account is inactive');
            }

            return $this->generateApiUserTokenResponse($apiUser);
        } catch (UnauthorizedHttpException $e) {
            throw $e;
        } catch (\Exception $e) {
            \Mage::logException($e);
            throw new HttpException(500, 'An error occurred during authentication');
        }
    }

    private function handleApiUserGrant(array $data): AuthToken
    {
        $username = $data['username'] ?? '';
        $apiKey = $data['api_key'] ?? '';

        if (empty($username) || empty($apiKey)) {
            throw new BadRequestHttpException('username and api_key are required', null, 0, ['X-Api-Error-Code' => 'invalid_request']);
        }

        $this->checkRateLimit('auth_token:api_user:' . strtolower($username), 'customer_login', 60);

        try {
            $apiUser = \Mage::getModel('apiplatform/user')->loadByUsername($username);

            // Always run the hash check (constant cost) even when the username is
            // unknown, using a dummy hash. This keeps the timing and the error
            // message identical whether the user is missing or the key is wrong,
            // so a valid username can't be enumerated via response differences.
            $storedHash = $apiUser->getId()
                ? (string) $apiUser->getApiKey()
                : '$2y$12$RlGJvrrS3GC1gKQvcwvjHedpfOFOSifqxMHE5umNj0nelSZsQqdYO';
            $keyValid = \Mage::helper('core')->validateHash($apiKey, $storedHash);

            if (!$apiUser->getId() || !$keyValid) {
                throw new UnauthorizedHttpException('Bearer', 'Invalid API credentials', null, 0, ['X-Api-Error-Code' => 'invalid_client']);
            }

            // Only disclose account state once the key is proven correct.
            if (!$apiUser->getIsActive()) {
                throw new UnauthorizedHttpException('Bearer', 'API user account is inactive');
            }

            return $this->generateApiUserTokenResponse($apiUser);
        } catch (UnauthorizedHttpException $e) {
            throw $e;
        } catch (\Exception $e) {
            \Mage::logException($e);
            throw new HttpException(500, 'An error occurred during authentication');
        }
    }

    private function generateApiUserTokenResponse(\Maho_ApiPlatform_Model_User $apiUser): AuthToken
    {
        $permissions = $this->jwtService->loadApiUserPermissions($apiUser);
        $token = $this->jwtService->generateApiUserToken($apiUser, $permissions);

        $dto = new AuthToken();
        $dto->token = $token;
        $dto->tokenType = 'Bearer';
        $dto->expiresIn = $this->jwtService->getTokenExpiry();
        $dto->apiUser = [
            'id' => (int) $apiUser->getId(),
            'username' => $apiUser->getUsername(),
        ];
        $dto->permissions = $permissions;

        return $dto;
    }

    private function handleRefreshToken(array $context): AuthToken
    {
        $request = $context['request'] ?? null;
        $authHeader = $request?->headers->get('Authorization', '') ?? '';

        if (!str_starts_with($authHeader, 'Bearer ')) {
            throw new BadRequestHttpException('Bearer token required');
        }

        $tokenString = substr($authHeader, 7);

        $this->checkRateLimitByIp('refresh_token', 'auth_token_ip', 60);

        try {
            $payload = $this->jwtService->decodeToken($tokenString);

            if (!isset($payload->jti)) {
                throw new UnauthorizedHttpException('Bearer', 'Token missing required jti claim');
            }
            if ($this->tokenBlacklist->isRevoked($payload->jti)) {
                throw new UnauthorizedHttpException('Bearer', 'Token has been revoked');
            }

            if (!isset($payload->customer_id)) {
                // Refresh is only defined for customer tokens. Admin and API-user
                // integrations must re-authenticate with their own grant instead.
                throw new UnauthorizedHttpException('Bearer', 'Token refresh is only supported for customer tokens; re-authenticate to obtain a new token');
            }

            $customer = \Mage::getModel('customer/customer')->load($payload->customer_id);
            if (!$customer->getId()) {
                throw new UnauthorizedHttpException('Bearer', 'Customer not found');
            }

            // Honour deactivation between issuance and refresh, without this,
            // a banned/disabled customer can keep refreshing tokens indefinitely
            // until the original token's expiry.
            if (!$customer->getIsActive()) {
                throw new UnauthorizedHttpException('Bearer', 'Customer account is inactive');
            }

            // Issue the replacement token first; only revoke the old one once we
            // hold a valid new token, so a generation failure can't strand the
            // customer with no usable token (forcing a full re-login).
            $newToken = $this->jwtService->generateCustomerToken($customer);
            $this->tokenBlacklist->revoke($payload->jti, (int) ($payload->exp ?? time() + 86400));

            $dto = new AuthToken();
            $dto->token = $newToken;
            $dto->tokenType = 'Bearer';
            $dto->expiresIn = $this->jwtService->getTokenExpiry();

            return $dto;
        } catch (UnauthorizedHttpException $e) {
            throw $e;
        } catch (\Exception) {
            throw new UnauthorizedHttpException('Bearer', 'Invalid or expired token');
        }
    }

    private function handleLogout(array $context): AuthToken
    {
        $request = $context['request'] ?? null;
        $authHeader = $request?->headers->get('Authorization', '') ?? '';

        if (str_starts_with($authHeader, 'Bearer ')) {
            $tokenString = substr($authHeader, 7);
            try {
                $payload = $this->jwtService->decodeToken($tokenString);
                if (isset($payload->jti)) {
                    $this->tokenBlacklist->revoke($payload->jti, (int) ($payload->exp ?? time() + 86400));
                }
            } catch (\Exception) {
                // Token is already invalid/expired, consider it logged out
            }
        }

        $dto = new AuthToken();
        $dto->success = true;
        $dto->message = 'Successfully logged out';

        return $dto;
    }

}
