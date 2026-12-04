<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The status color goes into a style attribute of the order grid and of the status grid.
 */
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
