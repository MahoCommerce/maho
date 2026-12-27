<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

/**
 * The advanced search quotes each price value of the request as text, so a percent sign in it cannot break the query.
 */
it('quotes a price value with a percent sign as text', function (): void {
    $storeId = (int) Mage::app()->getDefaultStoreView()->getId();
    $collection = Mage::getResourceModel('catalogsearch/advanced_collection')->setStoreId($storeId);
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'price');

    $applied = Mage::getResourceSingleton('catalogsearch/advanced')
        ->addRatedPriceFilter($collection, $attribute, ['from' => '1', 'to' => '5%'], 1);

    expect($applied)->toBeTrue()
        ->and((string) $collection->getSelect())->toContain("'5%'");
});

it('adds no price condition when both values are empty', function (): void {
    $collection = Mage::getResourceModel('catalogsearch/advanced_collection');
    $attribute = Mage::getSingleton('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'price');

    $applied = Mage::getResourceSingleton('catalogsearch/advanced')
        ->addRatedPriceFilter($collection, $attribute, ['from' => '', 'to' => ''], 1);

    expect($applied)->toBeFalse();
});
