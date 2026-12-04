<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * An order status code is a key in admin pages and URLs, and the status color goes into a style attribute of the
 * order grid and the status grid. The save took any code, also from the edit form, and any color.
 */
beforeEach(function (): void {
    $this->beforeSave = static fn(Mage_Sales_Model_Order_Status $status) => new ReflectionMethod($status, '_beforeSave')->invoke($status);
});

it('refuses a new status code that is not a lowercase identifier', function (string $code): void {
    $status = Mage::getModel('sales/order_status')->setData(['status' => $code, 'label' => 'Test']);

    expect(fn() => ($this->beforeSave)($status))->toThrow(Mage_Core_Exception_Input::class);
})->with(['"><b>x', 'Pending', 'a', '1pending', 'a' . str_repeat('b', 32)]);

it('accepts a valid new code and an existing code from before the rule', function (): void {
    $new = Mage::getModel('sales/order_status')->setData(['status' => 'awaiting_stock_2', 'label' => 'Test']);
    $existing = Mage::getModel('sales/order_status')->setData(['status' => 'Legacy-Code', 'label' => 'Test']);
    $existing->setOrigData('status', 'Legacy-Code');

    ($this->beforeSave)($new);
    ($this->beforeSave)($existing);

    expect($new->getStatus())->toBe('awaiting_stock_2')
        ->and($existing->getStatus())->toBe('Legacy-Code');
});

it('keeps only a hex color', function (string $color, ?string $saved): void {
    $status = Mage::getModel('sales/order_status')->setData(['status' => 'pending', 'label' => 'Test', 'color' => $color]);
    $status->setOrigData('status', 'pending');

    ($this->beforeSave)($status);

    expect($status->getData('color'))->toBe($saved);
})->with([
    'hex' => ['#a1B2c3', '#a1B2c3'],
    'css injection' => ['red;background:url(x)', null],
    'attribute break' => ["'><script>alert(1)</script>", null],
    'empty' => ['', null],
]);

it('escapes the stored color in the status grid and the order grid', function (): void {
    $color = "'><script>alert(1)</script>";
    $column = $this->createStub(Mage_Adminhtml_Block_Widget_Grid_Column::class);

    $statusGrid = $this->createPartialMock(Mage_Adminhtml_Block_Sales_Order_Status_Grid::class, []);
    $statusHtml = $statusGrid->decorateLabel('Pending', new \Maho\DataObject(['color' => $color]), $column, false);

    $orderGrid = $this->createPartialMock(Mage_Adminhtml_Block_Sales_Order_Grid::class, []);
    new ReflectionProperty($orderGrid, 'orderStatusColors')->setValue($orderGrid, ['pending' => $color]);
    $orderHtml = $orderGrid->decorateStatus('Pending', new \Maho\DataObject(['status' => 'pending']), $column, false);

    expect($statusHtml)->not->toContain('<script>')
        ->and($orderHtml)->not->toContain('<script>');
});
