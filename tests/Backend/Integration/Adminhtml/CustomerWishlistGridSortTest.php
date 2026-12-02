<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-FileCopyrightText: 2026 The OpenMage Contributors <https://openmage.org>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The wishlist tab of a customer sorts "Days in Wishlist" by the date the item was added. The days come from
 * added_at in PHP, so the database has no days_in_wishlist column.
 */
it('sorts the days in the wishlist by the reverse of the date added', function (string $dir, string $expected) {
    $grid = new Mage_Adminhtml_Block_Customer_Edit_Tab_Wishlist();
    $collection = Mage::getResourceModel('wishlist/item_collection')->addStoreData();
    $grid->setCollection($collection);
    $column = new Mage_Adminhtml_Block_Widget_Grid_Column(['index' => 'days_in_wishlist']);
    $column->setId('days')->setDir($dir);

    new ReflectionMethod($grid, '_setCollectionOrder')->invoke($grid, $column);
    new ReflectionMethod($collection, '_renderOrders')->invoke($collection);
    $select = $collection->getSelect();

    expect(array_map('strval', $select->getPart(Maho\Db\Select::ORDER)))->toBe(['added_at ' . $expected])
        ->and(fn() => $collection->getConnection()->fetchAll($select->limit(1)))->not->toThrow(Throwable::class);
})->with([
    'fewest days first' => ['asc', 'DESC'],
    'most days first' => ['desc', 'ASC'],
]);
