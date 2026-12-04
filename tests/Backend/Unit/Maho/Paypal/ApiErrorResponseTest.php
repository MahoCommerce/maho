<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use PaypalServerSdkLib\Http\ApiResponse;

uses(Tests\MahoBackendTestCase::class)->group('backend', 'paypal');

function paypalDecodingClient(): Maho_Paypal_Model_Api_Client
{
    return new class extends Maho_Paypal_Model_Api_Client {
        public function decode(ApiResponse $response): array
        {
            return $this->_decodeResponse($response, 'captureOrder');
        }
    };
}

function paypalSdkResponse(int $status, string $body): ApiResponse
{
    $decoded = json_decode($body);
    return new ApiResponse(null, $status, null, [], $decoded ?? $body, $body);
}

it('throws the issue and the debug id of a declined capture', function () {
    $body = json_encode([
        'name' => 'UNPROCESSABLE_ENTITY',
        'details' => [[
            'issue' => 'INSTRUMENT_DECLINED',
            'description' => 'The instrument presented was either declined by the processor or bank.',
        ]],
        'message' => 'The requested action could not be performed.',
        'debug_id' => 'f00dcafe1234',
    ]);

    try {
        paypalDecodingClient()->decode(paypalSdkResponse(422, $body));
        $this->fail('A declined capture must throw.');
    } catch (Maho_Paypal_Model_Api_Exception $e) {
        expect($e->getHttpStatus())->toBe(422)
            ->and($e->getIssue())->toBe('INSTRUMENT_DECLINED')
            ->and($e->getDebugId())->toBe('f00dcafe1234')
            ->and($e->isInstrumentDeclined())->toBeTrue()
            ->and($e->getMessage())->toContain('declined by the processor or bank');
    }
});

it('reads the issue from the error name when the error has no details', function () {
    $body = json_encode(['name' => 'RESOURCE_NOT_FOUND', 'message' => 'The specified resource does not exist.', 'debug_id' => 'abc']);

    expect(fn() => paypalDecodingClient()->decode(paypalSdkResponse(404, $body)))
        ->toThrow(function (Maho_Paypal_Model_Api_Exception $e) {
            expect($e->getIssue())->toBe('RESOURCE_NOT_FOUND')
                ->and($e->isInstrumentDeclined())->toBeFalse()
                ->and($e->getMessage())->toContain('The specified resource does not exist.');
        });
});

it('throws on an error response whose body is not JSON', function () {
    expect(fn() => paypalDecodingClient()->decode(paypalSdkResponse(502, '<html>Bad Gateway</html>')))
        ->toThrow(function (Maho_Paypal_Model_Api_Exception $e) {
            expect($e->getHttpStatus())->toBe(502)
                ->and($e->getIssue())->toBeNull()
                ->and($e->getDebugId())->toBeNull();
        });
});

it('returns the order of a successful response', function () {
    $body = json_encode(['id' => 'PPORDER1', 'status' => 'COMPLETED']);

    expect(paypalDecodingClient()->decode(paypalSdkResponse(201, $body)))
        ->toBe(['id' => 'PPORDER1', 'status' => 'COMPLETED']);
});
