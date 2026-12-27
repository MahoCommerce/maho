<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * Return a helper whose authFailed() throws, so that a test can see the refusal instead of an exit.
 */
function httpAuthHelper(): Mage_Core_Helper_Http
{
    return new class extends Mage_Core_Helper_Http {
        #[\Override]
        public function authFailed(): never
        {
            throw new RuntimeException('auth failed');
        }
    };
}

function basicHeader(string $credentials): string
{
    return 'Basic ' . base64_encode($credentials);
}

describe('Mage_Core_Helper_Http::parseBasicAuthorization()', function (): void {
    it('splits the credentials at the first colon only (RFC 7617)', function (): void {
        expect(httpAuthHelper()->parseBasicAuthorization(basicHeader('admin:pa:ss:word')))
            ->toBe(['admin', 'pa:ss:word']);
    });

    it('accepts the scheme name in any case', function (): void {
        expect(httpAuthHelper()->parseBasicAuthorization('basic ' . base64_encode('admin:secret')))
            ->toBe(['admin', 'secret']);
    });

    it('keeps an empty password', function (): void {
        expect(httpAuthHelper()->parseBasicAuthorization(basicHeader('admin:')))->toBe(['admin', '']);
    });

    it('refuses a header with another scheme', function (): void {
        expect(httpAuthHelper()->parseBasicAuthorization('Bearer ' . base64_encode('admin:secret')))->toBeNull();
    });

    it('refuses credentials with no colon', function (): void {
        expect(httpAuthHelper()->parseBasicAuthorization(basicHeader('admin')))->toBeNull();
    });

    it('refuses credentials that are not valid base64', function (): void {
        expect(httpAuthHelper()->parseBasicAuthorization('Basic YWRtaW46c2Vj*cmV0'))->toBeNull();
    });

    it('refuses a scheme with no credentials', function (): void {
        expect(httpAuthHelper()->parseBasicAuthorization('Basic'))->toBeNull()
            ->and(httpAuthHelper()->parseBasicAuthorization(''))->toBeNull();
    });
});

describe('Mage_Core_Helper_Http::authValidate()', function (): void {
    it('keeps a colon in the password of the HTTP_AUTHORIZATION header', function (): void {
        expect(httpAuthHelper()->authValidate(['HTTP_AUTHORIZATION' => basicHeader('admin:pa:ss')]))
            ->toBe(['admin', 'pa:ss']);
    });

    it('keeps a colon in the password of the Authorization variable', function (): void {
        expect(httpAuthHelper()->authValidate(['Authorization' => basicHeader('admin:pa:ss')]))
            ->toBe(['admin', 'pa:ss']);
    });

    it('reads a header that CGI renamed', function (): void {
        expect(httpAuthHelper()->authValidate(['REDIRECT_HTTP_AUTHORIZATION' => basicHeader('admin:pa:ss')]))
            ->toBe(['admin', 'pa:ss']);
    });

    it('prefers the credentials that PHP parsed', function (): void {
        expect(httpAuthHelper()->authValidate([
            'PHP_AUTH_USER' => 'admin',
            'PHP_AUTH_PW' => 'pa:ss',
            'HTTP_AUTHORIZATION' => basicHeader('other:value'),
        ]))->toBe(['admin', 'pa:ss']);
    });

    it('accepts the password "0"', function (): void {
        expect(httpAuthHelper()->authValidate(['HTTP_AUTHORIZATION' => basicHeader('admin:0')]))
            ->toBe(['admin', '0']);
    });

    it('refuses a Bearer token', function (): void {
        httpAuthHelper()->authValidate(['HTTP_AUTHORIZATION' => 'Bearer ' . base64_encode('admin:secret')]);
    })->throws(RuntimeException::class, 'auth failed');

    it('refuses credentials that are not valid base64', function (): void {
        httpAuthHelper()->authValidate(['HTTP_AUTHORIZATION' => 'Basic YWRtaW46c2Vj*cmV0']);
    })->throws(RuntimeException::class, 'auth failed');

    it('refuses credentials with no colon', function (): void {
        httpAuthHelper()->authValidate(['HTTP_AUTHORIZATION' => basicHeader('admin')]);
    })->throws(RuntimeException::class, 'auth failed');

    it('refuses an empty password', function (): void {
        httpAuthHelper()->authValidate(['HTTP_AUTHORIZATION' => basicHeader('admin:')]);
    })->throws(RuntimeException::class, 'auth failed');

    it('refuses a request with no credentials', function (): void {
        httpAuthHelper()->authValidate([]);
    })->throws(RuntimeException::class, 'auth failed');

    it('does not replace $_SERVER with the given variables', function (): void {
        $server = $_SERVER;
        httpAuthHelper()->authValidate(['HTTP_AUTHORIZATION' => basicHeader('admin:secret')]);
        expect($_SERVER)->toBe($server);
    });
});
