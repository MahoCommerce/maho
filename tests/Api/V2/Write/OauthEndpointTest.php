<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

/**
 * The endpoints under /api/oauth, over HTTP.
 *
 * These check the wire format RFC 6749 requires, which the model-level tests in
 * OauthAuthorizationCodeTest cannot see: form encoding, snake_case error bodies
 * and an `access_token` field. They also go through the login and consent pages
 * of the authorization endpoint with a cookie jar, as a browser does.
 */

function enableOauthServer(bool $enabled): void
{
    $config = Mage::getModel('core/config');
    $config->saveConfig(Maho_ApiPlatform_Helper_Data::XML_PATH_AUTHORIZATION_ENABLED, $enabled ? '1' : '0', 'default', 0);
    $config->saveConfig(Maho_ApiPlatform_Helper_Data::XML_PATH_DYNAMIC_REGISTRATION, '1', 'default', 0);
    Mage::app()->getCache()->cleanType('config');
}

function oauthForm(string $path, array $fields): array
{
    return apiPostRaw($path, http_build_query($fields), null, ['Content-Type' => 'application/x-www-form-urlencoded']);
}

const OAUTH_PAGE_USER = 'oauth_page_test';
const OAUTH_PAGE_PASSWORD = 'OauthPage-test-12345';
const OAUTH_PAGE_REDIRECT = 'http://127.0.0.1:41234/callback';

/**
 * Send a request of a browser to a page of /api/oauth/authorize. $jar keeps the cookies.
 *
 * @param array<string, string> $jar
 * @param array<string, mixed>|null $fields the form fields of a POST, or null for a GET
 * @return array{status: int, raw: string, headers: array<string, list<string>>}
 */
function oauthPageRequest(string $path, array &$jar, ?array $fields = null): array
{
    $headers = ['Accept' => 'text/html'];
    if ($jar !== []) {
        $headers['Cookie'] = implode('; ', array_map(fn(string $name, string $value): string => $name . '=' . $value, array_keys($jar), $jar));
    }

    if ($fields === null) {
        $response = apiGetRaw($path, null, $headers);
    } else {
        $headers['Content-Type'] = 'application/x-www-form-urlencoded';
        $response = apiPostRaw($path, http_build_query($fields), null, $headers);
        $parsed = [];
        foreach ($response['headers'] as $line) {
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $parsed[strtolower(trim(substr($line, 0, $pos)))][] = trim(substr($line, $pos + 1));
            }
        }
        $response['headers'] = $parsed;
    }

    foreach ($response['headers']['set-cookie'] ?? [] as $cookie) {
        [$pair] = explode(';', $cookie, 2);
        [$name, $value] = array_map(trim(...), explode('=', $pair, 2) + [1 => '']);
        if ($value === '' || $value === 'deleted') {
            unset($jar[$name]);
        } else {
            $jar[$name] = $value;
        }
    }

    return ['status' => $response['status'], 'raw' => $response['raw'], 'headers' => $response['headers']];
}

function oauthFormKey(string $html): string
{
    preg_match('/name="form_key" type="hidden" value="([^"]+)"/', $html, $matches);

    return $matches[1] ?? '';
}

/**
 * Register a client, or take $clientId, and build the URL of an authorization request for it.
 *
 * @return array{client_id: string, verifier: string, path: string}
 */
function oauthPageRequestPath(string $clientName = 'Page Test', ?string $clientId = null): array
{
    $client = $clientId !== null
        ? ['client_id' => $clientId]
        : apiPost('/api/oauth/register', [
            'client_name' => $clientName,
            'redirect_uris' => [OAUTH_PAGE_REDIRECT],
        ])['json'];

    $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

    return [
        'client_id' => $client['client_id'],
        'verifier' => $verifier,
        'path' => '/api/oauth/authorize?' . http_build_query([
            'client_id' => $client['client_id'],
            'redirect_uri' => OAUTH_PAGE_REDIRECT,
            'response_type' => 'code',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => 'xyz',
        ]),
    ];
}

