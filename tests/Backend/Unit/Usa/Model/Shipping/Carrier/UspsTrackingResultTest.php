<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('returns a tracking result after the same USPS carrier object collected rates', function (array $response): void {
    $carrier = new class extends Mage_Usa_Model_Shipping_Carrier_Usps {
        public function trackAfterRates(array $response): Mage_Shipping_Model_Rate_Result|Mage_Shipping_Model_Tracking_Result|null
        {
            $this->_result = Mage::getModel('shipping/rate_result');
            $this->_parseRestTrackingResponse('SYNTHETIC', $response);
            return $this->_result;
        }
    };

    $result = $carrier->trackAfterRates($response);

    expect($result)->toBeInstanceOf(Mage_Shipping_Model_Tracking_Result::class)
        ->and($result->getAllTrackings())->toHaveCount(1);
})->with([
    'tracking events' => [['trackingEvents' => [['eventType' => 'Delivered']]]],
    'no tracking events' => [[]],
]);
