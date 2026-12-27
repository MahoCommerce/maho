<?php

/**
 * SPDX-FileCopyrightText: 2025-2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\Cookie;

describe('Mage_Core_Controller_Response_Http', function (): void {
    beforeEach(function (): void {
        $this->response = new Mage_Core_Controller_Response_Http();
    });

    describe('Response Body Management', function (): void {
        it('sets and retrieves response body', function (): void {
            $this->response->setBody('Test content');
            expect($this->response->getBody())->toBe('Test content');
        });

        it('appends to response body', function (): void {
            $this->response->setBody('Initial');
            $this->response->appendBody('Appended');
            expect($this->response->getBody())->toBe('InitialAppended');
        });

        it('prepends to response body', function (): void {
            $this->response->setBody('Initial');
            $this->response->prependBody('Prepended');
            expect($this->response->getBody())->toBe('PrependedInitial');
        });

        it('clears response body', function (): void {
            $this->response->setBody('Content');
            $this->response->clearBody();
            expect($this->response->getBody())->toBe('');
        });

        it('handles body segments', function (): void {
            $this->response->appendBody('Part1', 'segment1');
            $this->response->appendBody('Part2', 'segment2');

            $body = $this->response->getBody(true);
            expect($body)->toHaveKey('segment1');
            expect($body)->toHaveKey('segment2');
            expect($body['segment1'])->toBe('Part1');
            expect($body['segment2'])->toBe('Part2');
        });

        it('handles body segment output order', function (): void {
            $this->response->appendBody('Third', 'c');
            $this->response->appendBody('First', 'a');
            $this->response->appendBody('Second', 'b');

            $this->response->setOutputOrder(['a', 'b', 'c']);
            expect($this->response->getBody())->toBe('FirstSecondThird');
        });
    });

    describe('Header Management', function (): void {
        it('sets and retrieves headers', function (): void {
            $this->response->setHeader('X-Custom-Header', 'test-value');

            $headers = $this->response->getHeaders();
            expect($headers)->toContainEqual([
                'name' => 'X-Custom-Header',
                'value' => 'test-value',
                'replace' => true,
            ]);
        });

        it('replaces headers by default', function (): void {
            $this->response->setHeader('X-Header', 'value1');
            $this->response->setHeader('X-Header', 'value2');

            $headers = $this->response->getHeaders();
            $xHeaderCount = 0;
            $lastValue = '';

            foreach ($headers as $header) {
                if ($header['name'] === 'X-Header') {
                    $xHeaderCount++;
                    $lastValue = $header['value'];
                }
            }

            expect($xHeaderCount)->toBe(1);
            expect($lastValue)->toBe('value2');
        });

        it('allows multiple headers when replace is false', function (): void {
            $this->response->setHeader('X-Header', 'value1', false);
            $this->response->setHeader('X-Header', 'value2', false);

            $headers = $this->response->getHeaders();
            $values = [];

            foreach ($headers as $header) {
                if ($header['name'] === 'X-Header') {
                    $values[] = $header['value'];
                }
            }

            expect($values)->toContain('value1');
            expect($values)->toContain('value2');
        });

        it('clears headers', function (): void {
            $this->response->setHeader('X-Header', 'value');
            $this->response->clearHeaders();
            // the header bag keeps its Cache-Control and Date defaults
            expect($this->response->hasHeader('X-Header'))->toBeFalse();
        });

        it('handles raw headers', function (): void {
            $this->response->setRawHeader('HTTP/1.1 404 Not Found');

            $rawHeaders = $this->response->getRawHeaders();
            expect($rawHeaders)->toContain('HTTP/1.1 404 Not Found');
        });

        it('clears raw headers', function (): void {
            $this->response->setRawHeader('HTTP/1.1 200 OK');
            $this->response->clearRawHeaders();
            expect($this->response->getRawHeaders())->toBe([]);
        });

        it('clears all headers including raw', function (): void {
            $this->response->setHeader('X-Header', 'value');
            $this->response->setRawHeader('HTTP/1.1 200 OK');
            $this->response->clearAllHeaders();

            expect($this->response->hasHeader('X-Header'))->toBeFalse();
            expect($this->response->getRawHeaders())->toBe([]);
        });
    });

    describe('HTTP Status Code Management', function (): void {
        it('sets and retrieves HTTP response code', function (): void {
            $this->response->setHttpResponseCode(404);
            expect($this->response->getHttpResponseCode())->toBe(404);
        });
    });

    describe('Redirect Management', function (): void {
        it('sets redirect URL', function (): void {
            $this->response->setRedirect('https://example.com');

            $headers = $this->response->getHeaders();
            $locationHeader = null;

            foreach ($headers as $header) {
                if ($header['name'] === 'Location') {
                    $locationHeader = $header['value'];
                    break;
                }
            }

            expect($locationHeader)->toBe('https://example.com');
            expect($this->response->getHttpResponseCode())->toBe(302);
        });

        it('sets redirect with custom code', function (): void {
            $this->response->setRedirect('https://example.com', 301);
            expect($this->response->getHttpResponseCode())->toBe(301);
        });

        it('sets redirect URL without exit', function (): void {
            $this->response->setRedirectUrl('https://example.com');

            $headers = $this->response->getHeaders();
            $hasLocation = false;

            foreach ($headers as $header) {
                if ($header['name'] === 'Location') {
                    $hasLocation = true;
                    break;
                }
            }

            expect($hasLocation)->toBeTrue();
        });

        it('checks if response is redirect', function (): void {
            expect($this->response->isRedirect())->toBeFalse();

            $this->response->setRedirect('https://example.com');
            expect($this->response->isRedirect())->toBeTrue();
        });

        it('makes permanent redirects browser-cacheable', function (): void {
            $this->response->setRedirect('https://example.com', 301);
            expect($this->response->getSymfonyResponse()->headers->get('Cache-Control'))
                ->toBe('max-age=86400, private');
        });

        it('keeps temporary redirects uncacheable', function (): void {
            $this->response->setRedirect('https://example.com', 302);
            expect($this->response->getSymfonyResponse()->headers->get('Cache-Control'))
                ->toBe('no-cache, private');
        });

        it('lets an explicit Cache-Control set after a permanent redirect win', function (): void {
            $this->response->setRedirect('https://example.com', 301);
            $this->response->setHeader('Cache-Control', 'no-store');
            expect($this->response->getSymfonyResponse()->headers->get('Cache-Control'))
                ->toBe('no-store, private');
        });
    });

    describe('Cookie Management', function (): void {
        it('sets cookies with default parameters', function (): void {
            $this->response->setCookie('test_cookie', 'test_value');

            // Since cookies are sent via headers, check if cookie was set
            $headers = $this->response->getHeaders();
            $hasCookie = false;

            foreach ($headers as $header) {
                if ($header['name'] === 'Set-Cookie' && str_contains($header['value'], 'test_cookie')) {
                    $hasCookie = true;
                    break;
                }
            }

            expect($hasCookie)->toBeTrue();
        });

        it('sets cookies with custom parameters', function (): void {
            $this->response->setCookie(
                'custom_cookie',
                'value',
                3600,
                '/',
                'example.com',
                true,
                true,
            );

            $headers = $this->response->getHeaders();
            $cookieHeader = null;

            foreach ($headers as $header) {
                if ($header['name'] === 'Set-Cookie' && str_contains($header['value'], 'custom_cookie')) {
                    $cookieHeader = $header['value'];
                    break;
                }
            }

            expect($cookieHeader)->toContain('custom_cookie');
            // Symfony emits the attributes lowercase
            expect($cookieHeader)->toContain('secure');
            expect($cookieHeader)->toContain('httponly');
        });

        it('clears cookies', function (): void {
            $this->response->clearCookie('test_cookie');

            // Clearing a cookie sets it with past expiry
            $headers = $this->response->getHeaders();
            $hasClearCookie = false;

            foreach ($headers as $header) {
                if ($header['name'] === 'Set-Cookie' && str_contains($header['value'], 'test_cookie')) {
                    $hasClearCookie = true;
                    // Should have past expiry time
                    expect($header['value'])->toContain('expires');
                    break;
                }
            }

            expect($hasClearCookie)->toBeTrue();
        });
    });

    describe('Symfony Response Compatibility', function (): void {
        it('can be created from existing Symfony Response', function (): void {
            $symfonyResponse = new SymfonyResponse('Test content', 201, ['X-Test' => 'value']);
            $response = new Mage_Core_Controller_Response_Http($symfonyResponse);

            expect($response->getBody())->toBe('Test content');
            expect($response->getHttpResponseCode())->toBe(201);
        });

        it('returns underlying Symfony Response', function (): void {
            $this->response->setBody('content');
            $this->response->setHttpResponseCode(200);

            $symfonyResponse = $this->response->getSymfonyResponse();
            expect($symfonyResponse)->toBeInstanceOf(SymfonyResponse::class);
            expect($symfonyResponse->getContent())->toBe('content');
            expect($symfonyResponse->getStatusCode())->toBe(200);
        });

        it('handles output callback for sending response', function (): void {
            $called = false;
            $callback = function () use (&$called): void {
                $called = true;
            };

            $this->response->setOutputCallback($callback);

            // The callback should be stored
            expect($this->response->getOutputCallback())->toBe($callback);
        });
    });

    describe('Response State Checks', function (): void {
        it('checks if response has been sent', function (): void {
            expect($this->response->isSent())->toBeFalse();
        });
    });

    describe('Special Response Types', function (): void {
        it('handles exception in response', function (): void {
            $exception = new Exception('Test error');
            $this->response->setException($exception);

            expect($this->response->hasExceptions())->toBeTrue();

            $exceptions = $this->response->getExceptions();
            expect($exceptions)->toContain($exception);
        });

        it('checks if response is exception', function (): void {
            expect($this->response->isException())->toBeFalse();

            $this->response->setException(new Exception('Error'));
            expect($this->response->isException())->toBeTrue();
        });
    });

    describe('Default Cache-Control', function (): void {
        it('does not wipe bag cookies when a raw Set-Cookie header is sent', function (): void {
            $this->response->setCookie('keep_me', 'value');
            $this->response->setRawHeader('Set-Cookie: raw_cookie=1');
            $this->response->sendHeaders();
            expect($this->response->getSymfonyResponse()->headers->getCookies())->toHaveCount(1);
        });

        it('removes a bag header shadowed by a raw header on send', function (): void {
            $this->response->setRawHeader('Cache-Control: no-store');
            $this->response->sendHeaders();
            expect($this->response->getSymfonyResponse()->headers->has('Cache-Control'))->toBeFalse();
        });

        it('prepares the response against the request on send', function (): void {
            $this->response->sendHeaders();
            // prepare() supplies a default Content-Type with charset
            expect($this->response->getSymfonyResponse()->headers->get('Content-Type'))
                ->toBe('text/html; charset=utf-8');
        });

        it('is a no-op on a second sendHeaders call', function (): void {
            $this->response->sendHeaders();
            $this->response->setRawHeader('X-Test: raw');
            $this->response->setHeader('X-Test', 'bag');
            $this->response->sendHeaders();
            // raw-header shadowing did not run, proving the second call was skipped
            expect($this->response->getSymfonyResponse()->headers->has('X-Test'))->toBeTrue();
        });
    });

    describe('Load On Intent JavaScript Deferral', function (): void {
        beforeEach(function (): void {
            $method = new ReflectionMethod($this->response, 'deferJavaScriptLoading');
            $this->defer = fn(string $html): string => $method->invoke(
                $this->response,
                $html,
                Mage_Core_Model_Source_Js_Defer::MODE_LOAD_ON_INTENT,
            );
        });

        it('defers inline and external JavaScript', function (): void {
            $html = ($this->defer)('<html><body><script src="a.js"></script><script type="text/javascript">var a = 1;</script></body></html>');

            expect($html)->toContain('<script type="text/plain" data-maho-script="0" src="a.js"></script>')
                ->and($html)->toContain('<script type="text/plain" data-maho-script="1">var a = 1;</script>');
        });

        it('defers an inline script of 200 KB', function (): void {
            $body = 'var x = "' . str_repeat('a', 200 * 1024) . '";';
            $html = ($this->defer)('<html><head><script>' . $body . '</script></head><body></body></html>');

            expect($html)->toContain('<script type="text/plain" data-maho-script="0">' . $body . '</script>')
                ->and($html)->not->toContain('<head><script>');
        });

        it('returns the page unchanged when the script match fails', function (): void {
            $limit = ini_get('pcre.backtrack_limit');
            ini_set('pcre.backtrack_limit', '1');
            try {
                $input = '<html><body><script>var a = 1;</script></body></html>';
                $html = ($this->defer)($input);
            } finally {
                ini_set('pcre.backtrack_limit', $limit);
            }

            expect($html)->toBe($input);
        });

        it('removes only the type attribute and keeps a type inside another value', function (): void {
            $html = ($this->defer)('<html><body><script data-note="a type=text/x-template" type=\'text/javascript\'>var a = 1;</script></body></html>');

            expect($html)->toContain('<script type="text/plain" data-maho-script="0" data-note="a type=text/x-template">var a = 1;</script>');
        });

        it('keeps a script body that holds other tags and a closing tag in a string', function (): void {
            $body = 'var a = "<b>x</b>"; if (1 < 2) { var s = "<\/script>"; }';
            $html = ($this->defer)('<html><body><script-x>q</script-x><script>' . $body . '</script></body></html>');

            expect($html)->toContain('<script-x>q</script-x>')
                ->and($html)->toContain('data-maho-script="0">' . $body . '</script>');
        });

        it('keeps JSON-LD and speculation rules untouched', function (): void {
            $jsonLd = "<script\n    type=\"application/ld+json\"\n>{\"@context\":\"https://schema.org/\"}</script>";
            $rules = '<script type="speculationrules">{"prefetch":[]}</script>';
            $html = ($this->defer)('<html><body>' . $jsonLd . $rules . '</body></html>');

            expect($html)->toContain($jsonLd)
                ->and($html)->toContain($rules)
                ->and($html)->not->toContain('data-maho-script');
        });

        it('does not read a type from inside another attribute value', function (): void {
            $html = ($this->defer)('<html><body><script data-note="a type=text/x-template">var a = 1;</script></body></html>');

            expect($html)->toContain('data-maho-script="0"');
        });
    });
});
