<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 * @package Mage_Catalog
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $resource = Mage::getSingleton('core/resource');
    $this->adapter = $resource->getConnection('core_write');
    $this->websiteTable = $resource->getTableName('catalog/product_website');
    $this->storeId = (int) Mage::app()->getDefaultStoreView()->getId();
    $this->websiteIds = [(int) Mage::app()->getDefaultStoreView()->getWebsiteId(), 0];

    $this->productIds = array_map(intval(...), $this->adapter->fetchCol(
        $this->adapter->select()
            ->from($this->websiteTable, ['product_id'])
            ->where('website_id = ?', $this->websiteIds[0])
            ->order('product_id')
            ->limit(3),
    ));
    $this->adapter->insert($this->websiteTable, ['product_id' => $this->productIds[0], 'website_id' => 0]);

    $this->code = 'pest_digits_' . uniqid();
    Mage::getResourceModel('catalog/setup', 'catalog_setup')->addAttribute(Mage_Catalog_Model_Product::ENTITY, $this->code, [
        'type' => 'varchar',
        'input' => 'text',
        'label' => $this->code,
        'frontend_class' => 'validate-digits',
        'global' => Mage_Catalog_Model_Resource_Eav_Attribute::SCOPE_STORE,
        'required' => false,
        'user_defined' => true,
    ]);
    Mage::getSingleton('eav/config')->clear();

    foreach ($this->productIds as $index => $id) {
        $product = Mage::getModel('catalog/product')
            ->setId($id)
            ->setStoreId(0)
            ->setData($this->code, (string) (($index + 1) * 7));
        $product->getResource()->saveAttribute($product, $this->code);
    }
});

afterEach(function (): void {
    $this->adapter->delete($this->websiteTable, ['product_id = ?' => $this->productIds[0], 'website_id = ?' => 0]);
    Mage::getModel('catalog/resource_eav_attribute')
        ->loadByCode(Mage_Catalog_Model_Product::ENTITY, $this->code)
        ->delete();
    Mage::getSingleton('eav/config')->clear();
});

it('sorts a product list filtered on two websites by an attribute', function (bool $storeFilterFirst): void {
    $expected = array_map(intval(...), $this->adapter->fetchCol(
        $this->adapter->select()
            ->distinct(true)
            ->from($this->websiteTable, ['product_id'])
            ->where('website_id IN(?)', $this->websiteIds),
    ));
    sort($expected);

    $collection = Mage::getResourceModel('catalog/product_collection')->setStoreId($this->storeId);
    if ($storeFilterFirst) {
        $collection->addStoreFilter($this->storeId);
    }
    $collection->addWebsiteFilter($this->websiteIds)->addAttributeToSort($this->code, 'desc');

    $allIds = array_map(intval(...), $collection->getAllIds());
    expect($allIds)->toBe(array_values(array_unique($allIds)));

    $ids = array_map(intval(...), array_keys($collection->getItems()));
    expect(array_values(array_intersect($ids, $this->productIds)))->toBe(array_reverse($this->productIds));

    sort($ids);
    expect($ids)->toBe($expected);
})->with([
    'website filter only' => [false],
    'store filter, then website filter' => [true],
]);
