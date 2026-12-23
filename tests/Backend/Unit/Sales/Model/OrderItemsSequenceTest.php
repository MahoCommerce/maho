<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

it('loads the items of an order by item id', function (): void {
    $items = Mage::getModel('sales/order')->setId(999999999)->getItemsCollection();

    expect((string) $items->load()->getSelect())->toMatch('/ORDER BY\W+(main_table\W+)?item_id\W+ASC/i');
});
