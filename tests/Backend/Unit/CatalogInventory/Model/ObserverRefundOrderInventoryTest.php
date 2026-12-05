<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The items of a credit memo go back to stock when the credit memo is created. Each later save, such as a cancel,
 * returned them to stock again.
 */
afterEach(function (): void {
    Mage::unregister('_singleton/cataloginventory/stock');
});

it('returns the items to stock only in the save that creates the credit memo', function (bool $isNew, int $returns): void {
    $stock = $this->createMock(Mage_CatalogInventory_Model_Stock::class);
    $stock->expects($this->exactly($returns))->method('revertProductsSale');
    Mage::unregister('_singleton/cataloginventory/stock');
    Mage::register('_singleton/cataloginventory/stock', $stock);
    $creditmemo = $this->createPartialMock(Mage_Sales_Model_Order_Creditmemo::class, ['getAllItems']);
    $creditmemo->method('getAllItems')->willReturn([]);
    $creditmemo->setData('entity_id', 8);
    $creditmemo->isObjectNew($isNew);

    Mage::getModel('cataloginventory/observer')->refundOrderInventory(
        new \Maho\Event\Observer(['event' => new \Maho\Event(['creditmemo' => $creditmemo])]),
    );
})->with([
    'new credit memo' => [true, 1],
    'later save' => [false, 0],
]);

it('returns the items to stock once when the same credit memo is saved twice', function (): void {
    $stock = $this->createMock(Mage_CatalogInventory_Model_Stock::class);
    $stock->expects($this->once())->method('revertProductsSale');
    Mage::unregister('_singleton/cataloginventory/stock');
    Mage::register('_singleton/cataloginventory/stock', $stock);
    $creditmemo = $this->createPartialMock(Mage_Sales_Model_Order_Creditmemo::class, ['getAllItems']);
    $creditmemo->method('getAllItems')->willReturn([]);
    $creditmemo->setData('entity_id', 8);
    $creditmemo->isObjectNew(true);
    $afterSave = new ReflectionMethod($creditmemo, '_afterSave');

    $afterSave->invoke($creditmemo);
    $afterSave->invoke($creditmemo);

    expect($creditmemo->isObjectNew())->toBeFalse();
});
