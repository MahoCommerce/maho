<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

beforeEach(function (): void {
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();
});

afterEach(function (): void {
    $this->db->rollBack();
});

it('sorts the subcategory products of an anchor category as one list, the same in a full and in a partial reindex', function (): void {
    $store = Mage::app()->getDefaultStoreView();
    $createProduct = fn(): int => (int) Mage::getModel('catalog/product')
        ->setStoreId(Mage_Catalog_Model_Abstract::DEFAULT_STORE_ID)
        ->setTypeId(Mage_Catalog_Model_Product_Type::TYPE_SIMPLE)
        ->setAttributeSetId((int) Mage::getModel('catalog/product')->getDefaultAttributeSetId())
        ->setName('Anchor position')
        ->setSku('anchor-position-' . uniqid())
        ->setPrice(10.0)
        ->setStatus(Mage_Catalog_Model_Product_Status::STATUS_ENABLED)
        ->setVisibility(Mage_Catalog_Model_Product_Visibility::VISIBILITY_BOTH)
        ->setWebsiteIds([(int) $store->getWebsiteId()])
        ->save()
        ->getId();
    $createCategory = fn(string $parentPath, array $positions): Mage_Catalog_Model_Category => Mage::getModel('catalog/category')
        ->setName('Anchor position')
        ->setPath($parentPath)
        ->setIsActive(1)
        ->setIsAnchor(1)
        ->setAttributeSetId((int) Mage::getModel('catalog/category')->getDefaultAttributeSetId())
        ->setPostedProducts($positions)
        ->save();

    [$own, $fourth, $third, $second, $inTwoCategories] = array_map($createProduct, range(1, 5));
    $rootPath = (string) Mage::getModel('catalog/category')->load($store->getRootCategoryId())->getPath();
    $anchor = $createCategory($rootPath, [$own => 9999]);
    $child = $createCategory($anchor->getPath(), [$fourth => 4]);
    $createCategory($child->getPath(), [$third => 3, $inTwoCategories => 5]);
    $createCategory($anchor->getPath(), [$second => 2, $inTwoCategories => 1]);

    $readPositions = fn(): array => array_map(intval(...), $this->db->fetchPairs($this->db->select()
        ->from(Mage::getSingleton('core/resource')->getTableName('catalog/category_product_index'), ['product_id', 'position'])
        ->where('category_id = ?', (int) $anchor->getId())
        ->where('store_id = ?', (int) $store->getId())
        ->order('position')));

    $indexer = Mage::getResourceSingleton('catalog/category_indexer_product');
    $indexer->reindexAll();
    $full = $readPositions();
    $indexer->reindexProductIds([$own, $fourth, $third, $second, $inTwoCategories]);

    expect($readPositions())->toBe($full)
        ->and(array_keys($full))->toBe([$own, $inTwoCategories, $second, $third, $fourth]);
});
