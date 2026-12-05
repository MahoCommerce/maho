<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('decodes the packages of each shipment that a collection loads', function (): void {
    $collection = Mage::getResourceModel('sales/order_shipment_collection');
    $shipment = Mage::getModel('sales/order_shipment')
        ->setData('packages', '{"1":{"params":{"container":"YOUR_PACKAGING"},"items":{"7":{"qty":"2"}}}}');
    $collection->addItem($shipment);

    (new ReflectionMethod($collection, '_afterLoad'))->invoke($collection);

    expect($shipment->getPackages())
        ->toBe([1 => ['params' => ['container' => 'YOUR_PACKAGING'], 'items' => [7 => ['qty' => '2']]]]);
});

it('gives an empty list for a shipment that a collection loads with no packages', function (): void {
    $collection = Mage::getResourceModel('sales/order_shipment_collection');
    $shipment = Mage::getModel('sales/order_shipment')->setData('packages', null);
    $collection->addItem($shipment);

    (new ReflectionMethod($collection, '_afterLoad'))->invoke($collection);

    expect($shipment->getPackages())->toBe([]);
});
