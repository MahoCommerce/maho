<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('accepts a shipping address with no street in the DHL rate request', function (): void {
    $carrier = new class extends Mage_Usa_Model_Shipping_Carrier_Dhl_International {
        public function getRawDestStreet(): mixed
        {
            return $this->_rawRequest->getDestStreet();
        }
    };

    // Developer mode turns a deprecation into an error, so this test does the same
    set_error_handler(static function (int $level, string $message, string $file, int $line): never {
        throw new ErrorException($message, 0, $level, $file, $line);
    });
    try {
        $carrier->setRequest(new Mage_Shipping_Model_Rate_Request(['store_id' => 1, 'package_value' => 10, 'package_weight' => 1, 'dest_country_id' => 'DE']));
    } finally {
        restore_error_handler();
    }

    expect($carrier->getRawDestStreet())->toBe('');
});
