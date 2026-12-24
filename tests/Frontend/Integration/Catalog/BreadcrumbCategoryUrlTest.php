<?php

/**
 * SPDX-FileCopyrightText: 2026 Maho <https://mahocommerce.com>
 * SPDX-License-Identifier: OSL-3.0
 */

declare(strict_types=1);

uses(Tests\MahoFrontendTestCase::class);

function breadcrumbUrlCategory(string $name, Mage_Catalog_Model_Category $parent): Mage_Catalog_Model_Category
{
    $category = Mage::getModel('catalog/category')->setStoreId(0)->setName($name)->setUrlKey($name)->setIsActive(1);
    $category->setAttributeSetId($category->getDefaultAttributeSetId())->setPath($parent->getPath())->save();
    return $category;
}

/**
 * Replace the URL rewrites of $category in the current store.
 *
 * @param list<array{string, ?int}> $rewrites the request path and the is_system value of each rewrite
 */
function breadcrumbUrlRewrites(Mage_Catalog_Model_Category $category, array $rewrites): void
{
    $resource = Mage::getSingleton('core/resource');
    $write = $resource->getConnection('core_write');
    $table = $resource->getTableName('core/url_rewrite');
    $write->delete($table, ['category_id = ?' => (int) $category->getId()]);
    foreach ($rewrites as [$requestPath, $isSystem]) {
        $write->insert($table, [
            'store_id' => (int) Mage::app()->getStore()->getId(),
            'category_id' => (int) $category->getId(),
            'id_path' => 'category/' . $category->getId(),
            'request_path' => $requestPath,
            'target_path' => 'catalog/category/view/id/' . $category->getId(),
            'is_system' => $isSystem,
        ]);
    }
}

/**
 * @return list<?string>
 */
function breadcrumbUrlLinks(): array
{
    return array_column(Mage::helper('catalog')->getBreadcrumbPath(), 'link');
}

beforeEach(function (): void {
    $store = Mage::app()->getDefaultStoreView();
    Mage::app()->setCurrentStore($store);
    $this->db = Mage::getSingleton('core/resource')->getConnection('core_write');
    $this->db->beginTransaction();
    $this->clothing = breadcrumbUrlCategory('bcurl-clothing', Mage::getModel('catalog/category')->load($store->getRootCategoryId()));
    $this->jackets = breadcrumbUrlCategory('bcurl-jackets', $this->clothing);
    $this->winter = breadcrumbUrlCategory('bcurl-winter', $this->jackets);
    breadcrumbUrlRewrites($this->clothing, [['bcurl-clothing', 1]]);
    breadcrumbUrlRewrites($this->jackets, [['bcurl-clothing/jackets', 1]]);
    breadcrumbUrlRewrites($this->winter, [['bcurl-clothing/jackets/winter', 1]]);

    Mage::register('current_category', Mage::getModel('catalog/category')->load($this->winter->getId()));
    Mage::register('current_product', Mage::getModel('catalog/product')->setName('Parka'));
});

afterEach(function (): void {
    $this->db->rollBack();
});

it('reads the URLs of the breadcrumb categories in the query that loads the categories', function (): void {
    $counter = new class {
        public int $rewriteQueries = 0;

        public function record($sql, $bind): void
        {
            if (str_contains((string) $sql, 'id_path')) {
                $this->rewriteQueries++;
            }
        }
    };
    $previousHook = $this->db->setQueryHook(['object' => $counter, 'method' => 'record']);
    try {
        $links = breadcrumbUrlLinks();
    } finally {
        $this->db->setQueryHook($previousHook);
    }

    expect($counter->rewriteQueries)->toBe(1)
        ->and($links)->toBe([
            Mage::getBaseUrl() . 'bcurl-clothing/',
            Mage::getBaseUrl() . 'bcurl-clothing/jackets/',
            Mage::getBaseUrl() . 'bcurl-clothing/jackets/winter/',
        ]);
});

it('keeps the breadcrumb URL of a category without a system rewrite', function (): void {
    breadcrumbUrlRewrites($this->clothing, []);
    breadcrumbUrlRewrites($this->jackets, [['bcurl-custom', 0]]);

    expect(breadcrumbUrlLinks())->toBe([
        $this->clothing->getCategoryIdUrl(),
        Mage::getBaseUrl() . 'bcurl-custom/',
        Mage::getBaseUrl() . 'bcurl-clothing/jackets/winter/',
    ]);
});

it('uses the ID in the breadcrumb URL of a category with the request path 0', function (): void {
    breadcrumbUrlRewrites($this->jackets, [['0', 1]]);

    expect(breadcrumbUrlLinks()[1])->toBe($this->jackets->getCategoryIdUrl());
});

it('uses the system rewrite of a category that also has a rewrite without a system value', function (): void {
    breadcrumbUrlRewrites($this->jackets, [['bcurl-custom', null], ['bcurl-clothing/jackets', 1]]);

    expect(breadcrumbUrlLinks()[1])->toBe(Mage::getBaseUrl() . 'bcurl-clothing/jackets/');
});
