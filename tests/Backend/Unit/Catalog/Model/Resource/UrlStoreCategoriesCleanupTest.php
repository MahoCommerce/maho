<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

final class CatalogUrlCleanupTestResource extends Mage_Catalog_Model_Resource_Url
{
    public Maho\Db\Adapter\AdapterInterface $adapter;

    public Mage_Core_Model_Store $store;

    #[\Override]
    protected function _getWriteAdapter(): \Maho\Db\Adapter\AdapterInterface|false
    {
        return $this->adapter;
    }

    #[\Override]
    public function getStores($storeId = null): Mage_Core_Model_Store|array
    {
        return $this->store;
    }
}

/**
 * Return a resource for the default store view with the root path $rootPath, and an adapter that reads the IDs
 * $rewriteIds. The adapter builds its SELECT with the real connection.
 *
 * @param list<int> $rewriteIds
 */
function catalogUrlCleanupResource(PHPUnit\Framework\TestCase $test, array $rewriteIds, string $rootPath = '1/2'): CatalogUrlCleanupTestResource
{
    $connection = Mage::getSingleton('core/resource')->getConnection('core_write');
    $adapter = (fn(): \PHPUnit\Framework\MockObject\MockObject => $this->createMock(Maho\Db\Adapter\AdapterInterface::class))->call($test);
    $adapter->method('select')->willReturnCallback(fn() => $connection->select());
    $adapter->method('fetchCol')->willReturn($rewriteIds);

    $resource = new CatalogUrlCleanupTestResource();
    $resource->adapter = $adapter;
    $resource->store = clone Mage::app()->getDefaultStoreView();
    $resource->store->setRootCategoryPath($rootPath);
    return $resource;
}

describe('Mage_Catalog_Model_Resource_Url::clearStoreCategoriesInvalidRewrites()', function (): void {
    test('sends no DELETE when the store has no rewrite of a category outside its tree', function (): void {
        // A DELETE with "category_id NOT IN (...)" locked every catalog rewrite of the store on each category save
        $resource = catalogUrlCleanupResource($this, []);
        $resource->adapter->expects($this->once())->method('fetchCol');
        $resource->adapter->expects($this->never())->method('delete');

        expect($resource->clearStoreCategoriesInvalidRewrites(1))->toBe($resource);
    });

    test('deletes the rewrites that the SELECT finds by their IDs', function (): void {
        $resource = catalogUrlCleanupResource($this, [5, 7]);
        $resource->adapter->expects($this->once())
            ->method('delete')
            ->with($resource->getMainTable(), ['url_rewrite_id IN (?)' => [5, 7]]);

        $resource->clearStoreCategoriesInvalidRewrites(1);
    });

    test('reads nothing for a store whose root category has no path', function (): void {
        $resource = catalogUrlCleanupResource($this, [5], '');
        $resource->adapter->expects($this->never())->method('fetchCol');
        $resource->adapter->expects($this->never())->method('delete');

        $resource->clearStoreCategoriesInvalidRewrites(1);
    });
});
