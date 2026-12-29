<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Maho_AdminActivityLog
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function activityLogSkuInsert(string $username, ?string $groupId, string $entityType, int $entityId): void
{
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->insert($resource->getTableName('adminactivitylog/activity'), [
        'action_group_id' => $groupId,
        'username' => $username,
        'action_type' => 'update',
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'created_at' => '2026-01-01 10:00:00',
    ]);
}

/**
 * The product_sku value of each grid row of the user, oldest first, with the SKU filter set to $sku.
 *
 * @return list<string>
 */
function activityLogSkuGridRows(string $username, ?string $sku): array
{
    $grid = Mage::app()->getLayout()->createBlock('adminactivitylog/adminhtml_activity_grid');
    // An export prepares the query and does not load it, so the test can limit it to its own rows
    new ReflectionProperty(Mage_Adminhtml_Block_Widget_Grid::class, '_isExport')->setValue($grid, true);
    $grid->setSaveParametersInSession(false);
    $grid->setDefaultFilter($sku === null ? [] : ['product_sku' => $sku]);
    new ReflectionMethod($grid, '_prepareGrid')->invoke($grid);

    $collection = $grid->getCollection()->addFieldToFilter('main_table.username', $username);
    $collection->getSelect()->reset(Maho\Db\Select::ORDER)->order('main_table.activity_id ASC');
    $skus = array_values(array_map(strval(...), $collection->getColumnValues('product_sku')));
    expect($collection->getSize())->toBe(count($skus));

    return $skus;
}

beforeEach(function (): void {
    $this->username = 'sku-' . uniqid();
    $this->first = createPriceWebsiteProduct('log-sku-first', 10.0);
    $this->second = createPriceWebsiteProduct('log-sku-second', 10.0);
    $firstId = (int) $this->first->getId();
    $secondId = (int) $this->second->getId();

    $group = uniqid('sku-group-');
    activityLogSkuInsert($this->username, $group, 'catalog/product', $firstId);
    activityLogSkuInsert($this->username, $group, 'catalog/product', $secondId);
    activityLogSkuInsert($this->username, $group, 'cataloginventory/stock_item', 1);
    activityLogSkuInsert($this->username, null, 'catalog/product', $secondId);
    // A category can have the same ID as the product
    activityLogSkuInsert($this->username, null, 'catalog/category', $firstId);
});

afterEach(function (): void {
    $resource = Mage::getSingleton('core/resource');
    $resource->getConnection('core_write')->delete(
        $resource->getTableName('adminactivitylog/activity'),
        ['username = ?' => $this->username],
    );
    Mage::getModel('catalog/product')->load($this->first->getId())->delete();
    Mage::getModel('catalog/product')->load($this->second->getId())->delete();
});

it('shows the SKU of every product that an action changed', function (): void {
    $first = $this->first->getSku();
    $second = $this->second->getSku();

    expect(activityLogSkuGridRows($this->username, null))->toBe(["{$first}, {$second}", $second, '']);
});

it('finds the actions of a product by its SKU or by a part of it', function (): void {
    $first = $this->first->getSku();
    $second = $this->second->getSku();

    expect(activityLogSkuGridRows($this->username, $first))->toBe(["{$first}, {$second}"])
        ->and(activityLogSkuGridRows($this->username, 'log-sku-second'))->toBe(["{$first}, {$second}", $second])
        ->and(activityLogSkuGridRows($this->username, 'log-sku-'))->toBe(["{$first}, {$second}", $second])
        ->and(activityLogSkuGridRows($this->username, 'no-such-sku'))->toBe([]);
});
