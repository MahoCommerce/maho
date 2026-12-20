<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Tests\MahoBackendTestCase;

uses(MahoBackendTestCase::class);

it('falls back to the current store when no wishlist is attached', function () {
    $collection = new Mage_Wishlist_Model_Resource_Item_Collection();

    expect($collection->getStoreId())->toBe((int) Mage::app()->getStore()->getId());
});

it('returns the attached wishlist store id', function () {
    $wishlist = Mage::getModel('wishlist/wishlist');
    $wishlist->setStoreId(2);
    $collection = new Mage_Wishlist_Model_Resource_Item_Collection();
    $collection->setWishlist($wishlist);

    expect($collection->getStoreId())->toBe(2);
});
