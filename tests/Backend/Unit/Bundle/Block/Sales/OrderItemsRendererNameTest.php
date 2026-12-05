<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Tests
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('renders an empty value for a bundle child item without a name', function (): void {
    $renderer = new Mage_Bundle_Block_Sales_Order_Items_Renderer();

    expect($renderer->getValueHtml(Mage::getModel('sales/order_item')))->toBe('');
});
