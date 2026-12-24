<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoBackendTestCase::class);

function storeCategoriesRename(int $categoryId, int $storeId, string $name): void
{
    $category = Mage::getModel('catalog/category')->setStoreId($storeId)->load($categoryId);
    $category->setName($name);
    $category->getResource()->saveAttribute($category, 'name');
}

beforeEach(function (): void {
    $this->first = Mage::getModel('core/store')->load('default', 'code');
    $this->second = Mage::getModel('core/store')->load('default-de', 'code');
    if (!$this->first->getId() || !$this->second->getId()) {
        $this->markTestSkipped('The store has no store views default and default-de');
    }
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();
    Mage::app()->setCurrentStore($this->first);
});

afterEach(function (): void {
    // A test that beforeEach skips has nothing to clean up
    if (isset($this->db)) {
        $this->db->rollBack();
    }
});

it('returns the category names of each store view when store views share a root category', function (): void {
    expect($this->second->getRootCategoryId())->toBe($this->first->getRootCategoryId());

    $categoryId = 0;
    foreach (new Mage_Catalog_Helper_Category()->getStoreCategories() as $category) {
        $categoryId = (int) $category->getId();
        break;
    }
    storeCategoriesRename($categoryId, (int) $this->first->getId(), 'First view name');
    storeCategoriesRename($categoryId, (int) $this->second->getId(), 'Second view name');

    $helper = new Mage_Catalog_Helper_Category();
    $names = [];
    foreach ([$this->first, $this->second, $this->first] as $store) {
        Mage::app()->setCurrentStore($store);
        foreach ($helper->getStoreCategories() as $category) {
            if ((int) $category->getId() === $categoryId) {
                $names[] = $category->getName();
            }
        }
    }

    expect($names)->toBe(['First view name', 'Second view name', 'First view name']);
});

it('sorts the categories by the requested attribute after a call without a sort order', function (): void {
    $categoryId = (int) new Mage_Catalog_Helper_Category()->getStoreCategories(false, true)->getFirstItem()->getId();
    storeCategoriesRename($categoryId, (int) $this->first->getId(), 'zzzz');

    $helper = new Mage_Catalog_Helper_Category();
    $helper->getStoreCategories(false, true);

    expect((int) $helper->getStoreCategories('name', true)->getLastItem()->getId())->toBe($categoryId);
});
