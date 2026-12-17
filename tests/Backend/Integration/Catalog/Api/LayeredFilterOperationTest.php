<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use ApiPlatform\Metadata\GetCollection;
use Mage\Catalog\Api\LayeredFilter;
use Mage\Catalog\Api\LayeredFilterProvider;
use Maho\ApiPlatform\Service\StoreContext;

uses(Tests\MahoBackendTestCase::class);

/**
 * The color filter of the first category that has one, from the layered filters API.
 */
function layeredOperationColorFilter(): LayeredFilter
{
    $provider = new LayeredFilterProvider();
    $categories = Mage::getResourceModel('catalog/category_collection')
        ->addAttributeToFilter('level', ['gteq' => 2])
        ->addIsActiveFilter();

    foreach ($categories as $category) {
        foreach ($provider->provide(new GetCollection(), [], ['filters' => ['categoryId' => $category->getId()]]) as $filter) {
            if ($filter->code === 'color') {
                return $filter;
            }
        }
    }

    test()->fail('No category has a color filter');
}

it('gives the Filter Logic of the attribute, also from the cache', function (): void {
    StoreContext::ensureStore(1);
    $attribute = Mage::getModel('eav/config')->getAttribute(Mage_Catalog_Model_Product::ENTITY, 'color');
    $operation = $attribute->getFilterOperation() ?? 'or';
    $attribute->setFilterOperation('not')->save();
    Mage::getSingleton('eav/config')->clear();

    try {
        Mage::app()->getCache()->clean(['API_LAYERED_FILTERS']);

        expect(layeredOperationColorFilter()->operation)->toBe('not')
            ->and(layeredOperationColorFilter()->operation)->toBe('not');
    } finally {
        $attribute->setFilterOperation($operation)->save();
        Mage::getSingleton('eav/config')->clear();
        Mage::app()->getCache()->clean(['API_LAYERED_FILTERS']);
    }
});
