<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('keeps the rate result and the tracking result of the same DHL carrier object apart', function (): void {
    $carrier = new class extends Mage_Usa_Model_Shipping_Carrier_Dhl_International {
        public function trackAfterRates(Mage_Shipping_Model_Rate_Result $rates): ?Mage_Shipping_Model_Tracking_Result
        {
            $this->_result = $rates;
            $this->_parseXmlTrackingResponse(['SYNTHETIC'], '');
            return $this->_trackingResult;
        }
    };
    $rates = Mage::getModel('shipping/rate_result');

    $tracking = $carrier->trackAfterRates($rates);

    expect($carrier->getResult())->toBe($rates)
        ->and($tracking)->toBeInstanceOf(Mage_Shipping_Model_Tracking_Result::class)
        ->and($tracking->getAllTrackings())->toHaveCount(1);
});
