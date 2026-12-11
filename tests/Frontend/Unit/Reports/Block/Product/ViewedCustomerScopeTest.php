<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

it('lists the products of the visitor, not of a customer that the widget parameters name', function (string $class): void {
    expect(Mage::getSingleton('customer/session')->isLoggedIn())->toBeFalse();

    $block = new $class(['customer_id' => 5]);
    $sql = $block->getItemsCollection()->getSelectSql(true);

    expect($sql)->toContain('visitor_id')
        ->and($sql)->not->toContain('customer_id');
})->with([
    'recently viewed widget' => [Mage_Reports_Block_Product_Widget_Viewed::class],
    'recently compared widget' => [Mage_Reports_Block_Product_Widget_Compared::class],
]);
