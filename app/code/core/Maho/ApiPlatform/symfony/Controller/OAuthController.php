<?php

/**
 * The OAuth 2.1 endpoints: authorization (with its login and consent pages),
 * token exchange and dynamic client registration.
 *
 * These speak RFC 6749 on the wire (form encoded requests, snake_case errors),
 * not the JSON-LD shapes API Platform produces, so they are plain Symfony
 * controllers rather than API resources.
 *
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_ApiPlatform
 */

declare(strict_types=1);

namespace Maho\ApiPlatform\Controller;

use Mage;
use Maho_ApiPlatform_Model_Oauth_Exception as OauthException;
use Maho_ApiPlatform_Model_Oauth_Server as OauthServer;
use Maho\ApiPlatform\Security\AdminSessionAuthenticator;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class OAuthController
{
    /** Registration is unauthenticated by design, so it needs its own ceiling. */
    private const REGISTER_MAX_ATTEMPTS = 20;
    private const REGISTER_WINDOW = 3600;

    private const TOKEN_MAX_ATTEMPTS = 60;
    private const TOKEN_WINDOW = 60;

    /** Each request to the authorization endpoint and to its prelogin and passkey steps counts, from any caller. */
    private const AUTHORIZE_MAX_ATTEMPTS = 30;
    private const AUTHORIZE_WINDOW = 300;

    private const DECISION_APPROVE = 'approve';
    private const DECISION_DENY = 'deny';

    /**
     * The authorization endpoint. It validates the request, then it shows the login page
     * or, for a logged-in admin, the consent page. Each page posts back to this URL, so the
     * authorization request needs no storage between the steps.
     *
     * The pages never name the admin path, so no public response gives it to a visitor.
     * The login calls the admin session models, so it has the same rules as the admin
     * login: the 2FA code, the passkey, the captcha and the login log.
     */
    #[Route('/api/oauth/authorize', name: 'api_oauth_authorize', methods: ['GET', 'POST'])]
    public function authorize(Request $request): Response
    {
        if (!$this->helper()->isAuthorizationServerEnabled()) {
            return $this->notFound();
        }

        if (!$this->withinRateLimit('oauth_authorize', self::AUTHORIZE_MAX_ATTEMPTS, self::AUTHORIZE_WINDOW)) {
            return $this->error(OauthException::ERROR_INVALID_REQUEST, 'Too many authorization requests', 429);
        }

        // On a failed admin login, the OAuth 1 observer of Mage_Oauth reads an oauth_token parameter,
        // and then it redirects to the OAuth 1 authorize URL. That URL shows the admin path.
        if ($request->query->has('oauth_token') || $request->request->has('oauth_token')) {
            return $this->error(OauthException::ERROR_INVALID_REQUEST, 'oauth_token is an OAuth 1 parameter, and this endpoint does not accept it');
        }

        $params = $request->query->all();

        try {
            $validated = $this->server()->validateAuthorizationRequest($params);
        } catch (OauthException $e) {
            return $this->authorizationError($e, $this->stringParam($params, 'redirect_uri'), $this->stringParam($params, 'state'));
        }

        $this->startAdminArea();
        $loggedIn = AdminSessionAuthenticator::startAdminSession($request, create: true);

        if ($request->isMethod(Request::METHOD_POST)) {
            if (!$this->isFormKeyValid($request)) {
                $message = (string) Mage::helper('adminhtml')->__('Invalid Form Key. Please refresh the page.');
                return $loggedIn
                    ? $this->consentPage($request, $validated, $message)
                    : $this->loginPage($request, $validated, $message);
            }

            if (!$loggedIn) {
                return $this->logIn($request, $validated);
            }

            $decision = $this->stringParam($request->request->all(), 'decision');
            if ($decision === self::DECISION_APPROVE) {
                return $this->approve($validated);
            }
            if ($decision === self::DECISION_DENY) {
                return $this->redirectToClient($validated, $this->accessDenied());
            }
        }

        if (!$loggedIn) {
            return $this->loginPage($request, $validated);
        }

        return $this->consentPage($request, $validated);
    }

    /**
     * Tell the login page if the user needs a 2FA code, before it posts the login.
     * The admin login page asks the same question with the same method.
     */
    #[Route('/api/oauth/authorize/prelogin', name: 'api_oauth_authorize_prelogin', methods: ['POST'])]
    public function prelogin(Request $request): JsonResponse
    {
        if ($error = $this->startLoginStep($request)) {
            return $error;
        }

        $login = $this->postedLogin($request);

        // The captcha observer skips this action name, so the login that follows can use the captcha token.
        Mage::app()->getRequest()->setActionName('prelogin');

        return new JsonResponse(
            ['require_twofa' => $this->adminSession()->requiresTwofa($login['username'], $login['password'])],
            200,
            ['Cache-Control' => 'no-store'],
        );
    }

    /**
     * Start a passkey login: send the WebAuthn arguments, and keep the challenge in the admin session.
     */
    #[Route('/api/oauth/authorize/passkey', name: 'api_oauth_authorize_passkey', methods: ['POST'])]
    public function passkey(Request $request): JsonResponse
    {
        if ($error = $this->startLoginStep($request)) {
            return $error;
        }

        try {
            return new JsonResponse(
                $this->adminSession()->getPasskeyLoginArgs($this->postedLogin($request)['username']),
                200,
                ['Cache-Control' => 'no-store'],
            );
        } catch (\Mage_Core_Exception $e) {
            return $this->loginError($e->getMessage(), 400);
        }
    }

    #[Route('/api/oauth/token', name: 'api_oauth_token', methods: ['POST'])]
    public function token(Request $request): Response
    {
        if (!$this->helper()->isAuthorizationServerEnabled()) {
            return $this->notFound();
        }

        if (!$this->withinRateLimit('oauth_token', self::TOKEN_MAX_ATTEMPTS, self::TOKEN_WINDOW)) {
            return $this->error(OauthException::ERROR_INVALID_REQUEST, 'Too many token requests', 429);
        }

        $params = $this->readFormBody($request);
        $params += $this->readBasicAuth($request);

        try {
            $result = match ((string) ($params['grant_type'] ?? '')) {
                \Maho_ApiPlatform_Model_Oauth_Client::GRANT_AUTHORIZATION_CODE => $this->server()->exchangeAuthorizationCode($params),
                \Maho_ApiPlatform_Model_Oauth_Client::GRANT_REFRESH_TOKEN => $this->server()->exchangeRefreshToken($params),
                default => throw new OauthException(
                    OauthException::ERROR_UNSUPPORTED_GRANT_TYPE,
                    'Supported grant types: authorization_code, refresh_token',
                ),
            };
        } catch (OauthException $e) {
            return $this->error($e->getError(), $e->getDescription(), $e->getHttpStatus());
        }

        // RFC 6749 section 5.1: a token response is never cached.
        return new JsonResponse($result, 200, [
            'Cache-Control' => 'no-store',
            'Pragma' => 'no-cache',
        ]);
    }

    #[Route('/api/oauth/register', name: 'api_oauth_register', methods: ['POST'])]
    public function register(Request $request): Response
    {
        if (!$this->helper()->isDynamicRegistrationEnabled()) {
            return $this->notFound();
        }

        if (!$this->withinRateLimit('oauth_register', self::REGISTER_MAX_ATTEMPTS, self::REGISTER_WINDOW)) {
            return $this->error(OauthException::ERROR_INVALID_REQUEST, 'Too many registration requests', 429);
        }

        try {
            $metadata = (array) Mage::helper('core')->jsonDecode($request->getContent() ?: '{}');
        } catch (\JsonException) {
            return $this->error(OauthException::ERROR_INVALID_CLIENT_METADATA, 'Request body must be JSON');
        }

        try {
            $client = $this->server()->registerClient($metadata);
        } catch (OauthException $e) {
            return $this->error($e->getError(), $e->getDescription(), $e->getHttpStatus());
        }

        return new JsonResponse($client, 201, ['Cache-Control' => 'no-store']);
    }

    /**
     * An error may only travel to a redirect URI that has been matched against
     * the client's registered list. Anything earlier renders instead, because
     * redirecting to an unverified URI is an open redirect.
     */
    private function authorizationError(OauthException $e, string $redirectUri, string $state): Response
    {
        if (!$e->isRedirectable() || $redirectUri === '') {
            return $this->error($e->getError(), $e->getDescription(), $e->getHttpStatus());
        }

        return new RedirectResponse($this->clientRedirectUrl($redirectUri, $state, [
            'error' => $e->getError(),
            'error_description' => $e->getDescription(),
        ]));
    }

    /**
     * @param array<string, string> $query
     */
    private function clientRedirectUrl(string $redirectUri, string $state, array $query): string
    {
        if ($state !== '') {
            $query['state'] = $state;
        }

        $separator = str_contains($redirectUri, '?') ? '&' : '?';

        return $redirectUri . $separator . http_build_query($query);
    }

    /**
     * @param array{client: \Maho_ApiPlatform_Model_Oauth_Client, redirect_uri: string, scope: string, resource: string, code_challenge: string, state: string} $validated
     */
    private function logIn(Request $request, array $validated): Response
    {
        $session = $this->adminSession();

        // login() refuses the login over the limit too, but it gives no message without a Maho request.
        if ($session->getLoginRateLimiter()->tooManyAttempts()) {
            return $this->loginPage($request, $validated, (string) Mage::helper('core')->__('Too many requests. Please try again later.'), 429);
        }

        $login = $this->postedLogin($request);

        // The request has no action name, so a posted `action` field sets it. The value `prelogin` skips the captcha check.
        Mage::app()->getRequest()->setActionName('login');

        $session->login($login['username'], $login['password'], null, $login['twofa_verification_code']);
        Mage::getSingleton('core/session')->renewFormKey();

        if (!$session->isLoggedIn()) {
            return $this->loginPage(
                $request,
                $validated,
                (string) Mage::helper('adminhtml')->__('You did not sign in correctly or your account is temporarily disabled.'),
                401,
            );
        }

        // A GET shows the consent page, so a reload of that page does not send the password again.
        return new RedirectResponse($request->getRequestUri(), Response::HTTP_SEE_OTHER);
    }

    /**
     * @param array{client: \Maho_ApiPlatform_Model_Oauth_Client, redirect_uri: string, scope: string, resource: string, code_challenge: string, state: string} $validated
     */
    private function approve(array $validated): Response
    {
        $session = $this->adminSession();

        if ($refusal = $this->refusal($session, $validated)) {
            return $refusal;
        }

        try {
            $code = $this->server()->issueAuthorizationCode($validated, (int) $session->getUser()->getId());
        } catch (\Exception $e) {
            Mage::logException($e);
            return $this->redirectToClient($validated, [
                'error' => OauthException::ERROR_SERVER_ERROR,
                'error_description' => (string) $this->helper()->__('The authorization could not be completed.'),
            ]);
        }

        return $this->redirectToClient($validated, ['code' => (string) $code->getPlainToken()]);
    }

    /**
     * @param array{client: \Maho_ApiPlatform_Model_Oauth_Client, redirect_uri: string, scope: string, resource: string, code_challenge: string, state: string} $validated
     */
    private function loginPage(Request $request, array $validated, ?string $errorMessage = null, int $status = 200): Response
    {
        $path = strtok($request->getRequestUri(), '?');

        /** @var \Maho_ApiPlatform_Block_Oauth_Login $block */
        $block = Mage::app()->getLayout()->createBlock('apiplatform/oauth_login');
        $block->setAuthorizationRequest($validated)
            ->setFormActionUrl($request->getRequestUri())
            ->setPreloginUrl($path . '/prelogin')
            ->setPasskeyUrl($path . '/passkey')
            ->setCancelUrl($this->clientRedirectUrl($validated['redirect_uri'], $validated['state'], $this->accessDenied()))
            ->setErrorMessage($errorMessage);

        return $this->page($block, $status);
    }

    /**
     * A client that the admin already approved for this exact scope and resource
     * does not ask again. A change in either shows the page again.
     *
     * @param array{client: \Maho_ApiPlatform_Model_Oauth_Client, redirect_uri: string, scope: string, resource: string, code_challenge: string, state: string} $validated
     */
    private function consentPage(Request $request, array $validated, ?string $errorMessage = null): Response
    {
        $session = $this->adminSession();
        if ($refusal = $this->refusal($session, $validated)) {
            return $refusal;
        }

        $consentId = $this->server()->findExistingConsentId(
            (string) $validated['client']->getData('client_id'),
            (int) $session->getUser()->getId(),
            $validated['scope'],
            $validated['resource'],
        );
        if ($consentId !== null && $errorMessage === null) {
            return $this->approve($validated);
        }

        /** @var \Maho_ApiPlatform_Block_Oauth_Consent $block */
        $block = Mage::app()->getLayout()->createBlock('apiplatform/oauth_consent');
        $block->setAuthorizationRequest($validated)
            ->setFormActionUrl($request->getRequestUri())
            ->setErrorMessage($errorMessage);

        return $this->page($block);
    }

    /**
     * An admin who may not approve connections must not get a token, even one limited to their own ACL.
     * An admin whom the store blocks until the admin sets up 2FA gets none either: the admin pages
     * send that admin to the account page, and this page has no such step.
     *
     * @param array{client: \Maho_ApiPlatform_Model_Oauth_Client, redirect_uri: string, scope: string, resource: string, code_challenge: string, state: string} $validated
     */
    private function refusal(\Mage_Admin_Model_Session $session, array $validated): ?RedirectResponse
    {
        /** @var \Mage_Admin_Helper_Data $adminHelper */
        $adminHelper = Mage::helper('admin');

        if (!$session->isAllowed(OauthServer::CONNECT_RESOURCE)) {
            $message = (string) $this->helper()->__('Your admin role may not approve API connections.');
        } elseif ($adminHelper->getTwofaEnforcementState($session->getUser()) === \Mage_Admin_Helper_Data::TWOFA_STATE_BLOCK) {
            $message = (string) $this->helper()->__('Set up 2FA for your admin account before you approve API connections.');
        } else {
            return null;
        }

        return $this->redirectToClient($validated, $this->accessDenied($message));
    }

    /**
     * The query that tells the client that the admin did not approve the connection.
     *
     * @return array{error: string, error_description: string}
     */
    private function accessDenied(?string $message = null): array
    {
        return [
            'error' => OauthException::ERROR_ACCESS_DENIED,
            'error_description' => $message ?? (string) $this->helper()->__('You denied the connection.'),
        ];
    }

    private function page(\Mage_Core_Block_Template $block, int $status = 200): Response
    {
        return new Response($block->toHtml(), $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
            // A login page in a frame of another site can collect clicks.
            'Content-Security-Policy' => "frame-ancestors 'none'",
            'X-Frame-Options' => 'DENY',
            // The URL holds the authorization request.
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /**
     * @param array{client: \Maho_ApiPlatform_Model_Oauth_Client, redirect_uri: string, scope: string, resource: string, code_challenge: string, state: string} $validated
     * @param array<string, string> $query
     */
    private function redirectToClient(array $validated, array $query): RedirectResponse
    {
        return new RedirectResponse(
            $this->clientRedirectUrl($validated['redirect_uri'], $validated['state'], $query),
            Response::HTTP_SEE_OTHER,
        );
    }

    /**
     * The pages use the admin design and the admin translations. The login runs the observers
     * of the admin login, such as the captcha check and the login log.
     */
    private function startAdminArea(): void
    {
        Mage::app()->loadAreaPart(\Mage_Core_Model_App_Area::AREA_ADMINHTML, \Mage_Core_Model_App_Area::PART_EVENTS);
        Mage::app()->loadAreaPart(\Mage_Core_Model_App_Area::AREA_ADMINHTML, \Mage_Core_Model_App_Area::PART_TRANSLATE);
        $design = Mage::getDesign()
            ->setArea(\Mage_Core_Model_App_Area::AREA_ADMINHTML)
            ->setPackageName((string) Mage::getConfig()->getNode('stores/admin/design/package/name'))
            ->setTheme((string) Mage::getConfig()->getNode('stores/admin/design/theme/openmage'));
        foreach (['layout', 'template', 'skin', 'locale'] as $type) {
            if ($value = (string) Mage::getConfig()->getNode("stores/admin/design/theme/{$type}")) {
                $design->setTheme($type, $value);
            }
        }
    }

    private function isFormKeyValid(Request $request): bool
    {
        /** @var \Mage_Core_Model_Session $session */
        $session = Mage::getSingleton('core/session');

        return $session->validateFormKey($this->stringParam($request->request->all(), 'form_key'));
    }

    /**
     * @return array{username: string, password: string, twofa_verification_code: string}
     */
    private function postedLogin(Request $request): array
    {
        $login = $request->request->all()['login'] ?? null;
        $login = is_array($login) ? $login : [];

        return [
            'username' => $this->stringParam($login, 'username'),
            'password' => $this->stringParam($login, 'password'),
            'twofa_verification_code' => $this->stringParam($login, 'twofa_verification_code'),
        ];
    }

    /**
     * Check a JSON step of the login page: the server is on, the client is within the limit of the
     * authorization endpoint, and the form key is the one of the admin session.
     * Return the error answer, or null when the step can go on.
     */
    private function startLoginStep(Request $request): ?JsonResponse
    {
        if (!$this->helper()->isAuthorizationServerEnabled()) {
            return $this->notFound();
        }

        if (!$this->withinRateLimit('oauth_authorize', self::AUTHORIZE_MAX_ATTEMPTS, self::AUTHORIZE_WINDOW)) {
            return $this->loginError((string) Mage::helper('core')->__('Too many requests. Please try again later.'), 429);
        }

        $this->startAdminArea();
        AdminSessionAuthenticator::startAdminSession($request, create: true);
        if (!$this->isFormKeyValid($request)) {
            return $this->loginError((string) Mage::helper('adminhtml')->__('Invalid Form Key. Please refresh the page.'), 403);
        }

        return null;
    }

    private function loginError(string $message, int $status): JsonResponse
    {
        return new JsonResponse(['error' => true, 'message' => $message], $status, ['Cache-Control' => 'no-store']);
    }

    private function adminSession(): \Mage_Admin_Model_Session
    {
        /** @var \Mage_Admin_Model_Session $session */
        $session = Mage::getSingleton('admin/session');
        return $session;
    }

    /**
     * @return array<string, mixed>
     */
    private function readFormBody(Request $request): array
    {
        // RFC 6749 requires form encoding. JSON is accepted as well, because
        // some clients send it and refusing costs interoperability for nothing.
        if ($request->request->count() > 0) {
            return $request->request->all();
        }

        try {
            $decoded = Mage::helper('core')->jsonDecode($request->getContent() ?: '{}');
        } catch (\JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * client_secret_basic puts the credentials in the Authorization header
     * rather than the body.
     *
     * @return array<string, mixed>
     */
    private function readBasicAuth(Request $request): array
    {
        $credentials = Mage::helper('core/http')->parseBasicAuthorization((string) $request->headers->get('Authorization', ''));
        if ($credentials === null) {
            return [];
        }

        [$clientId, $secret] = $credentials;

        return ['client_id' => urldecode($clientId), 'client_secret' => urldecode($secret)];
    }

    private function withinRateLimit(string $namespace, int $maxAttempts, int $window): bool
    {
        return Mage::helper('core')->rateLimiter($namespace, $maxAttempts, $window)->attempt();
    }

    /**
     * A query string can carry an array where a string belongs (`?state[]=x`),
     * and casting one to string raises a warning that developer mode turns into
     * an exception.
     *
     * @param array<string, mixed> $params
     */
    private function stringParam(array $params, string $key): string
    {
        $value = $params[$key] ?? null;

        return is_scalar($value) ? (string) $value : '';
    }

    private function error(string $error, string $description, int $status = 400): JsonResponse
    {
        return new JsonResponse(
            ['error' => $error, 'error_description' => $description],
            $status,
            ['Cache-Control' => 'no-store'],
        );
    }

    private function notFound(): JsonResponse
    {
        return new JsonResponse(['error' => 'not_found'], 404);
    }

    private function server(): OauthServer
    {
        /** @var OauthServer $server */
        $server = Mage::getSingleton('apiplatform/oauth_server');
        return $server;
    }

    private function helper(): \Maho_ApiPlatform_Helper_Data
    {
        /** @var \Maho_ApiPlatform_Helper_Data $helper */
        $helper = Mage::helper('apiplatform');
        return $helper;
    }
}
