<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Usa
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The rate request of the estimate of the cart has no street. The DHL carrier must accept it with no deprecation,
 * because developer mode turns a deprecation into an error page.
 */
it('accepts the street of a rate request', function (?string $street, string $expected) {
    $carrier = Mage::getModel('usa/shipping_carrier_dhl_international');
    $deprecations = [];
    set_error_handler(function (int $errno, string $errstr) use (&$deprecations): bool {
        $deprecations[] = $errstr;
        return true;
    }, E_DEPRECATED);
    try {
        $carrier->setRequest(new Mage_Shipping_Model_Rate_Request([
            'dest_country_id' => 'US',
            'dest_postcode' => '90210',
            'dest_street' => $street,
            'package_value' => 10,
            'package_weight' => 1,
        ]));
    } finally {
        restore_error_handler();
    }

    $rawRequest = (new ReflectionProperty($carrier, '_rawRequest'))->getValue($carrier);
    expect($deprecations)->toBe([])
        ->and($rawRequest->getDestStreet())->toBe($expected);
})->with([
    'no street, as in the estimate of the cart' => [null, ''],
    'two street lines' => ["1 Main St\nSuite 2", '1 Main StSuite 2'],
    'longer than 35 characters' => [str_repeat('a', 40), str_repeat('a', 35)],
]);
