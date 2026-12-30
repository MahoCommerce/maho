<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

use Mage\Catalog\Api\CategoryProvider;
use Mage\Catalog\Api\GraphQL\ProductQueryHandler;
use Mage\Catalog\Api\ProductProvider;
use Tests\Helpers\AdminApiParity;

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $security = AdminApiParity::adminSecurity();
    $this->handler = new ProductQueryHandler(new ProductProvider($security), new CategoryProvider($security));
});

it('finds a disabled product, as the admin product grid does', function (): void {
    $adapter = Mage::getSingleton('core/resource')->getConnection('core_write');
    $adapter->beginTransaction();
    try {
        $product = loadSimplePricedProduct();
        Mage::getSingleton('catalog/product_action')
            ->updateAttributes([(int) $product->getId()], ['status' => Mage_Catalog_Model_Product_Status::STATUS_DISABLED], 0);

        $products = $this->handler->handleSearchProducts(['search' => $product->getSku()], ['store_id' => 1])['products'];
        expect(array_column(array_column($products['edges'], 'node'), 'sku'))->toContain($product->getSku());
    } finally {
        $adapter->rollBack();
    }
});

it('gives at most 100 products in one page', function (): void {
    $products = $this->handler->handleSearchProducts(['pageSize' => 5000], ['store_id' => 1])['products'];

    expect($products['pageInfo']['pageSize'])->toBe(100)
        ->and(count($products['edges']))->toBeLessThanOrEqual(100);
});

it('lists the categories below the tree root, and runs the event of the category', function (): void {
    $observer = new class {
        public int $count = 0;

        public function handle(): void
        {
            $this->count++;
        }
    };
    Mage::register('_singleton/test/admin_graphql_category', $observer);
    Mage::app()->addEventArea('global');
    Mage::getConfig()->setNode('global/events/api_category_dto_build/observers/admin_graphql_test/type', 'singleton');
    Mage::getConfig()->setNode('global/events/api_category_dto_build/observers/admin_graphql_test/class', 'test/admin_graphql_category');
    Mage::getConfig()->setNode('global/events/api_category_dto_build/observers/admin_graphql_test/method', 'handle');

    $categories = $this->handler->handleGetCategories(['parentId' => 1, 'maxDepth' => 1], ['store_id' => 1])['categories'];

    expect(array_column($categories, 'id'))->toContain(Mage::app()->getStore(1)->getRootCategoryId())
        ->and(array_unique(array_column($categories, 'parentId')))->toBe([1])
        ->and($observer->count)->toBe(count($categories));
});
