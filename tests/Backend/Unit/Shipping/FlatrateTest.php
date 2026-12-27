<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * @return list<Mage_Shipping_Model_Rate_Result_Abstract>
 */
function flatrateRates(string $type): array
{
    $store = Mage::app()->getStore();
    $config = [
        'carriers/flatrate/active' => '1',
        'carriers/flatrate/type' => $type,
        'carriers/flatrate/price' => '5',
        'carriers/flatrate/handling_type' => 'F',
        'carriers/flatrate/handling_action' => 'O',
        'carriers/flatrate/handling_fee' => '2',
    ];
    $originalConfig = [];
    foreach ($config as $path => $value) {
        $originalConfig[$path] = $store->getConfig($path);
        $store->setConfig($path, $value);
    }
    try {
        $request = new Mage_Shipping_Model_Rate_Request();
        $request->setPackageQty(1);
        $result = Mage::getModel('shipping/carrier_flatrate')->collectRates($request);
        return $result === false ? [] : $result->getAllRates();
    } finally {
        foreach ($originalConfig as $path => $value) {
            $store->setConfig($path, $value);
        }
    }
}

it('adds the handling fee to a rate per order', function (): void {
    $rates = flatrateRates('O');

    expect($rates)->toHaveCount(1)
        ->and($rates[0]->getPrice())->toEqual(7.0);
});

it('offers no rate when the rate type is unknown', function (): void {
    expect(flatrateRates('X'))->toBe([]);
});
