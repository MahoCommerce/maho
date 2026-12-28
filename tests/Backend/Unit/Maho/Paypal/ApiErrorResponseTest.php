<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use PaypalServerSdkLib\Http\ApiResponse;

uses(Tests\MahoBackendTestCase::class)->group('backend', 'paypal');

it('throws the issue and the debug id of a declined capture instead of returning the error as an order', function (): void {
    $client = new class extends Maho_Paypal_Model_Api_Client {
        public function decode(ApiResponse $response): array
        {
            return $this->_decodeResponse($response, 'captureOrder');
        }
    };
    $body = json_encode([
        'name' => 'UNPROCESSABLE_ENTITY',
        'details' => [['issue' => 'INSTRUMENT_DECLINED', 'description' => 'The instrument presented was declined.']],
        'debug_id' => 'f00dcafe1234',
    ]);

    expect(fn() => $client->decode(new ApiResponse(null, 422, null, [], json_decode($body), $body)))
        ->toThrow(function (Maho_Paypal_Model_Api_Exception $e): void {
            expect($e->getHttpStatus())->toBe(422)
                ->and($e->isInstrumentDeclined())->toBeTrue()
                ->and($e->getDebugId())->toBe('f00dcafe1234');
        });
});
