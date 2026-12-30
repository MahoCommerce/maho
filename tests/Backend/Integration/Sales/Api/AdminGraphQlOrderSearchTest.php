<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Mage\Sales\Api\GraphQL\OrderMutationHandler;
use Mage\Sales\Api\OrderProvider;
use Tests\Helpers\AdminApiParity;

uses(Tests\MahoBackendTestCase::class);

it('finds an order by the full name of the customer or of the billing address', function (?string $firstname, ?string $lastname): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $adapter->beginTransaction();
    try {
        $billing = Mage::getModel('sales/order_address')->setAddressType('billing')
            ->setFirstname('Zelda')->setLastname('Quimbysearch');
        $order = Mage::getModel('sales/order')
            ->setIncrementId('SEARCH-' . uniqid())
            ->setStoreId(1)
            ->setCustomerFirstname($firstname)
            ->setCustomerLastname($lastname)
            ->setBillingAddress($billing);
        $order->setPayment(Mage::getModel('sales/order_payment')->setMethod('checkmo'));
        $order->save();

        $orders = new OrderMutationHandler(new OrderProvider(AdminApiParity::adminSecurity()))
            ->handleSearchOrders(['search' => 'Zelda Quimbysearch'])['searchOrders'];
        expect(array_column($orders, 'incrementId'))->toBe([$order->getIncrementId()]);
    } finally {
        $adapter->rollBack();
    }
})->with([
    'the customer' => ['Zelda', 'Quimbysearch'],
    'the billing address only' => [null, null],
]);