function oauthAdminPath(): string
{
    $config = Mage::getConfig();

    return (bool) (string) $config->getNode(Mage_Adminhtml_Helper_Data::XML_PATH_USE_CUSTOM_ADMIN_PATH)
        ? (string) $config->getNode(Mage_Adminhtml_Helper_Data::XML_PATH_CUSTOM_ADMIN_PATH)
        : (string) $config->getNode(Mage_Adminhtml_Helper_Data::XML_PATH_ADMINHTML_ROUTER_FRONTNAME);
}

describe('OAuth machine endpoints', function (): void {

    // The authorization endpoint counts each page request, and this file sends more than its limit.
    beforeEach(fn() => Mage::app()->getCache()->clean([\Maho\Security\RateLimiter::CACHE_TAG]));

    beforeEach(fn() => enableOauthServer(true));
    afterEach(fn() => enableOauthServer(false));

    it('registers a client and returns RFC 7591 metadata', function (): void {
        $response = apiPost('/api/oauth/register', [
            'client_name' => 'Endpoint Test',
            'redirect_uris' => ['http://127.0.0.1:41234/callback'],
        ]);

        expect($response['status'])->toBe(201);
        expect($response['json']['client_id'])->toBeString()->not->toBeEmpty();
        expect($response['json']['grant_types'])->toBe(['authorization_code', 'refresh_token']);
    });

    it('accepts a form encoded token request', function (): void {
        // RFC 6749 section 4.1.3 requires application/x-www-form-urlencoded, so a
        // JSON-only endpoint is unreachable for a conformant client.
        $response = oauthForm('/api/oauth/token', ['grant_type' => 'authorization_code', 'code' => 'not-a-real-code']);

        // The grant is rejected on its merits, not because the body was
        // unreadable: an unparsed body would report unsupported_grant_type.
        // An unknown client is 401, per RFC 6749 section 5.2.
        expect($response['status'])->toBe(401);
        expect($response['json']['error'])->toBe('invalid_client');
    });

    it('reports an unsupported grant type in the RFC 6749 error shape', function (): void {
        $response = oauthForm('/api/oauth/token', ['grant_type' => 'password']);

        expect($response['status'])->toBe(400);
        expect($response['json']['error'])->toBe('unsupported_grant_type');
        expect($response['json'])->toHaveKey('error_description');
    });

    it('renders an error rather than redirecting when the redirect URI is unknown', function (): void {
        $client = apiPost('/api/oauth/register', [
            'client_name' => 'Redirect Test',
            'redirect_uris' => ['http://127.0.0.1:41234/callback'],
        ])['json'];

        $response = apiGet('/api/oauth/authorize?' . http_build_query([
            'client_id' => $client['client_id'],
            'redirect_uri' => 'https://attacker.example.com/cb',
            'response_type' => 'code',
            'code_challenge' => str_repeat('a', 43),
            'code_challenge_method' => 'S256',
        ]));

        // Redirecting an error to an unverified URI is an open redirect.
        expect($response['status'])->toBe(400);
        expect($response['json']['error'])->toBe('invalid_request');
    });

    it('shows a login page without the admin path to a browser without an admin session', function (): void {
        $request = oauthPageRequestPath('Path <b>Test</b>');
        $jar = [];

        $response = oauthPageRequest($request['path'], $jar);

        expect($response['status'])->toBe(200);
        expect($response['headers'])->not->toHaveKey('location');
        expect($response['headers']['content-security-policy'][0] ?? '')->toContain("frame-ancestors 'none'");
        expect($response['raw'])->toContain('name="login[username]"')
            ->and($response['raw'])->toContain('name="login[password]"')
            ->and($response['raw'])->not->toContain('/' . oauthAdminPath() . '/')
            ->and($response['raw'])->not->toContain('apiplatform_oauth')
            ->and($response['raw'])->not->toContain('<b>Test</b>')
            ->and($response['raw'])->toContain('Path &lt;b&gt;Test&lt;/b&gt;')
            ->and($response['raw'])->toContain('state=xyz')
            ->and($response['raw'])->toContain(htmlspecialchars(OAUTH_PAGE_REDIRECT . '?error=access_denied'));
    });

    it('logs in, approves, and sends a code that the token endpoint accepts', function (): void {
        createBrowserAdmin(OAUTH_PAGE_USER, OAUTH_PAGE_PASSWORD);
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            $login = oauthPageRequest($request['path'], $jar);
            $loggedIn = oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($login['raw']),
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => OAUTH_PAGE_PASSWORD],
            ]);

            // A GET shows the consent page, so a reload does not post the password again.
            expect($loggedIn['status'])->toBe(303);
            expect($loggedIn['headers']['location'][0] ?? '')->toEndWith($request['path']);

            $consent = oauthPageRequest($request['path'], $jar);
            expect($consent['status'])->toBe(200);
            expect($consent['raw'])->toContain('value="approve"')
                ->and($consent['raw'])->toContain(OAUTH_PAGE_USER)
                ->and($consent['raw'])->not->toContain('/' . oauthAdminPath() . '/');

            $approved = oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($consent['raw']),
                'decision' => 'approve',
            ]);
            expect($approved['status'])->toBe(303);

            $location = $approved['headers']['location'][0] ?? '';
            expect($location)->toStartWith(OAUTH_PAGE_REDIRECT . '?');
            parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
            expect($query['state'] ?? null)->toBe('xyz');

            $token = oauthForm('/api/oauth/token', [
                'grant_type' => 'authorization_code',
                'client_id' => $request['client_id'],
                'code' => (string) ($query['code'] ?? ''),
                'redirect_uri' => OAUTH_PAGE_REDIRECT,
                'code_verifier' => $request['verifier'],
            ]);
            expect($token['status'])->toBe(200);
            expect($token['json']['access_token'] ?? null)->toBeString()->not->toBeEmpty();
        } finally {
            deleteBrowserAdmin(OAUTH_PAGE_USER);
        }
    });

    it('shows the login page again after a wrong password', function (): void {
        createBrowserAdmin(OAUTH_PAGE_USER, OAUTH_PAGE_PASSWORD);
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            $login = oauthPageRequest($request['path'], $jar);
            $refused = oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($login['raw']),
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => 'not-the-password-1'],
            ]);

            expect($refused['status'])->toBe(401);
            expect($refused['headers'])->not->toHaveKey('location');
            expect($refused['raw'])->toContain('name="login[password]"')
                ->and($refused['raw'])->toContain('You did not sign in correctly')
                ->and($refused['raw'])->not->toContain('value="approve"');
        } finally {
            deleteBrowserAdmin(OAUTH_PAGE_USER);
        }
    });

    it('refuses a login without the form key of the page', function (): void {
        createBrowserAdmin(OAUTH_PAGE_USER, OAUTH_PAGE_PASSWORD);
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            oauthPageRequest($request['path'], $jar);
            $refused = oauthPageRequest($request['path'], $jar, [
                'form_key' => 'not-the-form-key',
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => OAUTH_PAGE_PASSWORD],
            ]);

            expect($refused['status'])->toBe(200);
            expect($refused['headers'])->not->toHaveKey('location');

            // The session did not log in, so the next GET shows the login page again.
            expect(oauthPageRequest($request['path'], $jar)['raw'])->toContain('name="login[password]"');
        } finally {
            deleteBrowserAdmin(OAUTH_PAGE_USER);
        }
    });

    it('sends access_denied to the client when the admin denies', function (): void {
        createBrowserAdmin(OAUTH_PAGE_USER, OAUTH_PAGE_PASSWORD);
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            $login = oauthPageRequest($request['path'], $jar);
            oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($login['raw']),
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => OAUTH_PAGE_PASSWORD],
            ]);
            $consent = oauthPageRequest($request['path'], $jar);
            $denied = oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($consent['raw']),
                'decision' => 'deny',
            ]);

            expect($denied['status'])->toBe(303);
            expect($denied['headers']['location'][0] ?? '')->toStartWith(OAUTH_PAGE_REDIRECT . '?error=access_denied')
                ->and($denied['headers']['location'][0] ?? '')->toContain('state=xyz')
                ->and($denied['headers']['location'][0] ?? '')->not->toContain('code=');
        } finally {
            deleteBrowserAdmin(OAUTH_PAGE_USER);
        }
    });

    it('tells the login page that a user without 2FA needs no code', function (): void {
        createBrowserAdmin(OAUTH_PAGE_USER, OAUTH_PAGE_PASSWORD);
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            $login = oauthPageRequest($request['path'], $jar);
            $prelogin = oauthPageRequest('/api/oauth/authorize/prelogin', $jar, [
                'form_key' => oauthFormKey($login['raw']),
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => OAUTH_PAGE_PASSWORD],
            ]);

            expect($prelogin['status'])->toBe(200);
            expect(json_decode($prelogin['raw'], true))->toBe(['require_twofa' => false]);
        } finally {
            deleteBrowserAdmin(OAUTH_PAGE_USER);
        }
    });

    it('refuses an approval without the form key of the page', function (): void {
        createBrowserAdmin(OAUTH_PAGE_USER, OAUTH_PAGE_PASSWORD);
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            $login = oauthPageRequest($request['path'], $jar);
            oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($login['raw']),
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => OAUTH_PAGE_PASSWORD],
            ]);
            $refused = oauthPageRequest($request['path'], $jar, ['form_key' => 'not-the-form-key', 'decision' => 'approve']);

            expect($refused['headers'])->not->toHaveKey('location');
            expect($refused['raw'])->toContain('Invalid Form Key')
                ->and($refused['raw'])->not->toContain('value="approve"');
        } finally {
            deleteBrowserAdmin(OAUTH_PAGE_USER);
        }
    });

    it('sends access_denied to the client when the role of the admin may not approve connections', function (): void {
        adminTokenWithAcl(['admin/dashboard'], 'oauth_page_noconnect');
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            $login = oauthPageRequest($request['path'], $jar);
            oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($login['raw']),
                'login' => ['username' => 'oauth_page_noconnect', 'password' => 'pest-acl-password-1234'],
            ]);
            $response = oauthPageRequest($request['path'], $jar);

            expect($response['status'])->toBe(303);
            expect($response['headers']['location'][0] ?? '')->toStartWith(OAUTH_PAGE_REDIRECT . '?error=access_denied')
                ->and($response['headers']['location'][0] ?? '')->not->toContain('code=');
        } finally {
            cleanupTestData();
        }
    });

    it('sends a code at once for a client that the admin already approved', function (): void {
        createBrowserAdmin(OAUTH_PAGE_USER, OAUTH_PAGE_PASSWORD);
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            $login = oauthPageRequest($request['path'], $jar);
            oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($login['raw']),
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => OAUTH_PAGE_PASSWORD],
            ]);
            $consent = oauthPageRequest($request['path'], $jar);
            oauthPageRequest($request['path'], $jar, ['form_key' => oauthFormKey($consent['raw']), 'decision' => 'approve']);

            $again = oauthPageRequest(oauthPageRequestPath('Page Test', $request['client_id'])['path'], $jar);

            expect($again['status'])->toBe(303);
            expect($again['headers']['location'][0] ?? '')->toStartWith(OAUTH_PAGE_REDIRECT . '?')
                ->and($again['headers']['location'][0] ?? '')->toContain('code=');
        } finally {
            deleteBrowserAdmin(OAUTH_PAGE_USER);
        }
    });

    it('shares the limit of rejected passwords with the admin login', function (): void {
        $config = Mage::getModel('core/config');
        $config->saveConfig(Mage_Admin_Model_Session::XML_PATH_LOGIN_RATE_LIMIT, '1', 'default', 0);
        Mage::app()->getCache()->cleanType('config');
        createBrowserAdmin(OAUTH_PAGE_USER, OAUTH_PAGE_PASSWORD);
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            $login = oauthPageRequest($request['path'], $jar);
            $refused = oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($login['raw']),
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => 'not-the-password-1'],
            ]);
            expect($refused['status'])->toBe(401);

            $limited = oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($refused['raw']),
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => OAUTH_PAGE_PASSWORD],
            ]);
            expect($limited['status'])->toBe(429);
            expect($limited['headers'])->not->toHaveKey('location');
        } finally {
            deleteBrowserAdmin(OAUTH_PAGE_USER);
            $config->deleteConfig(Mage_Admin_Model_Session::XML_PATH_LOGIN_RATE_LIMIT, 'default', 0);
            Mage::app()->getCache()->cleanType('config');
        }
    });

    it('refuses an oauth_token parameter, which would redirect a failed login to the admin', function (): void {
        $request = oauthPageRequestPath();
        $jar = [];

        $inQuery = oauthPageRequest($request['path'] . '&oauth_token=abc', $jar);
        expect($inQuery['status'])->toBe(400);
        expect($inQuery['headers'])->not->toHaveKey('location');

        $login = oauthPageRequest($request['path'], $jar);
        $inPost = oauthPageRequest($request['path'], $jar, [
            'form_key' => oauthFormKey($login['raw']),
            'oauth_token' => 'abc',
            'login' => ['username' => OAUTH_PAGE_USER, 'password' => 'not-the-password-1'],
        ]);
        expect($inPost['status'])->toBe(400);
        expect($inPost['headers'])->not->toHaveKey('location');
        expect($inPost['raw'])->not->toContain('/' . oauthAdminPath() . '/');
    });

    it('checks the captcha also when the login posts an action field', function (): void {
        $config = Mage::getModel('core/config');
        $config->saveConfig(Maho_Captcha_Helper_Data::XML_PATH_ENABLED, '1', 'default', 0);
        Mage::app()->getCache()->cleanType('config');
        createBrowserAdmin(OAUTH_PAGE_USER, OAUTH_PAGE_PASSWORD);
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            $login = oauthPageRequest($request['path'], $jar);
            $refused = oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($login['raw']),
                'action' => 'prelogin',
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => OAUTH_PAGE_PASSWORD],
            ]);

            expect($refused['status'])->toBe(401);
            expect($refused['headers'])->not->toHaveKey('location');
        } finally {
            deleteBrowserAdmin(OAUTH_PAGE_USER);
            $config->deleteConfig(Maho_Captcha_Helper_Data::XML_PATH_ENABLED, 'default', 0);
            Mage::app()->getCache()->cleanType('config');
        }
    });

    it('sends access_denied to the client when the store blocks the admin until 2FA is set up', function (): void {
        $config = Mage::getModel('core/config');
        $config->saveConfig(Mage_Admin_Helper_Data::XML_PATH_TWOFA_REQUIRED, '1', 'default', 0);
        Mage::app()->getCache()->cleanType('config');
        createBrowserAdmin(OAUTH_PAGE_USER, OAUTH_PAGE_PASSWORD);
        try {
            $request = oauthPageRequestPath();
            $jar = [];

            $login = oauthPageRequest($request['path'], $jar);
            oauthPageRequest($request['path'], $jar, [
                'form_key' => oauthFormKey($login['raw']),
                'login' => ['username' => OAUTH_PAGE_USER, 'password' => OAUTH_PAGE_PASSWORD],
            ]);
            $response = oauthPageRequest($request['path'], $jar);

            expect($response['status'])->toBe(303);
            expect($response['headers']['location'][0] ?? '')->toStartWith(OAUTH_PAGE_REDIRECT . '?error=access_denied')
                ->and($response['headers']['location'][0] ?? '')->not->toContain('code=');
        } finally {
            deleteBrowserAdmin(OAUTH_PAGE_USER);
            $config->deleteConfig(Mage_Admin_Helper_Data::XML_PATH_TWOFA_REQUIRED, 'default', 0);
            Mage::app()->getCache()->cleanType('config');
        }
    });

    it('keeps the state of the client unchanged in the links of the login page', function (): void {
        $request = oauthPageRequestPath();
        $jar = [];

        $response = oauthPageRequest(str_replace('state=xyz', 'state=metadata%3Aopaque', $request['path']), $jar);

        expect($response['raw'])->toContain('state=metadata%3Aopaque')
            ->and($response['raw'])->not->toContain('state=metadata:opaque');
    });

    it('hides every endpoint while the feature is off', function (): void {
        enableOauthServer(false);

        expect(apiPost('/api/oauth/register', ['client_name' => 'x', 'redirect_uris' => ['https://a.test/cb']])['status'])->toBe(404);
        expect(oauthForm('/api/oauth/token', ['grant_type' => 'authorization_code'])['status'])->toBe(404);
        expect(apiGet('/api/oauth/authorize')['status'])->toBe(404);
        expect(oauthForm('/api/oauth/authorize/prelogin', [])['status'])->toBe(404);
        expect(oauthForm('/api/oauth/authorize/passkey', [])['status'])->toBe(404);
    });

});
